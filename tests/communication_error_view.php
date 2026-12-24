<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/App.php';
$root=sys_get_temp_dir().'/mara-log-view-'.bin2hex(random_bytes(6));
mkdir($root.'/core',0700,true);mkdir($root.'/var/log',0700,true);
// Copy unmodified production source so its private log path stays in the fixture.
copy(dirname(__DIR__).'/core/LogViewer.php',$root.'/core/LogViewer.php');
require $root.'/core/LogViewer.php';
try {
    $body=json_encode(['http_status'=>400,'raw_response'=>str_repeat('diagnostic ',80000)],JSON_THROW_ON_ERROR);
    file_put_contents($root.'/var/log/model-communication.log',$body."\n");
    $result=\mara\core\LogViewer::read('communication');
    if ($result['text']!==$body || $result['lines']!==1) throw new RuntimeException('Large bounded error entry disappeared from communication viewer');
    echo "PASS communication viewer retains a large error record beyond the previous 256 KiB tail limit.\n";
} finally {
    unlink($root.'/var/log/model-communication.log');unlink($root.'/core/LogViewer.php');
    rmdir($root.'/var/log');rmdir($root.'/var');rmdir($root.'/core');rmdir($root);
}
