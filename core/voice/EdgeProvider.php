<?php
declare(strict_types=1);
namespace mara\core\voice;

/** Official SDK integration is not implied: edge-tts uses the online Edge service. */
final class EdgeProvider implements VoiceProviderInterface
{
    public const PYTHON='/opt/mara-edge-tts/bin/python';
    public static function parameters(mixed $params): array
    {
        if(is_string($params))$params=json_decode($params,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($params))throw new \InvalidArgumentException('EDGE_TTS_INVALID');
        $voice=$params['voice']??'';
        if(!is_string($voice)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9:_-]{1,127}$/D',$voice))throw new \InvalidArgumentException('EDGE_TTS_INVALID');
        $out=['voice'=>$voice];
        foreach(['rate'=>[.5,2,1],'pitch'=>[-50,50,0],'volume'=>[0,1,1]] as $key=>[$low,$high,$default]) {
            $v=$params[$key]??$default;
            if((!is_int($v)&&!is_float($v)&&!is_string($v))||!is_numeric($v)||!is_finite((float)$v)||(float)$v<$low||(float)$v>$high)throw new \InvalidArgumentException('EDGE_TTS_INVALID');
            $out[$key]=(float)$v;
        }
        return $out;
    }
    public function isAvailable(): bool {return function_exists('proc_open')&&is_executable(self::PYTHON);}
    public function voices(): array {return $this->request(['action'=>'voices'])['voices']??[];}
    public function synthesize(array $voice,string $text): string
    {
        if(mb_strlen($text,'UTF-8')>2000)throw new \RuntimeException('EDGE_TTS_INVALID');
        $result=$this->request(['action'=>'speak','text'=>$text,'parameters'=>self::parameters($voice['parameters']??[])]);
        $audio=base64_decode($result['audio']??'',true);
        if($audio===false||strlen($audio)<14||!str_starts_with($audio,'ID3'))throw new \RuntimeException('EDGE_TTS_FAILED');
        return $audio;
    }
    private function request(array $packet): array
    {
        @set_time_limit(70);
        if(!$this->isAvailable())throw new \RuntimeException('EDGE_TTS_INSTALL');
        $input=json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if(strlen($input)>16384)throw new \RuntimeException('EDGE_TTS_INVALID');
        $pipes=[];$proc=proc_open([self::PYTHON,'-I',dirname(__DIR__,2).'/scripts/edge_speech.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($proc))throw new \RuntimeException('EDGE_TTS_INSTALL');
        $output='';$deadline=microtime(true)+60;
        try {
            $offset=0;while($offset<strlen($input)){$n=fwrite($pipes[0],substr($input,$offset));if(!$n)throw new \RuntimeException('EDGE_TTS_FAILED');$offset+=$n;}
            fclose($pipes[0]);unset($pipes[0]);stream_set_blocking($pipes[1],false);
            while(true) {
                $output.=stream_get_contents($pipes[1])?:'';
                if(strlen($output)>12*1048576||microtime(true)>$deadline)throw new \RuntimeException('EDGE_TTS_FAILED');
                $state=proc_get_status($proc);if(!$state['running']&&feof($pipes[1]))break;
                usleep(20000);
            }
        } finally {
            foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
            $state=proc_get_status($proc);if($state['running']){proc_terminate($proc);usleep(100000);$state=proc_get_status($proc);if($state['running'])proc_terminate($proc,9);}
            proc_close($proc);
        }
        $result=json_decode($output,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($result)||!($result['success']??false))throw new \RuntimeException(($result['error']??'')==='EDGE_TTS_INSTALL'?'EDGE_TTS_INSTALL':'EDGE_TTS_FAILED');
        return $result;
    }
}
