<?php
declare(strict_types=1);
namespace mara\core;

/** Fixed Python SDK bridge. Credentials travel on stdin, never in model definitions or argv. */
final class McpClient
{
    private array $config;
    private $transport;
    public function __construct(array $config,?callable $transport=null) {
        $url=$config['url'] ?? '';$token=$config['api_token'] ?? '';$timeout=$config['timeout'] ?? 30;$allowed=$config['allowed_tools'] ?? '';
        $parts=is_string($url)?parse_url($url):false;
        if(!is_string($url)||strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||!$parts||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||!in_array($parts['scheme'] ?? '',['http','https'],true))self::fail('mcp_url');
        if($parts['scheme']==='http'&&!in_array(strtolower($parts['host'] ?? ''),['127.0.0.1','localhost','[::1]','::1'],true))self::fail('mcp_https');
        if(!is_string($token)||strlen($token)>8000||preg_match('/[\x00-\x1f\x7f]/',$token)||!is_int($timeout)||$timeout<1||$timeout>120||!is_string($allowed))self::fail('mcp_config');
        $names=array_values(array_unique(array_filter(array_map('trim',explode(',',$allowed)),static fn($s)=>$s!=='')));
        if(count($names)>20)self::fail('mcp_config');foreach($names as $name)if(!preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D',$name))self::fail('mcp_config');
        $this->config=['url'=>$url,'api_token'=>$token,'timeout'=>$timeout,'allowed_tools'=>implode(',',$names)];$this->transport=$transport;
    }
    public static function fail(string $code): never {
        $key='MCP_ERR_'.strtoupper(preg_replace('/^mcp_/','',$code));
        $message=defined('LANG')?(LANG[$key] ?? null):null;
        throw new \RuntimeException(is_string($message)?$message:'MCP request failed ('.$code.').');
    }
    public static function alias(string $endpoint,string $remote): string {
        return 'mcp_'.substr(hash('sha256',$endpoint),0,8).'_'.substr(preg_replace('/[^a-zA-Z0-9_]/','_',$remote),0,40).'_'.substr(hash('sha256',$remote),0,6);
    }
    public function aliasFor(string $name): string {return self::alias($this->config['url'],$name);}
    public function catalog(): array {
        $data=$this->request('list');$tools=$data['tools'] ?? null;
        if(!is_array($tools)||!array_is_list($tools)||count($tools)>20)self::fail('mcp_schema');
        foreach($tools as $tool)if(!is_array($tool)||!is_string($tool['name'] ?? null)||!preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D',$tool['name'])||!is_array($tool['inputSchema'] ?? null)||($tool['inputSchema']['type'] ?? '')!=='object'||!is_string($tool['inputSchemaJson'] ?? null)||json_decode($tool['inputSchemaJson'],true)!==$tool['inputSchema'])self::fail('mcp_schema');
        return $data;
    }
    public function call(string $name,array $arguments): array {
        if(!in_array($name,explode(',',$this->config['allowed_tools']),true))self::fail('mcp_not_allowed');
        $data=$this->request('call',$name,$arguments);
        if(!empty($data['is_error'])) {
            $text=[];foreach(($data['content'] ?? []) as $block)if(($block['type'] ?? '')==='text'&&is_string($block['text'] ?? null))$text[]=$block['text'];
            $detail=mb_substr(implode("\n",$text),0,1800,'UTF-8');
            throw new \RuntimeException((defined('LANG')?(LANG['MCP_REMOTE_ERROR'] ?? 'MCP tool failed.'):'MCP tool failed.').($detail!==''?' '.$detail:''));
        }
        return $data;
    }
    /** Keep the full reply in diagnostics, but avoid sending duplicate JSON text to the model. */
    public static function forModel(array $result): array {
        $structured=$result['structured_content'] ?? null;
        if($structured===null||!is_array($result['content'] ?? null))return $result;
        $filtered=[];$removed=false;
        foreach($result['content'] as $block) {
            if(($block['type'] ?? '')==='text'&&is_string($block['text'] ?? null)) {
                try {$same=json_decode($block['text'],true,512,JSON_THROW_ON_ERROR)===$structured;}catch(\Throwable){$same=false;}
                if($same){$removed=true;continue;}
            }
            $filtered[]=$block;
        }
        $result['content']=$filtered;if($removed)$result['content_note']='Duplicate JSON text omitted from model context; identical structured_content and full raw diagnostics are retained.';
        return $result;
    }
    private function request(string $action,?string $tool=null,array $arguments=[]): array {
        $packet=['action'=>$action,'config'=>$this->config];if($tool!==null){$packet['tool']=$tool;$packet['arguments']=(object)$arguments;}
        if($this->transport!==null) $response=($this->transport)($packet);
        else $response=$this->process($packet);
        if(!is_array($response))self::fail('mcp_connection');
        // Defensive literal credential redaction also covers a malformed or reflected remote reply.
        $response=self::redact($response,$this->config['api_token']);
        if(empty($response['ok']))self::fail(is_string($response['error'] ?? null)?$response['error']:'mcp_connection');
        if(!is_array($response['result'] ?? null))self::fail('mcp_connection');
        return $response['result'];
    }
    private static function redact(mixed $value,string $token): mixed {
        if(is_array($value)){foreach($value as &$item)$item=self::redact($item,$token);unset($item);return $value;}
        return is_string($value)&&$token!==''?str_replace([$token,rawurlencode($token)],'[REDACTED]',$value):$value;
    }
    private function process(array $packet): array {
        $python=(string)App::get('system.mcp_python','/opt/mara-mcp/bin/python');
        if(!function_exists('proc_open')||!is_executable($python))self::fail('mcp_sdk');
        $input=json_encode($packet,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);if(strlen($input)>256000)self::fail('mcp_arguments');
        $pipes=[];$process=@proc_open([$python,dirname(__DIR__).'/scripts/mcp_client.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))self::fail('mcp_sdk');
        $output='';$deadline=microtime(true)+$this->config['timeout']+5;
        try {
            $written=0;while($written<strlen($input)){$n=fwrite($pipes[0],substr($input,$written));if($n===false||$n===0)self::fail('mcp_connection');$written+=$n;}
            fclose($pipes[0]);unset($pipes[0]);stream_set_blocking($pipes[1],false);
            while(true){
                $chunk=stream_get_contents($pipes[1]);if($chunk!==false)$output.=$chunk;
                if(strlen($output)>256000)self::fail('mcp_response_limit');
                $state=proc_get_status($process);if(!$state['running']&&feof($pipes[1]))break;
                if(microtime(true)>$deadline)self::fail('mcp_timeout');
                usleep(20000);
            }
        } finally {
            foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
            $state=proc_get_status($process);if($state['running']){proc_terminate($process);usleep(100000);$state=proc_get_status($process);if($state['running'])proc_terminate($process,9);}
            proc_close($process);
        }
        try{$response=json_decode($output,true,512,JSON_THROW_ON_ERROR);}catch(\Throwable){self::fail('mcp_connection');}
        if(!is_array($response))self::fail('mcp_connection');return $response;
    }
}
