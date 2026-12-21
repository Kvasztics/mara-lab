<?php
declare(strict_types=1);
namespace mara\core {class App {public static function get($key,$default=''){return $default;}}class User {public static function isAdmin(){return true;}}}
namespace {
 $root=dirname(__DIR__,2);define('DIR_TPL',$root.'/tpl');define('DIR_HOST','http://mara.test');define('DIR_CSS','/css');define('DIR_JS','/js');
 define('LANG',parse_ini_file($root.'/public/assets/languages/en.ini',false,INI_SCANNER_RAW));
 $backend='qwen2';$lang='en';$csrfToken='fixture-csrf';
 require $root.'/tpl/imgheader.tpl.php';require $root.'/tpl/imgmain.tpl.php';
}
