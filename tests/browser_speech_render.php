<?php
declare(strict_types=1);
final class BrowserRenderUser {public static function isAdmin(): bool {return true;}}
class_alias(BrowserRenderUser::class,'mara\\core\\User');
require dirname(__DIR__).'/core/App.php';
require dirname(__DIR__).'/core/integration/ExternalImageException.php';
require dirname(__DIR__).'/core/integration/ExternalImageSettings.php';
define('LANG',parse_ini_file(dirname(__DIR__).'/public/assets/languages/'.(($argv[1]??'hu')==='en'?'en':'hu').'.ini'));
define('DIR_HOST','https://mara.test');define('DIR_JS',DIR_HOST.'/assets/js');define('DIR_TPL',dirname(__DIR__).'/tpl');
\mara\core\App::init(['system'=>['image_backend'=>'external','provider'=>'openai']]);
$providerdata=[];$memoryModels=$logSources=[];$voiceproviders=['xtts','piper','espeak','browser','edge'];
$voices=[['id'=>1,'provider'=>'browser','name'=>'Magyar profil','parameters'=>['voice_uri'=>'hu-one','voice_name'=>'Magyar hang','language'=>'hu-HU','rate'=>1.25,'pitch'=>1.15,'volume'=>0.7]]];
$voiceCsrf='voice-fixture-csrf';$tts=['xtts'=>[],'piper'=>[],'espeak'=>[]];$stt=['provider'=>'browser','whisper'=>[]];
$slanguages=$sproviders='';$memoryToken='memory-fixture';$memgineEnabled=false;$memgineUrl='';$memgineTimeout=4000;$memoryModel='';$memoryPort=8085;
$externalImage=\mara\core\integration\ExternalImageSettings::forEditor([]);
require DIR_TPL.'/settings.tpl.php';
