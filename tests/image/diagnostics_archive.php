<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/core/integration/ImageDiagnostics.php';
require dirname(__DIR__,2).'/core/integration/ImageArchive.php';
use mara\core\integration\{ImageDiagnostics,ImageArchive};
function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$root=sys_get_temp_dir().'/mara-image-test-'.bin2hex(random_bytes(5));mkdir($root);define('DIR_ROOT',$root);
try {
 ImageDiagnostics::record(7,'error',['message'=>'CUDA out of memory','prompt'=>'private prompt','init_images'=>['private image']]);
 check(count(ImageDiagnostics::read(7))===1,'Own log available');
 check(ImageDiagnostics::read(8)===[],'Other user log isolated');
 $log=json_encode(ImageDiagnostics::read(7));check(!str_contains($log,'private'),'Request fields excluded');
 check(ImageDiagnostics::memoryError('CUDA out of memory'),'Memory classified');
 check(!str_contains(ImageDiagnostics::backendDetail('{"images":["secret"],"prompt":"private"}'),'secret'),'No request echo logged');
 check(!str_contains(ImageDiagnostics::clean('Bearer abcd https://x/?token=abcd'),'abcd'),'Credentials scrubbed');
 $gallery=$root.'/gallery';mkdir($gallery);
 $name='gen_20261220_120000_'.str_repeat('a',16).'.png';file_put_contents($gallery.'/'.$name,"PNG\0fixture\xff");
 $archive=ImageArchive::create($gallery,[$name]);$zip=stream_get_contents($archive);fclose($archive);
 check(str_starts_with($zip,"PK\x03\x04"),'ZIP signature');
 foreach([['../outside.png'],[$name,'bad'],[],[42]] as $names){
  $failed=false;try{$a=ImageArchive::create($gallery,$names);fclose($a);}catch(Throwable){$failed=true;}
  check($failed,'Invalid names rejected before download');
 }
 $link='gen_20261220_120001_'.str_repeat('b',16).'.png';symlink($gallery.'/'.$name,$gallery.'/'.$link);
 $failed=false;try{ImageArchive::create($gallery,[$link]);}catch(Throwable){$failed=true;}check($failed,'Symlink rejected');
 echo json_encode(['pass'=>true,'zip'=>base64_encode($zip),'name'=>$name]);
} finally {
 foreach(glob($root.'/gallery/*')?:[] as $p)unlink($p);
 @rmdir($root.'/gallery');foreach(glob($root.'/var/log/*')?:[] as $p)unlink($p);
 @rmdir($root.'/var/log');@rmdir($root.'/var');rmdir($root);
}
