<?php
declare(strict_types=1);
namespace mara\core {
    function is_uploaded_file(string $path): bool { return $path===($GLOBALS['portraitFixture']??null) && is_file($path); }
    final class User {
        public static bool $admin=false;
        public static function loggedIn(): void {}
        public static function id(): int { return 7; }
        public static function isAdmin(): bool { return self::$admin; }
    }
    final class Models {
        public function portraitInUse(string $name): bool {return in_array($name,$GLOBALS['portraitUsed']??[],true);}
        public function getById(int $id): ?array { return in_array($id,[1,2],true)?['id'=>$id,'user_id'=>$id===1?7:8]:null; }
    }
}
namespace {
    require dirname(__DIR__).'/core/integration/ImageInput.php';
    require dirname(__DIR__).'/core/ModelPortrait.php';
    require dirname(__DIR__).'/core/ajax/model_ajax.php';
    define('LANG',parse_ini_file(dirname(__DIR__).'/public/assets/languages/en.ini'));
    define('DIR_ROOT',sys_get_temp_dir().'/mara-portrait-'.bin2hex(random_bytes(6)));
    define('DIR_HOST','https://mara.test');
    mkdir(DIR_ROOT.'/public/assets/img/models',0700,true);
    $GLOBALS['portraitFixture']=DIR_ROOT.'/fixture-upload';
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==');
    file_put_contents($GLOBALS['portraitFixture'],$png);
    $controller=(new ReflectionClass(\mara\core\ajax\model_ajax::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty($controller,'MOD'))->setValue($controller,new \mara\core\Models());
    $_SESSION=['character_card_csrf'=>'portrait-csrf'];$_SERVER['REQUEST_METHOD']='POST';
    $_FILES=['image'=>['tmp_name'=>$GLOBALS['portraitFixture'],'name'=>'../../arbitrary.php','error'=>UPLOAD_ERR_OK]];
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    function invoke(object $controller,array $post): array {
        $_POST=$post;http_response_code(200);ob_start();$controller->uploadportrait();return json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
    }
    function clean(string $path): void {
        if (is_dir($path) && !is_link($path)) {foreach(new DirectoryIterator($path) as $p)if(!$p->isDot())clean($p->getPathname());rmdir($path);}else unlink($path);
    }
    try {
        $result=invoke($controller,['token'=>'wrong','model_id'=>'1']);
        check(!$result['success'] && http_response_code()===403,'CSRF blocks before file processing');
        $result=invoke($controller,['token'=>'portrait-csrf','model_id'=>'2']);
        check(!$result['success'] && http_response_code()===403,'Other users character cannot receive an upload');
        $result=invoke($controller,['token'=>'portrait-csrf','model_id'=>'1']);
        check($result['success'] && preg_match('/\Aportrait_7_[a-f0-9]{32}\.png\z/D',$result['filename'])===1,'Actual raster MIME determines random server filename; user filename cannot control path or extension');
        $path=DIR_ROOT.'/public/assets/img/models/'.$result['filename'];
        check(file_get_contents($path)===$png && (fileperms($path)&0777)===0644,'Uploaded bytes preserved with public portrait permissions');
        $delete=function(array $post)use($controller){$_POST=$post;ob_start();$controller->deleteportrait();return json_decode(ob_get_clean(),true);};
        $bad=$delete(['token'=>'wrong','filename'=>$result['filename']]);check(!$bad['success']&&is_file($path),'Delete CSRF protects file');
        $GLOBALS['portraitUsed']=[$result['filename']];
        $bad=$delete(['token'=>'portrait-csrf','filename'=>$result['filename']]);check(!$bad['success']&&is_file($path),'Used portrait protected');
        $GLOBALS['portraitUsed']=[];
        $bad=$delete(['token'=>'portrait-csrf','filename'=>'../fixture-upload']);check(!$bad['success']&&is_file($GLOBALS['portraitFixture']),'Traversal rejected');
        check(!\mara\core\ModelPortrait::canDelete('noimage.png',7,true),'Fallback portrait protected');
        check(!\mara\core\ModelPortrait::canDelete('portrait_8_'.str_repeat('a',32).'.png',7,false),'Other user upload protected');
        $disposable='portrait_7_'.str_repeat('b',32).'.png';file_put_contents(dirname($path).'/'.$disposable,$png);
        $ok=$delete(['token'=>'portrait-csrf','filename'=>$disposable]);check($ok['success']&&!is_file(dirname($path).'/'.$disposable),'Owned unused portrait deleted');
        $stock='unused-stock.png';file_put_contents(dirname($path).'/'.$stock,$png);
        $bad=$delete(['token'=>'portrait-csrf','filename'=>$stock]);check(!$bad['success'],'Only administrator can delete legacy shared portraits');
        \mara\core\User::$admin=true;
        $ok=$delete(['token'=>'portrait-csrf','filename'=>$stock]);check($ok['success']&&!is_file(dirname($path).'/'.$stock),'Administrator deletes unused shared portrait');
        \mara\core\User::$admin=false;

        file_put_contents($GLOBALS['portraitFixture'],'<svg onload="alert(1)"></svg>');
        $bad=invoke($controller,['token'=>'portrait-csrf','model_id'=>'1']);
        check(!$bad['success'] && http_response_code()===400 && count(glob(DIR_ROOT.'/public/assets/img/models/portrait_*'))===1,'Non-raster input rejected without new gallery file');
        file_put_contents($GLOBALS['portraitFixture'],$png);
        $_FILES['image']['error']=UPLOAD_ERR_INI_SIZE;
        check(!invoke($controller,['token'=>'portrait-csrf','model_id'=>'0'])['success'],'PHP upload errors are rejected');
        $_FILES['image']['error']=UPLOAD_ERR_OK;
        check(invoke($controller,['token'=>'portrait-csrf','model_id'=>'0'])['success'],'New character portrait may be uploaded before character creation');
        echo "PASS portrait upload: real route/service, CSRF, character ownership, raster validation, safe filenames, permissions, bytes and new-character flow.\n";
    } finally {clean(DIR_ROOT);}
}
