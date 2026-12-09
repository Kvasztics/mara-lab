<?php
declare(strict_types=1);
// Standalone: php tests/search_results.php (no database or model needed).
namespace mara\core {
    final class User { public static function id(): int { return 7; } }
    final class Memgine {
        public static int $calls=0;
        public static function library(string $action,int $user): array {
            if ($action!=='list' || $user!==7) throw new \RuntimeException('Invalid scope');
            self::$calls++;
            return ['files'=>[['id'=>str_repeat('a',32),'name'=>'test.pdf','extension'=>'pdf','preview'=>'pdf','description'=>['text'=>'Stored description']]]];
        }
    }
}
namespace {
    define('DIR_TPL',dirname(__DIR__).'/tpl'); define('DIR_HOST','https://mara.test');
    define('LANG',['STATUS_SHOWRESULTS'=>'Show results','SEARCH_RESULT_SOURCE'=>'Source','LIB_RESULT_UNAVAILABLE'=>'Unavailable',
        'LIB_RESULT_MISSING'=>'Missing','LIB_RESULT_OPEN'=>'Open','LIB_RESULT_DOWNLOAD'=>'Download']);
    require dirname(__DIR__).'/core/SearchResults.php';
    require dirname(__DIR__).'/core/Template.php';
    require dirname(__DIR__).'/core/tools/ToolInterface.php';
    $tool=require dirname(__DIR__).'/core/tools/ShowResults.tool.php';
    function check(bool $ok,string $message): void { if (!$ok) throw new \RuntimeException($message); }
    $pool=[];
    $files=\mara\core\SearchResults::register('search_file',['files'=>[
        ['id'=>str_repeat('a',32),'name'=>'test.pdf','description'=>'Metadata','preview'=>'pdf'],
        ['id'=>str_repeat('b',32),'name'=>'deleted.pdf','description'=>'Old','preview'=>'pdf']
    ],'playback'=>['autoplay'=>false,'loop'=>true]],$pool);
    check(count($pool)===2,'File candidates registered');
    $web=\mara\core\SearchResults::register('search_web',[
        ['url'=>'https://example.org/a','title'=>'<script>alert(1)</script>','content'=>'<b>snippet</b>'],
        ['url'=>'javascript:alert(1)','title'=>'Unsafe'],
        ['url'=>'https://user:secret@example.org','title'=>'Credentials']
    ],$pool);
    check(count($web['results'])===1,'Unsafe URLs rejected');
    $images=\mara\core\SearchResults::register('search_images',[
        ['image_url'=>'https://example.org/image.jpg','page_url'=>'https://example.org/source','title'=>'Image','source'=>'Caption']
    ],$pool);
    $again=\mara\core\SearchResults::register('search_images',[
        ['image_url'=>'https://example.org/image.jpg','page_url'=>'https://example.org/source','title'=>'Image','source'=>'Caption']
    ],$pool);
    check($again['results'][0]['result_id']===$images['results'][0]['result_id'],'Repeated results retain IDs');
    $id=$files['results'][0]['result_id'];
    $selected=$tool->execute(['result_ids'=>[$id]],['search_results'=>$pool]);
    check(count($selected['selected'])===1 && $selected['selected'][0]['file_id']===str_repeat('a',32),'Exactly one file selected');
    $ids=array_keys($pool);
    $all=$tool->execute(['result_ids'=>$ids],['search_results'=>$pool]);
    check(count($all['selected'])===4,'Mixed result selection');
    check(count($tool->execute(['result_ids'=>[$id,$id]],['search_results'=>$pool])['selected'])===1,'Duplicate selection removed');
    foreach ([[],['invented'],[$id,'invented'],array_fill(0,21,$id),['key'=>$id]] as $bad) {
        try { $tool->execute(['result_ids'=>$bad],['search_results'=>$pool]); throw new \RuntimeException('Invalid IDs accepted'); }
        catch (\InvalidArgumentException $expected) {}
    }
    try { $tool->execute(['result_ids'=>[$id]],['search_results'=>[]]); throw new \RuntimeException('Cross-response ID accepted'); }
    catch (\InvalidArgumentException $expected) {}
    $saved=json_decode(json_encode($all['selected'],JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR);
    $html=\mara\core\SearchResults::render($saved);
    check(str_contains($html,'test.pdf') && str_contains($html,'Missing'),'Existing/deleted file handling');
    check(str_contains($html,'image.jpg') && str_contains($html,'Source'),'Image/source rendered');
    check(!str_contains($html,'<script>') && str_contains($html,'&lt;script&gt;'),'Result text escaped');
    check(\mara\core\Memgine::$calls===1,'One scoped listing for all selected files');
    check(\mara\core\SearchResults::render([])==='','No selection displays nothing');
    echo "PASS: candidate registry, exact selection, deduplication, unknown IDs, response isolation, persistence, escaping, scoped files, deleted files and batched listing\n";
}
