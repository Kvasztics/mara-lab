<?php
declare(strict_types=1);
namespace mara\core {
    final class User { public static int $user=7; public static function id(): int { return self::$user; } }
}
namespace {
    $root=sys_get_temp_dir().'/mara-cad-test-'.bin2hex(random_bytes(8));
    define('DIR_ROOT',$root);define('DIR_TPL',dirname(__DIR__).'/tpl');define('DIR_HOST','https://mara.test');
    define('LANG',['STATUS_CREATECAD'=>'Creating CAD','CAD_UNITS_NOTE'=>'Millimetres','CAD_ENTITY_COUNT'=>'Elements',
        'CAD_DOWNLOAD_PROGRAM'=>'Program','CAD_OPEN_PREVIEW'=>'Preview','CAD_DOWNLOAD_DXF'=>'DXF','CAD_DOWNLOAD_JSON'=>'JSON','CAD_MISSING'=>'Unavailable',
        'CAD_RUNTIME_ERROR'=>'Runtime missing','CAD_STORAGE_ERROR'=>'Storage unavailable','CAD_STORAGE_FULL'=>'Storage full',
        'CAD_TIMEOUT'=>'Timeout','CAD_GENERATION_ERROR'=>'Failed']);
    require dirname(__DIR__).'/core/CadDrawing.php';require dirname(__DIR__).'/core/Template.php';
    require dirname(__DIR__).'/core/tools/ToolInterface.php';
    $tool=require dirname(__DIR__).'/core/tools/CreateCad.tool.php';
    function check(bool $valid,string $message): void { if (!$valid) throw new \RuntimeException($message); }
    $id=str_repeat('a',32);$dir=$root.'/var/cad/user_7/'.$id;
    mkdir($dir,0700,true);
    try {
        file_put_contents($dir.'/drawing.report.json',json_encode(['entity_count'=>5,'bounds_mm'=>[0,0,120,80]]));
        file_put_contents($dir.'/drawing.drawing.json',json_encode(['title'=>'Plate <script>oops</script>']));
        file_put_contents($dir.'/drawing.svg','<svg xmlns="http://www.w3.org/2000/svg"/>');
        file_put_contents($dir.'/drawing.html','<!doctype html><title>Preview</title>');
        file_put_contents($dir.'/drawing.dxf','DXF');
        $metadata=\mara\core\CadDrawing::metadata(7,$id);
        check($metadata['entity_count']===5 && $metadata['units']==='mm','Metadata');
        $html=\mara\core\CadDrawing::render([['id'=>$id]]);
        check(str_contains($html,'/main/cadfile/'.$id.'/svg') && str_contains($html,'/main/cadfile/'.$id.'/dxf'),'Preview/download routes');
        check(!str_contains($html,'<script>') && str_contains($html,'&lt;script&gt;'),'Title escaping');
        $saved=json_decode(json_encode([['id'=>$id]],JSON_THROW_ON_ERROR),true);
        check(\mara\core\CadDrawing::render($saved)===$html,'Persisted IDs render identically');
        foreach ([[8,$id,'dxf'],[7,'../config','dxf'],[7,$id,'../../config'],[0,$id,'dxf']] as [$user,$identity,$part]) {
            try { \mara\core\CadDrawing::artifact($user,$identity,$part);throw new \LogicException('Invalid access accepted'); }
            catch (\RuntimeException $expected) { if ($expected instanceof \LogicException) throw $expected; }
        }
        \mara\core\User::$user=8;
        check(str_contains(\mara\core\CadDrawing::render([['id'=>$id]]),'Unavailable'),'Cross-user card unavailable');
        \mara\core\User::$user=7;
        unlink($dir.'/drawing.dxf');
        check(str_contains(\mara\core\CadDrawing::render([['id'=>str_repeat('b',32)]]),'Unavailable'),'Deleted drawing unavailable');
        file_put_contents($dir.'/drawing.program.txt',"rect('plate',0,0,120,80)");
        check(\mara\core\CadDrawing::artifact(7,$id,'program')===$dir.'/drawing.program.txt','Program download path');
        check(\mara\core\CadDrawing::metadata(7,$id)['has_program']===true,'Program availability metadata');
        try { \mara\core\CadDrawing::createProgram("dim_width('plate')",str_repeat('b',32));throw new \LogicException('Missing base accepted'); }
        catch (\RuntimeException $expected) {}
        $history=[
            ['role'=>'assistant','metrics'=>json_encode(['cad_drawings'=>[['id'=>$id]]])],
            ['role'=>'assistant','content'=>'All dimensions are now added!','metrics'=>'{}']
        ];
        $prompt=\mara\core\CadDrawing::prompt($history);
        check(str_contains($prompt,$id) && str_contains($prompt,'Plate <script>oops</script>'),'Verified source rehydrated');
        check(!str_contains($prompt,'All dimensions are now added!'),'Unsupported assistant claims excluded from artifact state');
        check(str_contains($prompt,'THIS response') && str_contains($prompt,'NEW complete drawing'),'Action rules present');
        \mara\core\User::$user=8;
        check(!str_contains(\mara\core\CadDrawing::prompt($history),$id),'Other user source never injected');
        \mara\core\User::$user=7;
        $large=['schema_version'=>1,'units'=>'mm','title'=>'Large drawing','entities'=>[]];
        for ($i=0;$i<300;$i++) $large['entities'][]=['id'=>'c'.$i,'type'=>'circle','cx'=>$i,'cy'=>0,'radius'=>3];
        file_put_contents($dir.'/drawing.drawing.json',json_encode($large));
        $bounded=\mara\core\CadDrawing::prompt($history);
        check(str_contains($bounded,'too large for automatic context') && !str_contains($bounded,'"radius":3'),'Large source bounded to metadata');
        $schema=$tool->definition()['function']['parameters'];
        check($schema['required']===['drawing'],'Tool requires drawing');
        check(count($schema['properties']['drawing']['properties']['entities']['items']['properties']['type']['enum'])===6,'All core entity types exposed');
        try { $tool->execute(['drawing'=>[]]);throw new \LogicException('Invalid drawing accepted'); }
        catch (\InvalidArgumentException $expected) {}
        echo "PASS: CAD metadata, artifact routes, persisted cards, escaped titles, user isolation, traversal rejection, missing files, verified CAD follow-up context and tool schema\n";
    } finally {
        if (is_dir($root)) {
            $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $file) { if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());else unlink($file->getPathname()); }
            rmdir($root);
        }
    }
}
