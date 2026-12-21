<?php
declare(strict_types=1);
namespace mara\core {class App {public static function get($key,$default=''){return getenv('MARA_TEST_SAVED_TIMEOUT') && $key==='system.qwen2_image_timeout' ? getenv('MARA_TEST_SAVED_TIMEOUT') : $default;}}class User {public static function isAdmin(){return getenv('MARA_TEST_ADMIN')!=='0';}}}
namespace {
 $root=dirname(__DIR__,2);define('DIR_TPL',$root.'/tpl');define('DIR_HOST','http://mara.test');define('DIR_CSS','/css');define('DIR_JS','/js');
 $lang=getenv('MARA_TEST_LANG')==='hu'?'hu':'en';
 define('LANG',parse_ini_file($root.'/public/assets/languages/'.$lang.'.ini',false,INI_SCANNER_RAW));
 require $root.'/core/integration/ImageRuntimeSettings.php';
 require $root.'/core/integration/ImageSizes.php';
 require $root.'/core/integration/ImageInput.php';
 require $root.'/core/integration/QwenGenerationSettings.php';
 require $root.'/core/integration/QwenLaunchSettings.php';
 if(getenv('MARA_TEST_NO_QWEN_LAUNCH')!=='1'){
     $values=['vram_half_gib'=>18,'cpu_offload'=>true,'diffusion_fa'=>true,'prefix_cache'=>true,'cache_type'=>'auto','verbose'=>true,'rng'=>'auto'];
     $qwenLaunch=['settings'=>$values,'defaults'=>$values];
 }
 require $root.'/core/integration/ForgeLaunchSettings.php';
 if(getenv('MARA_TEST_NO_FORGE_LAUNCH')!=='1'){
     $values=['vram_mode'=>'auto','attention'=>'auto','upcast'=>'auto','offload'=>false,'cuda_malloc'=>false,
         'cuda_stream'=>false,'pin_shared_memory'=>false,'disable_xformers'=>false];
     $forgeLaunch=['settings'=>$values,'defaults'=>$values];
 }
 $backend=getenv('MARA_TEST_BACKEND')==='forge'?'forge':'qwen2';$csrfToken='fixture-csrf';
 require $root.'/tpl/imgheader.tpl.php';require $root.'/tpl/imgmain.tpl.php';
}
