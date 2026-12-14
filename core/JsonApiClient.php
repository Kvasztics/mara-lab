<?php
declare(strict_types=1);
namespace mara\core;

/** Read-only transport shared by fixed-origin API integrations. */
class JsonApiClient
{
    private array $rateHeaders=[];
    /** Only public rate-limit headers, never cookies or authorization headers. */
    public function rateHeaders(): array {return $this->rateHeaders;}

    public static function url(string $origin, string $path, array $query=[]): string {
        $parts=parse_url($origin);
        if (!$parts || ($parts['scheme'] ?? '')!=='https' || empty($parts['host']) ||
            isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) ||
            isset($parts['fragment']) || (isset($parts['port']) && $parts['port']!==443)) {
            throw new \InvalidArgumentException('API origin must be a fixed HTTPS address.');
        }
        if (!preg_match('~^/[a-zA-Z0-9_./-]+$~D',$path) || str_contains($path,'//') || str_contains($path,'..')) {
            throw new \InvalidArgumentException('Invalid API endpoint path.');
        }
        return rtrim($origin,'/').$path.($query ? '?'.http_build_query($query,'','&',PHP_QUERY_RFC3986) : '');
    }

    public function get(string $origin, string $path, array $query=[], array $options=[]): array {
        $this->rateHeaders=[];
        $url=self::url($origin,$path,$query);
        $maxBytes=max(1024,min(8*1024*1024,(int)($options['max_bytes'] ?? 2*1024*1024)));
        $headers=['Accept: application/json'];
        if (isset($options['bearer_token'])) {
            $bearer=$options['bearer_token'];
            if (!is_string($bearer) || trim($bearer)==='' || strlen($bearer)>8000 || preg_match('/[\x00-\x1f\x7f]/',$bearer)) throw new \InvalidArgumentException('Invalid API Bearer credential.');
            $headers[]='Authorization: Bearer '.trim($bearer);
        }
        if (isset($options['season_id'])) {
            if (!is_int($options['season_id']) || $options['season_id']<1) throw new \InvalidArgumentException('Invalid API season header.');
            $headers[]='X-Season-Id: '.$options['season_id'];
        }
        $body='';$overflow=false;
        $handle=curl_init($url);
        if ($handle===false) throw new \RuntimeException('Cannot initialize API connection.');
        curl_setopt_array($handle,[
            CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT=>max(1,min(120,(int)($options['timeout'] ?? 30))),
            CURLOPT_CONNECTTIMEOUT=>max(1,min(30,(int)($options['connect_timeout'] ?? 10))),
            CURLOPT_ENCODING=>'', CURLOPT_USERAGENT=>'MaraLab-JsonAPI/1.0',
            CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_HEADERFUNCTION=>function ($handle,string $line): int {
                if (str_starts_with($line,'HTTP/')) $this->rateHeaders=[];
                $split=strpos($line,':');
                if ($split!==false) {
                    $key=strtolower(trim(substr($line,0,$split)));
                    if (in_array($key,['retry-after','ratelimit-limit','ratelimit-remaining','ratelimit-reset'],true)) $this->rateHeaders[$key]=substr(trim(substr($line,$split+1)),0,100);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION=>static function ($handle,string $chunk) use (&$body,&$overflow,$maxBytes): int {
                if (strlen($body)+strlen($chunk)>$maxBytes) {$overflow=true;return 0;}
                $body.=$chunk;return strlen($chunk);
            },
        ]);
        // Respect an explicitly configured PHP CA bundle, including portable runtimes.
        $caFile=ini_get('curl.cainfo');
        if (is_string($caFile) && $caFile!=='') curl_setopt($handle,CURLOPT_CAINFO,$caFile);
        try {
            $ok=curl_exec($handle);$status=(int)curl_getinfo($handle,CURLINFO_HTTP_CODE);
            $contentType=(string)curl_getinfo($handle,CURLINFO_CONTENT_TYPE);
            if ($overflow) throw new \RuntimeException('API response exceeds the download limit. Narrow the date range, country or product filters; limit only controls displayed records.');
            // Do not echo request URLs or cURL messages: later integrations may carry credentials.
            if ($ok===false) {
                $code=curl_errno($handle);
                $hint=match($code) {28=>'Request timed out.',6=>'Cannot resolve API host.',7=>'Cannot connect to API host.',60=>'TLS certificate verification failed; check the system CA certificates.',default=>'Network request failed.'};
                throw new \RuntimeException('API connection failed (cURL '.$code.'): '.$hint);
            }
            return self::decode($body,$status,$contentType);
        } finally {curl_close($handle);}
    }

    public static function decode(string $body,int $status,string $contentType): array {
        if ($status!==200) {
            $hint=match($status) {
                400=>'Invalid filters or parameter values.',401,403=>'Access denied; check API credentials and permissions.',
                404=>'No data found for these parameters, or endpoint unavailable.',
                429=>'Rate limit reached; wait before trying again.',
                default=>$status>=500 ? 'Upstream API temporarily unavailable.' : 'Unexpected API response.',
            };
            throw new \RuntimeException('API HTTP '.$status.': '.$hint,$status);
        }
        if (!preg_match('~^(application/(?:[a-z0-9.-]+\+)?json|text/json)(?:\s*;|$)~i',trim($contentType))) {
            throw new \RuntimeException('API response is not JSON.');
        }
        try {$data=json_decode($body,true,128,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}
        catch (\JsonException $error) {throw new \RuntimeException('API returned invalid JSON.',0,$error);}
        if (!is_array($data)) throw new \RuntimeException('API returned an unexpected JSON structure.');
        return $data;
    }
}
