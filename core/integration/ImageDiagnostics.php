<?php
declare(strict_types=1);
namespace mara\core\integration;

/** Private per-user application events; never store prompts, images or credentials. */
final class ImageDiagnostics
{
    public static function clean(string $text): string
    {
        $text=preg_replace('~data:image/[^;]+;base64,[A-Za-z0-9+/=\r\n]+~i','[image omitted]',$text);
        $text=preg_replace('~[A-Za-z0-9+/=]{120,}~','[encoded data omitted]',$text);
        $text=preg_replace('~(Bearer\s+)[^\s"<>]+~i','$1[REDACTED]',$text);
        $text=preg_replace('~((?:token|api[_-]?key|password|secret|authorization)["\s:=]+)[^\s,}"&]+~i','$1[REDACTED]',$text);
        $text=preg_replace('~https?://[^\s"<>]+~i','[backend URL]',$text);
        return mb_substr(strip_tags($text),0,2000,'UTF-8');
    }
    public static function backendDetail(string $body): string
    {
        $data=json_decode($body,true);
        if(is_array($data)) {
            $parts=[];
            foreach(['error','message','detail'] as $key)if(isset($data[$key])&&is_string($data[$key]))$parts[]=$data[$key];
            // Do not log full JSON: some backends echo the complete request including images.
            return self::clean(implode('; ',$parts));
        }
        return ''; // HTML proxies may echo credentials or prompts; retain HTTP status only.
    }
    public static function memoryError(string $message): bool
    {
        return (bool)preg_match('~out of memory|cuda.*alloc|not enough.*memory|cannot make enough memory~i',$message);
    }
    private static function path(int $userId): string
    {
        if($userId<=0)throw new \InvalidArgumentException('Invalid user.');
        return DIR_ROOT.'/var/log/image-user-'.$userId.'.jsonl';
    }
    public static function record(int $userId,string $event,array $details=[]): void
    {
        if($userId<=0)return;
        try {
            $path=self::path($userId);$directory=dirname($path);
            if(!is_dir($directory)&&!@mkdir($directory,0750,true)&&!is_dir($directory))throw new \RuntimeException();
            if(is_link($directory)||is_link($path))throw new \RuntimeException();
            $handle=@fopen($path,'c+');if(!$handle)throw new \RuntimeException();
            @chmod($path,0600);
            try {
                if(!flock($handle,LOCK_EX))throw new \RuntimeException();
                // Bounded history. Truncate only under the same lock used by readers.
                if(fstat($handle)['size']>2000000){ftruncate($handle,0);rewind($handle);}else fseek($handle,0,SEEK_END);
                $allowed=array_intersect_key($details,array_flip(['backend','mode','job_id','width','height','steps','seed','http_status','message','count','elapsed']));
                foreach($allowed as &$value)if(is_string($value))$value=self::clean($value);unset($value);
                $line=json_encode(['time'=>gmdate('c'),'event'=>$event]+$allowed,JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE)."\n";
                if(fwrite($handle,$line)!==strlen($line))throw new \RuntimeException();
                @chmod($path,0600);fflush($handle);
            } finally {flock($handle,LOCK_UN);fclose($handle);}
        } catch(\Throwable) {error_log('MaraImg diagnostics unavailable: check var/log permissions.');}
    }
    public static function read(int $userId): array
    {
        $path=self::path($userId);if(!is_file($path))return [];
        if(is_link($path)||is_link(dirname($path)))throw new \RuntimeException();
        $handle=fopen($path,'r');if(!$handle)throw new \RuntimeException();
        try {
            flock($handle,LOCK_SH);$size=fstat($handle)['size'];
            if($size>250000){fseek($handle,-250000,SEEK_END);fgets($handle);}
            $lines=explode("\n",stream_get_contents($handle));
        } finally {flock($handle,LOCK_UN);fclose($handle);}
        $events=[];foreach(array_slice($lines,-101) as $line){$row=json_decode($line,true);if(is_array($row))$events[]=$row;}
        return $events;
    }
}
