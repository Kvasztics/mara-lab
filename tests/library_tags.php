<?php
declare(strict_types=1);
namespace mara\core {
    class User {public static function id(): int {return 7;}public static function loggedIn(): void {}}
    class Memgine {
        public static array $calls=[];
        public static function library(string $action,int $user,array $fields): array {
            self::$calls[]=[$action,$user,$fields];return ['saved'=>true];
        }
    }
}
namespace {
    require dirname(__DIR__).'/core/ajax/library_ajax.php';
    $_SERVER['REQUEST_METHOD']='POST';$_SESSION=['library_csrf'=>'test-token'];
    function callAction(array $body): array {
        $_POST=$body+['token'=>'test-token'];ob_start();(new \mara\core\ajax\library_ajax())->action();return json_decode(ob_get_clean(),true);
    }
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    callAction(['operation'=>'list','tag'=>'víztisztítás','user_id'=>'999']);
    $call=end(\mara\core\Memgine::$calls);check($call===['list',7,['tag'=>'víztisztítás']],'Filter is forwarded using session user only');
    callAction(['operation'=>'description-save','file_id'=>str_repeat('a',32),'version'=>str_repeat('b',64),'description'=>'Description','tags'=>'víz, tervek','tags_version'=>str_repeat('c',64)]);
    $call=end(\mara\core\Memgine::$calls);check($call[1]===7 && $call[2]['tags']==='víz, tervek' && $call[2]['tags_version']===str_repeat('c',64),'Tags/version forwarded');
    $before=count(\mara\core\Memgine::$calls);
    $error=callAction(['operation'=>'description-save','file_id'=>str_repeat('a',32),'version'=>str_repeat('b',64),'description'=>'Description','tags'=>['invalid'],'tags_version'=>str_repeat('c',64)]);
    check(isset($error['error']) && count(\mara\core\Memgine::$calls)===$before,'Invalid tags rejected before API request');
    $error=callAction(['operation'=>'list','tag'=>'private','token'=>'wrong']);check($error['error']==='library_request','CSRF still required');
    echo "PASS: library tag filter/save forwarding, session user scope, invalid input and CSRF rejection\n";
}
