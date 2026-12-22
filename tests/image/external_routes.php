<?php
declare(strict_types=1);
namespace mara\core {
    class User {public static bool $admin=true;public static function loggedIn():void{}public static function id():int{return 1;}public static function isAdmin():bool{return self::$admin;}}
    class Settings {
        public static array $config=['profile'=>'openai','url'=>'https://saved.example.test/v1','api_key'=>'DUMMY-SERVER-IMAGE-KEY','timeout'=>300];
        public static int $saves=0;
        public function values(string $group):array{return self::$config;}
        public function saveImageApi(array $values):array{self::$saves++;return \mara\core\integration\ExternalImageSettings::forEditor(self::$config);}
    }
}
namespace mara\core\ajax {
    function file_get_contents(string $path):string|false{return $path==='php://input'?$GLOBALS['fixtureImageInput']:\file_get_contents($path);}
}
namespace {
    ob_start();
    // Use the real HTTP adapter fixture and its protocol/storage regression suite.
    require __DIR__.'/external_api.php';
    require dirname(__DIR__,2).'/core/integration/ImageDiagnostics.php';
    require dirname(__DIR__,2).'/core/ajax/image_ajax.php';
    use mara\core\integration\ApiHttpFixture as HTTP;
    use mara\core\Settings;
    use mara\core\User;
    $_SERVER['REQUEST_METHOD']='POST';$_SESSION=['image_csrf_token'=>'csrf-fixture'];
    $controller=new \mara\core\ajax\image_ajax();
    function invokeImageRoute(object $controller,string $method,array $body):array{
        $GLOBALS['fixtureImageInput']=json_encode($body);http_response_code(200);ob_start();$controller->$method();$out=ob_get_clean();return json_decode($out,true,512,JSON_THROW_ON_ERROR);
    }
    $base=['backend'=>'external','job_id'=>str_repeat('a',32),'prompt'=>'A canal','model'=>'manual-image','image_count'=>1,'mode'=>'txt2img','csrf_token'=>'csrf-fixture'];
    $before=count(HTTP::$requests);
    $result=invokeImageRoute($controller,'generate',array_replace($base,['csrf_token'=>'wrong']));
    check(!$result['success']&&http_response_code()===403&&count(HTTP::$requests)===$before,'Bad generation CSRF blocked before API request.');
    $result=invokeImageRoute($controller,'generate',array_replace($base,['reference_images'=>['unexpected']]));
    check(!$result['success']&&count(HTTP::$requests)===$before,'Unsupported references rejected before paid request.');
    HTTP::push(json_encode(['data'=>[['b64_json'=>base64_encode($png)]]]));
    $result=invokeImageRoute($controller,'generate',$base);
    check($result['success']&&count($result['images'])===1&&str_contains($result['image'],'/genimages/user_1/'),'Real generation route saves to the authenticated user gallery.');
    HTTP::push('{"error":"invalid key"}','application/json',401);
    $result=invokeImageRoute($controller,'generate',$base);
    check(!$result['success']&&http_response_code()===502,'Upstream API authentication failure does not impersonate an expired Mara login.');
    User::$admin=false;$before=count(HTTP::$requests);
    $result=invokeImageRoute($controller,'externalsettings',['csrf_token'=>'csrf-fixture','action'=>'save','settings'=>['api_key'=>'unauthorized']]);
    check(!$result['success']&&http_response_code()===403&&Settings::$saves===0,'Non-admin cannot save API credentials.');
    User::$admin=true;
    $result=invokeImageRoute($controller,'externalsettings',['csrf_token'=>'bad','action'=>'test']);
    check(!$result['success']&&http_response_code()===403&&count(HTTP::$requests)===$before,'Test endpoint requires CSRF before network.');
    HTTP::push('{"data":[]}');
    $result=invokeImageRoute($controller,'externalsettings',['csrf_token'=>'csrf-fixture','action'=>'test','settings'=>['url'=>'https://draft-bad.test/v1','api_key'=>'not-the-saved-key']]);
    check($result['success']&&end(HTTP::$requests)['url']==='https://saved.example.test/v1/models','Test ignores draft URL/key and uses saved endpoint.');
    $result=invokeImageRoute($controller,'externalsettings',['csrf_token'=>'csrf-fixture','action'=>'save','settings'=>[]]);
    check($result['success']&&!str_contains(json_encode($result),'DUMMY-SERVER-IMAGE-KEY'),'Settings route never returns saved token.');
    $_SERVER['REQUEST_METHOD']='GET';$_GET=['backend'=>'external'];HTTP::push('{"data":[]}', 'application/json',404);
    ob_start();$controller->options();$result=json_decode(ob_get_clean(),true);
    check($result['success']&&$result['models']===[],'Generic endpoint without /models keeps manual ID mode available.');
    $events=\mara\core\integration\ImageDiagnostics::read(1);
    check(!str_contains(json_encode($events),'DUMMY-SERVER-IMAGE-KEY'),'Application image log excludes API credential.');
    ob_end_clean();
    echo "PASS external image routes: real generator/gallery, CSRF, admin-only settings, saved-endpoint probe, safe editor/log and manual catalogue fallback.\n";
}
