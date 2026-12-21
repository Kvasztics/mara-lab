<?php
declare(strict_types=1);

namespace mara\core {
    final class User {
        public static bool $admin=true;
        public static function loggedIn(): void {}
        public static function isAdmin(): bool { return self::$admin; }
    }
    final class ServiceManager {
        public static array $calls=[];
        public static bool $success=true;
        public function configureQwen(array $settings): array {
            self::$calls[]=$settings;
            return ['success'=>self::$success,'output'=>'fixture'];
        }
    }
}
namespace mara\core\ajax {
    function file_get_contents(string $path): string {return json_encode($GLOBALS['testBody'], JSON_THROW_ON_ERROR);}
    function session_write_close(): bool {return true;}
    function header(...$args): void {}
}
namespace mara\core\integration {
    function is_readable(string $path): bool {return true;}
    function file_get_contents(...$args): string {
        $values=$GLOBALS['validLaunch'];
        return json_encode(['defaults'=>$values,'settings'=>$values], JSON_THROW_ON_ERROR);
    }
}
namespace {
    use mara\core\User;
    use mara\core\ServiceManager;
    use mara\core\ajax\image_ajax;
    $root=dirname(__DIR__,2);
    define('LANG',parse_ini_file($root.'/public/assets/languages/en.ini',false,INI_SCANNER_RAW));
    require $root.'/core/integration/QwenLaunchSettings.php';
    require $root.'/core/ajax/image_ajax.php';
    $validLaunch=['vram_half_gib'=>18,'cpu_offload'=>true,'diffusion_fa'=>true,
        'prefix_cache'=>true,'cache_type'=>'auto','verbose'=>true,'rng'=>'cpu'];
    $_SESSION=['image_csrf_token'=>'fixture'];
    $_SERVER['REQUEST_METHOD']='POST';
    $base=['backend'=>'qwen2','action'=>'save-qwen-launch','csrf_token'=>'fixture','settings'=>$validLaunch];
    function runRequest(array $body, int $status, bool $success): void {
        $GLOBALS['testBody']=$body;
        http_response_code(200);
        ob_start();(new image_ajax())->server();$result=json_decode(ob_get_clean(),true);
        if(http_response_code()!==$status || $result['success']!==$success)throw new RuntimeException('Unexpected API result: '.json_encode($result));
    }
    runRequest($base,200,true);
    User::$admin=false;
    runRequest($base,403,false);
    User::$admin=true;
    runRequest(array_replace($base,['csrf_token'=>'wrong']),403,false);
    runRequest(array_replace($base,['backend'=>'forge']),400,false);
    runRequest(array_replace($base,['settings'=>array_replace($validLaunch,['cache_type'=>'auto;id'])]),400,false);
    runRequest(array_replace($base,['settings'=>array_replace($validLaunch,['rng'=>'cuda;id'])]),400,false);
    if(count(ServiceManager::$calls)!==1 || ServiceManager::$calls[0]!==$validLaunch)
        throw new RuntimeException('Unauthorized configuration reached helper');
    ServiceManager::$success=false;
    runRequest($base,500,false);
    echo "Qwen API authorization and helper result: PASS\n";
}
