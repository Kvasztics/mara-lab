<?php
declare(strict_types=1);
namespace mara\core {
    final class User {
        public static bool $admin = true;
        public static function loggedIn(): void {}
        public static function isAdmin(): bool { return self::$admin; }
    }
}
namespace {
    ob_start();
    require __DIR__.'/image/external_settings.php';
    require dirname(__DIR__).'/core/Render.php';
    require dirname(__DIR__).'/core/CharacterCards.php';
    require dirname(__DIR__).'/core/main.php';
    define('DIR_HOST', 'https://mara.test');
    define('PROVIDERS', ['llamacpp', 'ollama']);
    $reflection = new ReflectionClass(\mara\core\main::class);
    $controller = $reflection->newInstanceWithoutConstructor();
    $settings = new \mara\core\Settings();
    $reflection->getProperty('SET')->setValue($controller, $settings);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SESSION = ['memory_settings_csrf'=>'image-settings-csrf'];
    $_POST = ['image_backend'=>'external', 'qwen2_url'=>'http://127.0.0.1:7866', 'forge_url'=>'http://127.0.0.1:7861',
        'image_api_csrf'=>'image-settings-csrf', 'image_api'=>['profile'=>'venice', 'url'=>'https://images.example.test/v1',
            'api_key'=>'DUMMY-PRIVATE-IMAGE-TOKEN', 'timeout'=>'300', 'tool_model'=>'painting-model']];
    $scenario = $argv[1] ?? '';
    if (in_array($scenario, ['csrf', 'admin', 'invalid'], true)) {
        if ($scenario === 'csrf') $_POST['image_api_csrf'] = 'wrong';
        if ($scenario === 'admin') \mara\core\User::$admin = false;
        if ($scenario === 'invalid') $_POST['image_api']['url'] = 'https://bad.test/?token=oops';
        $before = SettingsConnection::$rows;
        register_shutdown_function(static function () use ($before, $scenario): void {
            check(SettingsConnection::$rows === $before, 'Rejected settings must not mutate any stored configuration');
            check(http_response_code() === ($scenario === 'invalid' ? 400 : 403), 'Rejected settings return expected status');
            ob_end_clean();
            echo 'PASS general image settings rejection: '.$scenario."\n";
        });
        $controller->settingssave();
        throw new RuntimeException('Invalid settings unexpectedly returned');
    }
    $controller->settingssave();
    $config = $settings->values('image_api');
    check($config['tool_model']==='painting-model' && $config['url']==='https://images.example.test/v1', 'General Settings writes the existing shared image API configuration');
    $_POST['image_api']['api_key']='';
    $controller->settingssave();
    check($settings->values('image_api')['api_key']==='DUMMY-PRIVATE-IMAGE-TOKEN', 'General Settings blank input preserves the stored image key');
    $_POST['image_api']['clear_key']='1';
    $controller->settingssave();
    check($settings->values('image_api')['api_key']==='', 'HTML checkbox is normalized to explicit token deletion');
    check($settings->values('openai')['url']!=='https://images.example.test/v1', 'Chat endpoint remains independent');
    ob_end_clean();
    echo "PASS general image settings: real save controller, shared URL/model, blank preservation, checkbox deletion and chat isolation.\n";
}
