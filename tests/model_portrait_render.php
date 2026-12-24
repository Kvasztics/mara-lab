<?php
declare(strict_types=1);
define('LANG',parse_ini_file(dirname(__DIR__).'/public/assets/languages/'.(($argv[1]??'en')==='hu'?'hu':'en').'.ini'));
define('DIR_JS','https://mara.test/assets/js');
$card_csrf_token='csrf';$id=3;$modelimages='';
require dirname(__DIR__).'/tpl/model_portrait.tpl.php';
echo '<img id="model-avatar"><input id="hidden-image-input">';
