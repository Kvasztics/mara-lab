<?php
declare(strict_types=1);
namespace mara\core {
    class User {public static bool $admin=true;public static function loggedIn(): void {}public static function isAdmin(): bool {return self::$admin;}}
    class Settings {
        public static array $writes=[];
        public function values(string $group): array {return $group==='openai'?['url'=>'https://saved.test/v1','api_key'=>'server-only-dummy-key']:[];}
        public function getLanguages(mixed $selected): string {return '';}
        public function getProviders(string $selected): string {return '';}
        public function getProviderNames(): array {return ['llamacpp','openai'];}
        public function setValue(string $group,string $key,string $value): bool {self::$writes[]=$group.'.'.$key;return true;}
        public function saveExternalApi(array $values): void {self::$writes[]='external-save';}
    }
    class Models {public function getSelectModelList(): array {return ['models'=>''];}}
    class Voices {public function getAll(): array {return [];}}
    class LogViewer {public static function sources(): array {return [];}}
    class Memgine {
        public static function enabled(): bool {return false;}
        public static function url(): string {return 'http://127.0.0.1:8079';}
        public static function timeout(): int {return 1000;}
    }
    trait CharacterCards {}
    trait Render {public static array $page=[];public function show(array $options): void {self::$page=$options['pagedata'];}}
}
namespace mara\core\provider {
    class ProviderManager {public function getLlamaCppModelOptions(): array {return [];}}
    class ProviderFactory {
        public static array $calls=[];
        public static function create(string $provider,array $config): object {
            self::$calls[]=[$provider,$config];
            return new class {public function models(): array {return [];}};
        }
    }
}
namespace {
    require dirname(__DIR__).'/core/App.php';
    require dirname(__DIR__).'/core/main.php';
    require dirname(__DIR__).'/core/integration/ExternalImageException.php';
    require dirname(__DIR__).'/core/integration/ExternalImageSettings.php';
    define('DIR_TPL','/unused');define('DIR_HOST','https://mara.test');define('PROVIDERS',['llamacpp','ollama','openai']);
    define('LANG',['SETTINGS_RUNNING'=>'OK','SETTINGS_STOPPED'=>'FAIL','EXTERNAL_ERROR_FORBIDDEN'=>'FORBIDDEN','EXTERNAL_ERROR_CONFIG'=>'CONFIG','MSG_SAVE_OK'=>'SAVED']);
    use mara\core\User;use mara\core\Settings;use mara\core\App;use mara\core\provider\ProviderFactory;
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    App::init(['system'=>['provider'=>'openai','language'=>'en'],'provider'=>['openai'=>['url'=>'https://saved.test/v1','api_key'=>'server-only-dummy-key']]]);
    $_SERVER['REQUEST_METHOD']='POST';$_SESSION=['memory_settings_csrf'=>'csrf-fixture'];
    $controller=(new ReflectionClass(\mara\core\main::class))->newInstanceWithoutConstructor();
    foreach(['SET'=>new Settings(),'MOD'=>new \mara\core\Models(),'VOC'=>new \mara\core\Voices()] as $name=>$value)(new ReflectionProperty($controller,$name))->setValue($controller,$value);
    ob_start();
    $controller->settings();
    check(!str_contains(json_encode($controller::$page),'server-only-dummy-key'),'Settings render data excludes API secret.');
    check($controller::$page['providerdata']['openai']['url']==='https://saved.test/v1','Editor gets endpoint only.');
    $_POST=['provider'=>'openai','url'=>'https://attacker-draft.test/v1','csrf_token'=>'csrf-fixture'];
    $controller->providertest();
    check(ProviderFactory::$calls[0][1]['url']==='https://saved.test/v1','Connection test uses saved endpoint, never caller supplied URL with stored key.');
    $_POST['csrf_token']='wrong';$controller->providertest();
    check(http_response_code()===403&&count(ProviderFactory::$calls)===1,'Invalid CSRF blocks remote test before HTTP.');
    User::$admin=false;$_POST['csrf_token']='csrf-fixture';$controller->providertest();
    check(count(ProviderFactory::$calls)===1,'Non-admin cannot probe remote API.');
    $_POST=['provider_data'=>json_encode(['openai'=>['url'=>'https://bad.test','api_key'=>'bad-key']]),'tts_data'=>['openai'=>['url'=>'https://bad.test','api_key'=>'bad-key']]];
    $controller->settingssave();
    check(!array_filter(Settings::$writes,fn($key)=>str_starts_with($key,'openai.')),'Legacy provider/TTS paths cannot overwrite protected API settings.');
    $before=Settings::$writes;
    // Unauthorized settingssave exits, so validate the outcome at shutdown.
    register_shutdown_function(static function()use($before):void{
        check(http_response_code()===403&&Settings::$writes===$before,'Non-admin save denied without writes.');
        ob_end_clean();
        echo "PASS OpenAI routes: no browser secret, saved endpoint test, CSRF/admin gates and legacy-write bypass protection.\n";
    });
    $_POST=['external_api'=>['url'=>'https://bad.test','api_key'=>'bad-key'],'external_api_csrf'=>'csrf-fixture'];
    $controller->settingssave();
}
