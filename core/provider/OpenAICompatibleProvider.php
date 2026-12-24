<?php
declare(strict_types=1);
namespace mara\core\provider;

/** Chat Completions adapter. No local process management, no automatic paid retries. */
final class OpenAICompatibleProvider implements ProviderInterface
{
    private array $config;
    private ?array $model=null;
    private $transport;
    private array $catalogue = [];
    public function __construct(array $config,?callable $transport=null)
    {
        $this->config=self::validateConfig($config);$this->transport=$transport;
    }
    public static function supported(): array
    {
        return array_values(array_unique(array_merge(defined('PROVIDERS')?PROVIDERS:['llamacpp','ollama'],['openai'])));
    }
    public static function validateConfig(array $config): array
    {
        $url=rtrim(trim((string)($config['url'] ?? 'https://api.featherless.ai/v1')),'/');
        $parts=parse_url($url);
        if(!filter_var($url,FILTER_VALIDATE_URL)||!$parts||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||strlen($url)>2048||!in_array($parts['scheme']??'',['http','https'],true))self::fail('CONFIG');
        if($parts['scheme']==='http'&&!in_array(strtolower($parts['host']??''),['127.0.0.1','localhost','[::1]'],true))self::fail('HTTPS');
        $key=$config['api_key']??'';
        if(!is_string($key)||strlen($key)>4096||preg_match('/[\x00-\x20\x7f]/',$key))self::fail('CONFIG');
        $timeout=filter_var($config['timeout']??180,FILTER_VALIDATE_INT,['options'=>['min_range'=>15,'max_range'=>600]]);
        if($timeout===false)self::fail('CONFIG');
        return ['url'=>$url,'api_key'=>$key,'timeout'=>$timeout];
    }
    private static function fail(string $code): never
    {
        $key='EXTERNAL_ERROR_'.$code;
        throw new \RuntimeException(defined('LANG')?(LANG[$key]??'External API error ('.$code.').'):'External API error ('.$code.').');
    }
    public function isAvailable(): bool {try{$this->models();return true;}catch(\Throwable){return false;}}
    public function start(): bool {return $this->isAvailable();}
    public function stop(): bool {$this->model=null;return true;}
    public function prepare(array $model): bool
    {
        $id=$model['basemodel']??'';
        if(!is_string($id)||trim($id)===''||strlen($id)>256||preg_match('/[\x00-\x1f\x7f]/',$id))return false;
        if($this->config['api_key']===''&&parse_url($this->config['url'],PHP_URL_SCHEME)==='https')self::fail('AUTH');
        $this->model=$model;return true; // Selecting a model does not generate a paid warm-up request.
    }
    public function capabilities(?string $modelId=null): array
    {
        if ($modelId === null || $modelId === '') return ExternalModelMetadata::normalize([]);
        if (strtolower((string)parse_url($this->config['url'], PHP_URL_HOST)) === 'api.featherless.ai') {
            $row = $this->request('GET', '/models/'.rawurlencode($modelId));
            $row = is_array($row['data'] ?? null) ? $row['data'] : $row;
            if (($row['id'] ?? null) !== $modelId) self::fail('RESPONSE');
        } else {
            if ($this->catalogue === []) $this->models();
            $row = $this->catalogue[$modelId] ?? [];
        }
        $info = ExternalModelMetadata::normalize($row);
        $info['metadata_endpoint'] = $this->config['url'];
        $info['metadata_model'] = $modelId;
        $info['metadata_checked_at'] = gmdate('c');
        $info['native_web_search_available'] = $this->isVenice() && ($info['provider_web_search'] ?? null) !== false;
        return $info;
    }
    public function models(): array
    {
        if ($this->config['api_key'] === '' && parse_url($this->config['url'], PHP_URL_SCHEME) === 'https') self::fail('AUTH');
        $response=$this->request('GET','/models');
        if(!is_array($response['data']??null))self::fail('RESPONSE');
        $models=[];$this->catalogue=[];
        foreach($response['data'] as $row){
            if (!is_array($row)) continue;
            $id=$row['id']??null;
            if (isset($row['type']) && $row['type'] !== 'text') continue;
            if(is_string($id)&&trim($id)!==''&&strlen($id)<=256&&!preg_match('/[\x00-\x1f\x7f]/',$id)) {
                $models[$id]=['name'=>$id];
                $this->catalogue[$id]=$row;
            }
        }
        ksort($models,SORT_NATURAL|SORT_FLAG_CASE);
        return array_values($models);
    }
    public static function messages(array $messages): array
    {
        foreach($messages as &$message){
            if(!empty($message['images'])){
                $content=is_array($message['content']??null)?$message['content']:[['type'=>'text','text'=>(string)($message['content']??'')]];
                foreach($message['images'] as $image)$content[]=['type'=>'image_url','image_url'=>['url'=>$image]];
                $message['content']=$content;unset($message['images']);
            }
            foreach($message['tool_calls']??[] as $index=>$call){
                $args=$call['function']['arguments']??[];
                if(is_array($args)||is_object($args))$args=json_encode($args===[]?new \stdClass():$args,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                if(!is_string($args))self::fail('RESPONSE');
                $message['tool_calls'][$index]=['id'=>(string)($call['id']??''),'type'=>'function','function'=>['name'=>(string)($call['function']['name']??''),'arguments'=>$args]];
            }
        }unset($message);
        return $messages;
    }
    public function chat(array $messages,array $options=[],array $tools=[],?\Closure $onText=null): ProviderResponse
    {
        if($this->model===null)self::fail('CONFIG');
        $payload=['model'=>$this->model['basemodel'],'messages'=>self::messages($messages),'stream'=>$onText!==null];
        // Deliberately omit Ollama/llama.cpp and provider-specific sampling/thinking options.
        foreach(['temperature','top_p','presence_penalty','frequency_penalty','max_tokens','seed'] as $key){
            if (!isset($options[$key]) || !is_numeric($options[$key]) || !is_finite((float)$options[$key])) continue;
            if ($key === 'max_tokens' && (int)$options[$key] <= 0) continue;
            $payload[$key] = in_array($key, ['max_tokens','seed'], true) ? (int)$options[$key] : (float)$options[$key];
        }
        if($tools!==[])$payload['tools']=$tools;
        $nativeMode = null;
        if ($this->isVenice()) {
            $enabled = filter_var($options['capabilities']['web_search'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $info = $this->model['modelinfo'] ?? [];
            if (is_array($info) && ($info['metadata_endpoint'] ?? '') === $this->config['url'] &&
                ($info['metadata_model'] ?? '') === $this->model['basemodel'] && ($info['provider_web_search'] ?? null) === false) $enabled = false;
            $nativeMode = $enabled ? 'auto' : 'off';
            $payload['venice_parameters'] = ['enable_web_search'=>$nativeMode, 'enable_web_citations'=>$enabled,
                'include_search_results_in_stream'=>$enabled, 'return_search_results_as_documents'=>false];
        }
        if($onText!==null)$payload['stream_options']=['include_usage'=>true];
        $started = hrtime(true);
        $firstText = null;
        $timedText = $onText === null ? null : static function (string $chunk) use ($started, &$firstText, $onText): void {
            if ($chunk !== '' && $firstText === null) $firstText = max(0, (hrtime(true) - $started) / 1e9);
            $onText($chunk);
        };
        $response=$this->request('POST','/chat/completions',$payload,$timedText);
        $choice=$response['choices'][0]??null;$message=$choice['message']??null;
        if(!is_array($message)||(!is_string($message['content']??null)&&empty($message['tool_calls'])))self::fail('RESPONSE');
        $calls=$message['tool_calls']??[];
        if(!is_array($calls))self::fail('RESPONSE');
        $reason=$message['reasoning_content']??$message['reasoning']??null;
        $content=$message['content']??'';
        $citations=$nativeMode==='auto' ? self::nativeCitations($response) : [];
        if ($calls===[] && $citations!==[]) {
            $suffix="\n\n".(defined('LANG') ? (LANG['MODEL_NATIVE_SOURCES'] ?? 'Web sources') : 'Web sources').":\n";
            foreach ($citations as $index=>$source) {
                $title=str_replace(['\\','[',']'],['\\\\','\\[','\\]'],htmlspecialchars($source['title'],ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8'));
                $suffix.=$source['index'].'. ['.$title.'](<'.$source['url'].">)\n";
            }
            $content.=$suffix;
            if ($timedText!==null) $timedText($suffix);
        }
        $elapsed = max(0, (hrtime(true) - $started) / 1e9);
        return new ProviderResponse(content:$content,model:(string)($response['model']??$this->model['basemodel']),finishReason:$choice['finish_reason']??null,usage:is_array($response['usage']??null)?$response['usage']:[],meta:['id'=>$response['id']??null,'api_elapsed_seconds'=>$elapsed,'api_first_text_seconds'=>$firstText,'native_web_search_mode'=>$nativeMode,'native_web_citations'=>$citations],reasoning:is_string($reason)?$reason:null,toolCalls:$calls);
    }
    private function isVenice(): bool
    {
        return strtolower((string)parse_url($this->config['url'], PHP_URL_HOST)) === 'api.venice.ai' &&
            parse_url($this->config['url'], PHP_URL_PATH) === '/api/v1';
    }
    private static function nativeCitations(array $response): array
    {
        $rows=$response['venice_parameters']['web_search_citations'] ?? [];
        if (!is_array($rows) || !array_is_list($rows)) return [];
        $out=[];
        foreach (array_slice($rows,0,20) as $index=>$row) {
            if (!is_array($row)) continue;
            $url=$row['url']??null;$title=$row['title']??null;
            if (!is_string($url) || strlen($url)>4096 || !filter_var($url,FILTER_VALIDATE_URL) ||
                !in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true) ||
                parse_url($url,PHP_URL_USER)!==null || parse_url($url,PHP_URL_PASS)!==null || preg_match('/[\x00-\x20<>"\\\\]/',$url)) continue;
            if (!is_string($title) || !preg_match('//u',$title)) $title=$url;
            $title=mb_substr(preg_replace('/[\r\n\x00-\x1f]+/',' ',$title),0,200,'UTF-8');
            $out[]=['index'=>$index+1,'title'=>$title, 'url'=>$url];
        }
        return $out;
    }
    private function redact(string $text): string
    {
        if($this->config['api_key']!=='')$text=str_replace([$this->config['api_key'],rawurlencode($this->config['api_key']),substr(json_encode($this->config['api_key']),1,-1)],'[REDACTED]',$text);
        $text = preg_replace('/Bearer\s+[^\s"<>]+/i','Bearer [REDACTED]',$text);
        $text = preg_replace('/("(?:api[_-]?key|access[_-]?token|refresh[_-]?token|token|authorization|password|secret)"\s*:\s*")(?:\\\\.|[^"\\\\])*(")/i', '$1[REDACTED]$2', $text);
        return preg_replace('/([?&](?:api[_-]?key|token|access_token)=)[^\s"&<>]+/i', '$1[REDACTED]', $text);
    }
    private function request(string $method,string $path,?array $payload=null,?\Closure $onText=null): array
    {
        if($this->transport!==null)return ($this->transport)($method,$path,$payload,$onText);
        if (function_exists('set_time_limit')) @set_time_limit($this->config['timeout'] + 10);
        $tracked=$path==='/chat/completions';$id=uniqid('openai-',true);$started=microtime(true);$status=0;$failure=null;$raw=null;$curl=null;
        $body='';$overflow=false;$rawTruncated=false;$rawBytes=null;$wire='';$wireBytes=0;
        if($tracked)\mara\core\ModelCommunicationLog::write(['event'=>'REQUEST','request_id'=>$id,'provider'=>'openai','model'=>$payload['model'],'message_count'=>count($payload['messages']), 'settings'=>array_diff_key($payload,['messages'=>true])]);
        try {
            $curl=curl_init($this->config['url'].$path);if(!$curl)self::fail('CONNECTION');
            $headers=['Content-Type: application/json','Accept: application/json','X-Title: Mara Lab','HTTP-Referer: https://github.com/Kvasztics/mara-lab'];
            if($this->config['api_key']!=='')$headers[]='Authorization: Bearer '.$this->config['api_key'];
            $options=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>$method==='GET'?min(30,$this->config['timeout']):$this->config['timeout'],CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS];
            if($payload!==null)$options[CURLOPT_POSTFIELDS]=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $stream=$onText!==null?new ChatStream(true,$onText):null;
            $body='';$overflow=false;
            $options[CURLOPT_WRITEFUNCTION]=static function($ch,string $chunk)use(&$body,&$overflow,&$wire,&$wireBytes,$stream):int{
                $wireBytes += strlen($chunk);
                // Retain a diagnostic prefix even if the SSE parser throws.
                $remaining = 1024*1024+32768-strlen($wire);
                if ($remaining > 0) $wire .= substr($chunk, 0, $remaining);
                $code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
                if($stream!==null&&$code>=200&&$code<300)return $stream->write($chunk);
                if(strlen($body)+strlen($chunk)>16*1024*1024){$overflow=true;return 0;}
                $body.=$chunk;return strlen($chunk);
            };
            curl_setopt_array($curl,$options);$ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            // Capture the error body BEFORE status validation throws. No paid retry.
            if ($tracked && ($status < 200 || $status >= 300 || $ok === false || $stream === null)) {
                $rawBytes = strlen($body);
                $safe = $this->redact($body);
                $rawTruncated = strlen($safe) > 1024*1024 || $overflow;
                $raw = substr($safe, 0, 1024*1024);
            }
            if($overflow)self::fail('LIMIT');
            if($ok===false)self::fail(curl_errno($curl)===CURLE_OPERATION_TIMEDOUT?'TIMEOUT':'CONNECTION');
            if($status===401||$status===403)self::fail('AUTH');
            if($status===402)self::fail('BALANCE');
            if($status===429)self::fail('RATE');
            if($status===404)self::fail('MODEL');
            if($status<200||$status>=300)self::fail('HTTP');
            $response=$stream!==null?$stream->result():json_decode($body,true,512,JSON_THROW_ON_ERROR);
            if(!is_array($response)||isset($response['error']))self::fail('RESPONSE');
            if($tracked && $stream !== null)$raw=$this->redact(json_encode($response,JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE));
            return $response;
        }catch(\Throwable $error){
            if ($tracked && $raw === null && $wire !== '') {
                $safe=$this->redact($wire);$raw=substr($safe,0,1024*1024);
                $rawBytes=$wireBytes;$rawTruncated=strlen($safe)>1024*1024 || $wireBytes>strlen($wire);
            }
            $failure=$this->redact($error->getMessage());throw $error;
        }
        finally {
            if($curl!==null&&$curl!==false)curl_close($curl);
            if($tracked)\mara\core\ModelCommunicationLog::write(['event'=>$failure===null?'RESPONSE':'ERROR','request_id'=>$id,'provider'=>'openai','model'=>$payload['model']??null,'http_status'=>$status,'duration_seconds'=>round(microtime(true)-$started,3),'error'=>$failure,'raw_response'=>$raw,'raw_response_truncated'=>$rawTruncated,'raw_response_bytes_received'=>$rawBytes]);
        }
    }
}
