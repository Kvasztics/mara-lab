<?php
declare(strict_types=1);
namespace mara\database {
    final class mVoices {
        public static array $rows=[];
        public function get(int $id): ?array {return self::$rows[$id]??null;}
        public function getAll(?string $provider=null): array {return array_values(array_filter(self::$rows,fn($row)=>$provider===null||$row['provider']===$provider));}
        public function insert(array $row): int {$id=count(self::$rows)+1;self::$rows[$id]=$row+['id'=>$id];return $id;}
        public function update(int $id,array $row): bool {self::$rows[$id]=$row+['id'=>$id];return true;}
        public function delete(int $id): bool {unset(self::$rows[$id]);return true;}
    }
}
namespace mara\core {
    trait Render {}
    trait CharacterCards {}
    final class User {public static function loggedIn(): void {if(!($GLOBALS['fixture_login']??true))throw new \RuntimeException('Login required');}}
    final class App {public static function get(string $key,mixed $fallback=null): mixed {return $GLOBALS['fixture_app'][$key]??$fallback;}}
}
namespace {
    require dirname(__DIR__).'/core/voice/BrowserVoice.php';
    require dirname(__DIR__).'/core/Voices.php';
    require dirname(__DIR__).'/core/main.php';
    use mara\core\voice\BrowserVoice;
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    $params=['voice_uri'=>'hungarian-voice','voice_name'=>'Magyar hang','language'=>'hu-HU','rate'=>1.25,'pitch'=>1.15,'volume'=>0.7];
    check(BrowserVoice::parameters($params)===$params,'Precise fractional profile parameters');
    check(BrowserVoice::parameters(json_encode($params))===$params,'Stored JSON profile');
    foreach([['rate'=>9],['pitch'=>-1],['volume'=>2],['rate'=>[]],['rate'=>true],['language'=>'hu\"/><script>'],['voice_uri'=>"bad\nvalue"],['voice_name'=>str_repeat('x',257)]] as $bad) {
        try {BrowserVoice::parameters(array_replace($params,$bad));throw new RuntimeException('Invalid profile accepted');} catch(InvalidArgumentException) {}
    }
    $voices=new \mara\core\Voices();
    $id=$voices->insert(['name'=>'Magyar','provider'=>'browser','sample'=>'must-not-be-used.wav','reftext'=>'private reference','parameters'=>$params]);
    $saved=$voices->getById($id);
    check($saved['parameters']===$params,'Actual Voices round trip');
    check($saved['sample']===null&&$saved['reftext']===null,'No browser server sample/reference');
    $local=$voices->insert(['name'=>'Legacy','provider'=>'espeak','parameters'=>['pitch'=>'70','speed'=>'100']]);
    check($voices->getById($local)['parameters']['pitch']===70,'Existing integer pitch preserved');
    $controller=(new ReflectionClass(\mara\core\main::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty($controller,'VOC'))->setValue($controller,$voices);
    $_SESSION=['voice_settings_csrf'=>'fixture-csrf'];$_SERVER['REQUEST_METHOD']='POST';
    $GLOBALS['fixture_app']['model']=['voice_id'=>$id];
    ob_start();$controller->voiceavailable();$reply=json_decode(ob_get_clean(),true);
    check($reply['available']&&$reply['provider']==='browser'&&$reply['browser']===$params,'Actual descriptor route resolves selected voice');
    check(!isset($reply['sample'])&&!isset($reply['reftext']),'Descriptor excludes server fields');
    $_POST=['id'=>$id,'provider'=>'browser','name'=>'Edited','parameters'=>$params];
    ob_start();$controller->voicesave();$reply=json_decode(ob_get_clean(),true);
    check(http_response_code()===403&&!$reply['success'],'Save rejects missing CSRF');
    $_POST['csrf_token']='fixture-csrf';$_POST['parameters']['rate']='1.5';
    http_response_code(200);ob_start();$controller->voicesave();$reply=json_decode(ob_get_clean(),true);
    check($reply['success']&&$voices->getById($id)['parameters']['rate']===1.5,'Actual route saves browser profile');
    $_POST['parameters']['rate']='NaN';ob_start();$controller->voicesave();$reply=json_decode(ob_get_clean(),true);
    check(!$reply['success']&&$voices->getById($id)['parameters']['rate']===1.5,'Malformed data leaves profile unchanged');
    $_GET=['text'=>'Hello'];ob_start();$controller->voice();$reply=json_decode(ob_get_clean(),true);
    check(http_response_code()===409&&$reply['error']==='BROWSER_TTS_CLIENT_ONLY','No server audio synthesis for browser engine');
    $_POST=['id'=>$id,'csrf_token'=>'wrong'];ob_start();$controller->voicedelete();$reply=json_decode(ob_get_clean(),true);
    check(!$reply['success']&&$voices->getById($id)!==null,'Delete rejects wrong CSRF');
    $_POST['csrf_token']='fixture-csrf';ob_start();$controller->voicedelete();$reply=json_decode(ob_get_clean(),true);
    check($reply['success']&&$voices->getById($id)===null,'Actual route deletes profile');
    $GLOBALS['fixture_app']['model']=[];ob_start();$controller->voiceavailable();$reply=json_decode(ob_get_clean(),true);
    check(!$reply['available'],'No implicit browser voice without profile assignment');
    echo "PASS browser voice validation, actual profile storage, descriptor/save/delete routes, CSRF, local-provider compatibility and server-audio exclusion.\n";
}
