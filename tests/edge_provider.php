<?php
declare(strict_types=1);
namespace mara\core\voice {
    function function_exists(string $name): bool {return $name==='proc_open'||\function_exists($name);}
    function is_executable(string $path): bool {return $GLOBALS['edge_installed']??true;}
    function proc_open(array $args,array $descriptors,array &$pipes,mixed ...$unused) {
        $GLOBALS['edge_args']=$args;
        $pipes[0]=fopen('php://temp','w+');$pipes[1]=fopen('php://temp','w+');
        $GLOBALS['edge_stdin']=$pipes[0];
        fwrite($pipes[1],json_encode($GLOBALS['edge_response']));rewind($pipes[1]);
        return fopen('php://temp','w+');
    }
    function fclose($pipe): bool {
        if($pipe===($GLOBALS['edge_stdin']??null)){rewind($pipe);$GLOBALS['edge_packet']=json_decode(stream_get_contents($pipe),true);}
        return \fclose($pipe);
    }
    function proc_get_status($process): array {return ['running'=>false];}
    function proc_close($process): int {\fclose($process);return 0;}
}
namespace mara\core {
    trait Render {} trait CharacterCards {}
    final class User {public static function loggedIn(): void {}}
}
namespace {
    require dirname(__DIR__).'/core/voice/VoiceProviderInterface.php';
    require dirname(__DIR__).'/core/voice/EdgeProvider.php';
    use mara\core\voice\EdgeProvider;
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    $provider=new EdgeProvider();
    $params=['voice'=>'hu-HU-NoemiNeural','rate'=>1.2,'pitch'=>3,'volume'=>.8];
    check(EdgeProvider::parameters($params)['pitch']===3.0,'Parameter units retained');
    foreach([['voice'=>'../../path'],['rate'=>9],['pitch'=>[]],['volume'=>true]] as $bad) {
        try{EdgeProvider::parameters(array_replace($params,$bad));throw new RuntimeException('Invalid profile accepted');}catch(InvalidArgumentException){}
    }
    $GLOBALS['edge_response']=['success'=>true,'voices'=>[['name'=>'hu-HU-NoemiNeural','language'=>'hu-HU','gender'=>'Female']]];
    check(count($provider->voices())===1,'Actual process catalogue');
    check($GLOBALS['edge_args'][0]===EdgeProvider::PYTHON&&$GLOBALS['edge_args'][1]==='-I','Fixed executable and isolated Python');
    $audio="ID3\x03\0\0\0\0\0\0\xff\xfb\x90\0";
    $GLOBALS['edge_response']=['success'=>true,'audio'=>base64_encode($audio)];
    check($provider->synthesize(['parameters'=>$params],'Private test sentence')===$audio,'MP3 exact bytes');
    check($GLOBALS['edge_packet']['text']==='Private test sentence','Text goes through stdin');
    check(!str_contains(implode(' ',$GLOBALS['edge_args']),'Private test'),'Text excluded from command arguments');
    $GLOBALS['edge_response']=['success'=>false,'error'=>'network stack with private text'];
    try{$provider->voices();throw new RuntimeException('Failure accepted');}catch(RuntimeException $e){check($e->getMessage()==='EDGE_TTS_FAILED','Service details not exposed');}
    $GLOBALS['edge_installed']=false;
    try{$provider->voices();throw new RuntimeException('Missing install accepted');}catch(RuntimeException $e){check($e->getMessage()==='EDGE_TTS_INSTALL','Actionable install error');}

    require dirname(__DIR__).'/core/voice/VoiceText.php';
    require dirname(__DIR__).'/core/voice/VoiceManager.php';
    require dirname(__DIR__).'/core/main.php';
    $GLOBALS['edge_installed']=true;
    $controller=(new ReflectionClass(\mara\core\main::class))->newInstanceWithoutConstructor();
    $_SERVER['REQUEST_METHOD']='POST';$_SESSION=['voice_settings_csrf'=>'csrf'];$_POST=['csrf_token'=>'wrong'];
    ob_start();$controller->edgevoices();$reply=json_decode(ob_get_clean(),true);
    check(http_response_code()===403&&!$reply['success'],'Catalogue CSRF route gate');
    $_POST=['csrf_token'=>'csrf'];$GLOBALS['edge_response']=['success'=>true,'voices'=>[['name'=>'hu-HU-NoemiNeural','language'=>'hu-HU','gender'=>'Female']]];
    http_response_code(200);ob_start();$controller->edgevoices();$reply=json_decode(ob_get_clean(),true);check($reply['success'],'Actual catalogue route');
    $_POST=['csrf_token'=>'csrf','text'=>'Hangpróba','parameters'=>$params];$GLOBALS['edge_response']=['success'=>true,'audio'=>base64_encode($audio)];
    ob_start();$controller->edgepreview();$body=ob_get_clean();check($body===$audio,'Actual preview route and VoiceManager return MP3 bytes');
    echo "PASS actual Edge provider: fixed process, stdin protocol, parameters, exact MP3 and safe errors.\n";
}
