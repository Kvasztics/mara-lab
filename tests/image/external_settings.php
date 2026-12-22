<?php
declare(strict_types=1);
// Reuse the existing mysqli fixture, including its legacy external-chat regression checks.
require dirname(__DIR__).'/openai_settings.php';
require dirname(__DIR__,2).'/core/integration/ExternalImageException.php';
require dirname(__DIR__,2).'/core/integration/ExternalImageSettings.php';
define('LANG',parse_ini_file(dirname(__DIR__,2).'/public/assets/languages/en.ini'));
$config=['profile'=>'venice','url'=>'https://api.example.test/v1','timeout'=>300];
$settings=new \mara\core\Settings();
$settings->saveImageApi($config+['api_key'=>'DUMMY-FIRST-IMAGE-KEY']);
check($settings->values('image_api')['api_key']==='DUMMY-FIRST-IMAGE-KEY','Image token inserted without SQL migration.');
$safe=$settings->saveImageApi($config+['api_key'=>'']);
check(!isset($safe['api_key'])&&$safe['key_configured'],'Save response excludes stored token.');
check($settings->values('image_api')['api_key']==='DUMMY-FIRST-IMAGE-KEY','Blank input preserves image token.');
$settings->saveImageApi($config+['api_key'=>'DUMMY-REPLACEMENT-IMAGE-KEY']);
check($settings->values('image_api')['api_key']==='DUMMY-REPLACEMENT-IMAGE-KEY','Image token replaced.');
$before=SettingsConnection::$rows;
try {$settings->saveImageApi(['url'=>'https://bad.test?token=oops','api_key'=>'bad-key']);throw new LogicException('Expected validation failure.');}catch(\mara\core\integration\ExternalImageException){}
check(SettingsConnection::$rows===$before,'Invalid image settings do not mutate saved values.');
$settings->saveImageApi($config+['clear_key'=>true]);
check($settings->values('image_api')['api_key']==='','Explicit image-token deletion.');
check($settings->values('system')['image_backend']==='external','Save-and-use selects external backend.');
check($settings->values('openai')['api_key']==='','Chat token/config stays separate.');
echo "PASS image API settings: insert, keep/replace/delete, safe editor data, invalid-save preservation and chat isolation.\n";
