<?php
declare(strict_types=1);
final class ImageSettingsRenderUser { public static function isAdmin(): bool { return true; } }
class_alias(ImageSettingsRenderUser::class, 'mara\\core\\User');
require dirname(__DIR__).'/core/App.php';
require dirname(__DIR__).'/core/integration/ExternalImageException.php';
require dirname(__DIR__).'/core/integration/ExternalImageSettings.php';
define('LANG', parse_ini_file(dirname(__DIR__).'/public/assets/languages/'.(($argv[1] ?? 'en') === 'hu' ? 'hu' : 'en').'.ini'));
define('DIR_HOST', 'https://mara.test');
define('DIR_JS', DIR_HOST.'/assets/js');
define('DIR_TPL',dirname(__DIR__).'/tpl');
\mara\core\App::init(['system'=>['image_backend'=>'external', 'provider'=>'openai']]);
$providerdata=['openai'=>['url'=>'https://chat.example.test/v1'], 'llamacpp'=>[], 'ollama'=>[]];
$voices=$voiceproviders=$memoryModels=$logSources=[];
$tts=['provider'=>'', 'providers'=>[], 'xtts'=>[], 'piper'=>[], 'espeak'=>[]];
$stt=['provider'=>'', 'whisper'=>[]];
$slanguages=$sproviders='';$memoryToken='csrf-render-fixture';
$memgineEnabled=false;$memgineUrl='http://127.0.0.1:8079';$memgineTimeout=4000;$memoryModel='';$memoryPort=8085;
$externalImage=\mara\core\integration\ExternalImageSettings::forEditor([
    'profile'=>'venice', 'url'=>'https://images.example.test/v1', 'api_key'=>'PRIVATE-RENDER-SECRET', 'tool_model'=>'painting-model', 'timeout'=>300,
]);
ob_start();
require dirname(__DIR__).'/tpl/settings.tpl.php';
$html=ob_get_clean();
if (str_contains($html, 'PRIVATE-RENDER-SECRET')) throw new RuntimeException('Stored token leaked into settings HTML');
echo $html;
