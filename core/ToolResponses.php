<?php
declare(strict_types=1);
namespace mara\core;

/** Actual tool envelopes, separate from model-generated text; persisted in existing reply metrics. */
final class ToolResponses
{
    private static array $responses=[];
    private static int $bytes=0;
    public static function begin(): void {self::$responses=[];self::$bytes=0;}
    public static function current(): array {return self::$responses;}
    public static function record(string $tool,mixed $response,int $modelId): void {
        $secrets=[];
        try {
            $values=ToolSettings::values($modelId);
            foreach(ToolSettings::definitions() as $definition) foreach($definition['parameters'] as $parameter) {
                if (empty($parameter['secret'])) continue;
                $secret=$values[$definition['name']][$parameter['name']] ?? $parameter['value'] ?? '';
                if (is_string($secret)&&$secret!=='') {$secrets[]=$secret;$secrets[]=rawurlencode($secret);$secrets[]=urlencode($secret);}
            }
            $clean=self::sanitize($response,$secrets);
            $json=json_encode($clean,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
            if (strlen($json)>256000 || self::$bytes+strlen($json)>1000000) $json=json_encode(['omitted'=>true,'reason'=>'Tool response exceeds diagnostic storage limit (256000 bytes per call; 1000000 per reply).','original_json_bytes'=>strlen($json)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
        } catch(\Throwable $error) {
            // Fail closed: never display an unsanitized response when secret discovery fails.
            $json='{"omitted":true,"reason":"Could not safely prepare the diagnostic response."}';
        }
        self::$bytes+=strlen($json);
        self::$responses[]=['tool'=>mb_substr($tool,0,100,'UTF-8'),'attempt'=>count(self::$responses)+1,'json'=>$json];
    }
    public static function sanitize(mixed $value,array $secrets=[]): mixed {
        if (is_array($value)) {
            $out=[];foreach($value as $key=>$item) {
                $sensitive=is_string($key)&&preg_match('/(?:^|[_-])(?:token|secret|password|passwd|authorization|cookie|api[_-]?key|access[_-]?key|private[_-]?key)(?:$|[_-])/i',$key);
                $out[$key]=$sensitive?'[REDACTED]':self::sanitize($item,$secrets);
            }
            return $out;
        }
        if (is_object($value)) return self::sanitize(get_object_vars($value),$secrets);
        if (!is_string($value)) return $value;
        if ($secrets) $value=str_replace($secrets,'[REDACTED]',$value);
        $value=preg_replace('/\bBearer\s+[^\s"<>]+/i','Bearer [REDACTED]',$value);
        $value=preg_replace('/([?&](?:token|api_key|apikey|access_token|key|secret|password)=)[^&#\s"<>]*/i','$1[REDACTED]',$value);
        return preg_replace('~(https?://)[^/@\s]+:[^/@\s]+@~i','$1[REDACTED]@',$value);
    }
    public static function render(array $responses): string {
        if (!$responses) return '';
        $escape=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<details class="tool-responses"><summary>'.$escape(LANG['CHAT_TOOL_RAW']).' ('.count($responses).')</summary><p class="tool-response-note">'.$escape(LANG['CHAT_TOOL_RAW_NOTE']).'</p>';
        foreach($responses as $row) {
            if (!is_array($row)||!is_string($row['json'] ?? null)) continue;
            $html.='<details class="tool-response"><summary>#'.(int)($row['attempt'] ?? 0).' '.$escape($row['tool'] ?? '').'</summary><button type="button" data-copy-tool-response>'.$escape(LANG['CHAT_TOOL_COPY']).'</button><pre>'.$escape($row['json']).'</pre></details>';
        }
        return $html.'</details>';
    }
}
