<?php
declare(strict_types=1);
namespace mara\database {
    final class mModels {
        public static array $calls = [];
        public function getAll(int $userId, bool $admin = false, ?string $provider = null): array {
            self::$calls[] = [$userId, $admin, $provider];
            $models = [
                ['id'=>1,'name'=>'Hugi','provider'=>'llamacpp','image'=>'hugi.png'],
                ['id'=>2,'name'=>'Felicity','provider'=>'openai','image'=>'felicity.png'],
                ['id'=>3,'name'=>'Verity','provider'=>'openai','image'=>'verity.png'],
            ];
            return array_values(array_filter($models, static fn(array $model): bool => $model['provider'] === $provider));
        }
    }
}
namespace mara\core {
    final class User {
        public static bool $admin = false;
        public static function id(): int { return 7; }
        public static function isAdmin(): bool { return self::$admin; }
    }
}
namespace {
    define('DIR_HOST', 'http://mara.test');
    define('DIR_TPL', dirname(__DIR__).'/tpl');
    define('LANG', ['MSG_NO_MODEL'=>'No models for this engine', 'MSG_NO_MODEL_ID'=>'Select a model']);
    require dirname(__DIR__).'/core/App.php';
    require dirname(__DIR__).'/core/Template.php';
    require dirname(__DIR__).'/core/Models.php';
    $reflection = new ReflectionClass(\mara\core\Models::class);
    $models = $reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('repository')->setValue($models, new \mara\database\mModels());
    function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
    foreach ([false, true] as $admin) {
        \mara\core\User::$admin = $admin;
        \mara\core\App::init(['system'=>['provider'=>'llamacpp']]);
        $_SESSION = ['model_id'=>1];
        $result = $models->getSelectModelList();
        check(str_contains($result['models'], 'Hugi') && !str_contains($result['models'], 'Felicity') && !str_contains($result['models'], 'Verity'), 'llama.cpp sidebar contains only its characters');
        check(str_contains($result['models'], 'value="1" selected'), 'Existing active model remains selected');
        check($result['image']==='http://mara.test/assets/img/models/hugi.png', 'Selected portrait preserved');
        \mara\core\App::set('system.provider', 'openai');
        $result = $models->getSelectModelList();
        check(!str_contains($result['models'], 'Hugi') && str_contains($result['models'], 'Felicity') && str_contains($result['models'], 'Verity'), 'API sidebar contains only its characters');
        check(str_contains($result['models'], 'value="" selected disabled'), 'Switching engines does not silently activate the first character');
        $_SESSION['model_id'] = 3;
        check(str_contains($models->getSelectModelList()['models'], 'value="3" selected'), 'Correct API character selected');
        \mara\core\App::set('system.provider', 'ollama');
        $result = $models->getSelectModelList();
        check(str_contains($result['models'], 'No models for this engine') && !str_contains($result['models'], 'Verity'), 'Empty engine never falls back to another engine');
        check(end(\mara\database\mModels::$calls)===[7,$admin,'ollama'], 'Repository retains user/admin scope and receives engine filter');
    }
    echo "PASS sidebar provider filter: local/API/empty catalogues, user/admin scope, selection and portrait.\n";
}
