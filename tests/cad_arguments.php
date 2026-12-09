<?php
declare(strict_types=1);
namespace mara\core {
    final class CadDrawing {
        public static array $received=[];
        public static function create(array $drawing): array { self::$received[]=$drawing;return ['id'=>'test']; }
    }
}
namespace {
    define('LANG',['STATUS_CREATECAD'=>'Creating CAD']);
    require dirname(__DIR__).'/core/tools/ToolInterface.php';
    $tool=require dirname(__DIR__).'/core/tools/CreateCad.tool.php';
    function check(bool $ok,string $message): void { if (!$ok) throw new \RuntimeException($message); }
    $drawing=['schema_version'=>1,'units'=>'mm','title'=>'Lemezkontúr és Furatok','entities'=>[
        ['id'=>'plate','type'=>'rectangle','x'=>-60,'y'=>-40,'width'=>120,'height'=>80],
        ['id'=>'hole','type'=>'circle','cx'=>50,'cy'=>30,'radius'=>3]
    ]];
    $tool->execute(['drawing'=>$drawing]);
    $tool->execute(['drawing'=>json_encode($drawing,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    check(count(\mara\core\CadDrawing::$received)===2,'Both object and valid JSON string accepted');
    check(\mara\core\CadDrawing::$received[0]===$drawing && \mara\core\CadDrawing::$received[1]===$drawing,'Geometry unchanged');
    $badJson='{"entities":[{"id":"hole_4","type":"circle","cx":50,cy**: 34**, radius: 3}]}';
    foreach ([$badJson,'{','```json {"entities":[]} ```','null','42','"plain text"','[]',null,[],true] as $value) {
        try { $tool->execute(['drawing'=>$value]);throw new \LogicException('Invalid argument accepted'); }
        catch (\InvalidArgumentException $expected) {}
    }
    check(count(\mara\core\CadDrawing::$received)===2,'Invalid data never reached drawing engine');
    try { $tool->execute(['drawing'=>$badJson]); }
    catch (\InvalidArgumentException $error) { check(str_contains($error->getMessage(),'Correct the full drawing') && str_contains($error->getMessage(),'double-quoted'),'Repair instruction returned'); }
    try { $tool->execute(['drawing'=>str_repeat('x',262145)]);throw new \LogicException('Oversize input accepted'); }
    catch (\InvalidArgumentException $expected) {}
    echo "PASS: nested JSON decoding, unchanged geometry, malformed Aslaug-style JSON rejected, scalar/list rejection, size limit and correction feedback\n";
}
