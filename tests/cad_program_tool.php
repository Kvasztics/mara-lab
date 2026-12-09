<?php
declare(strict_types=1);
namespace mara\core {
    final class CadDrawing {
        public static array $received=[];
        public static function createProgram(string $program,?string $base=null): array {
            self::$received[]=[$program,$base];return ['id'=>'program-test'];
        }
    }
}
namespace {
    define('LANG',['STATUS_CADPROGRAM'=>'CAD operations']);
    require dirname(__DIR__).'/core/tools/ToolInterface.php';
    $tool=require dirname(__DIR__).'/core/tools/CadProgram.tool.php';
    function check(bool $ok,string $message): void {if (!$ok) throw new \RuntimeException($message);}
    $program="rect('plate',0,0,120,80)\ncircle('h',10,10,diameter=6)";
    $tool->execute(['program'=>$program]);
    $id=str_repeat('a',32);$tool->execute(['program'=>"dim_width('plate')",'base_id'=>$id]);
    check(\mara\core\CadDrawing::$received===[[$program,null],["dim_width('plate')",$id]],'Exact program/base passed without escaping changes');
    foreach ([['program'=>[]],['program'=>'x','base_id'=>'../file'],['program'=>'x','base_id'=>42]] as $bad) {
        try {$tool->execute($bad);throw new \LogicException('Bad arguments accepted');}
        catch (\InvalidArgumentException $expected) {}
    }
    $parameters=$tool->definition()['function']['parameters'];
    check($parameters['required']===['program'],'Only scalar program text required');
    check($parameters['properties']['program']['type']==='string','Simple tool signature');
    echo "PASS: scalar CAD program tool, optional base ID, unchanged source and rejected malformed arguments\n";
}
