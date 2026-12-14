<?php
declare(strict_types=1);
namespace mara\core;

/** Session-scoped live diagnostics; the model cannot suppress or overwrite these records. */
final class ToolFeedback {
    private static array $state=['token'=>'','errors'=>[]];
    public static function begin(mixed $token): void {
        ToolResponses::begin();
        self::$state=['token'=>is_string($token) && preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$token) ? $token : bin2hex(random_bytes(16)), 'errors'=>[]];
        self::write();
    }
    public static function record(string $tool,string $error): void {
        self::$state['errors'][]=['tool'=>mb_substr($tool,0,100,'UTF-8'),'error'=>mb_substr($error,0,2000,'UTF-8'), 'attempt'=>count(self::$state['errors'])+1];
        self::write();
    }
    public static function current(): array {return self::$state;}
    public static function snapshot(): array {
        $file=self::path();
        if (!is_file($file) || is_link($file)) return ['token'=>'','errors'=>[]];
        $handle=@fopen($file,'rb');if (!$handle) return ['token'=>'','errors'=>[]];
        try {flock($handle,LOCK_SH);$raw=stream_get_contents($handle);flock($handle,LOCK_UN);}finally{fclose($handle);}
        $state=json_decode($raw ?: '',true);
        return is_array($state) && is_string($state['token'] ?? null) && is_array($state['errors'] ?? null) ? $state : ['token'=>'','errors'=>[]];
    }
    private static function path(): string {return sys_get_temp_dir().'/mara_tool_errors_'.hash('sha256',session_id());}
    private static function write(): void {
        $path=self::path();
        if (is_link($path)) {error_log('Mara tool feedback: invalid status path');return;}
        $data=json_encode(self::$state,JSON_INVALID_UTF8_SUBSTITUTE);
        if (@file_put_contents($path,$data,LOCK_EX)===false) error_log('Mara tool feedback: status write failed');
        else @chmod($path,0600);
    }
}
