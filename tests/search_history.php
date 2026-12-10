<?php
declare(strict_types=1);
// php tests/search_history.php; no model, database or network required.
require dirname(__DIR__).'/core/SearchResults.php';
require dirname(__DIR__).'/core/SearchHistory.php';
require dirname(__DIR__).'/core/tools/ToolInterface.php';
use mara\core\{SearchResults, SearchHistory};
$show=require dirname(__DIR__).'/core/tools/ShowResults.tool.php';
function check(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
function reject(callable $fn,string $why): void {
    try {$fn();} catch (InvalidArgumentException $expected) {return;}
    throw new RuntimeException('Expected rejection: '.$why);
}
function saved(array $state): array {
    return ['role'=>'assistant','metrics'=>json_encode(['search_state'=>$state],JSON_THROW_ON_ERROR)];
}
$allowed=['search_file','search_images','search_web'];
$state=SearchHistory::emptyState(42,7);
$files=[];
for ($i=1;$i<=5;$i++) $files[]=['id'=>str_pad(dechex($i),32,'0',STR_PAD_LEFT),'name'=>'Water '.$i.'.pdf','description'=>'Treatment document '.$i,'preview'=>'pdf'];
$first=SearchHistory::register('search_file',['files'=>$files,'playback'=>['autoplay'=>false,'loop'=>true]],['query'=>'water'],$state);
check(count($first['results'])===5 && $first['results'][1]['index']===2,'Ordered original ranks');
$search=$first['search_id'];$ids=array_column($first['results'],'result_id');
$one=$show->execute(['search_id'=>$search,'index'=>1],['search_state'=>$state,'allowed_search_tools'=>$allowed]);
check(array_column($one['selected'],'result_id')===[$ids[0]],'First display');
SearchHistory::markShown($state,$one['selected']);
$history=[saved($state),['role'=>'assistant','metrics'=>'{}'],['role'=>'user','content'=>'second one please']];
$state=SearchHistory::restore($history,42,7);
$second=SearchHistory::select(['search_id'=>$search,'index'=>2],$state,$allowed);
check(array_column($second['selected'],'result_id')===[$ids[1]],'Second result after save/reload without search');
SearchHistory::markShown($state,$second['selected']);
$state=SearchHistory::restore([saved($state)],42,7);
$next=SearchHistory::select(['next_unshown'=>true,'count'=>2],$state,$allowed);
check(array_column($next['selected'],'result_id')===[$ids[2],$ids[3]],'Next unseen skips previously shown');
SearchHistory::markShown($state,$next['selected']);
$last=SearchHistory::select(['next_unshown'=>true],$state,$allowed);
check(array_column($last['selected'],'result_id')===[$ids[4]],'Default count 1');
SearchHistory::markShown($state,$last['selected']);
$none=SearchHistory::select(['next_unshown'=>true],$state,$allowed);
check($none['selected']===[] && $none['exhausted']===true,'Exhaustion never wraps');
check(SearchHistory::select(['index'=>2],$state,$allowed)['selected'][0]['result_id']===$ids[1],'Explicit rank may redisplay');
$again=SearchHistory::register('search_file',['files'=>array_reverse($files)],['query'=>'water again'],$state);
check($again['results'][0]['shown']===true && $again['results'][0]['result_id']===$ids[4],'Repeated search preserves displayed identities even if order changes');
check(SearchHistory::select(['search_id'=>$search,'index'=>2],$state,$allowed)['selected'][0]['result_id']===$ids[1],'Original search order remains immutable');
$web=SearchHistory::register('search_web',[
    ['url'=>'https://example.org/a','title'=>'Web A','content'=>'snippet'],
    ['url'=>'https://example.org/b','title'=>'Web B','content'=>'snippet'],
],['query'=>'web query'],$state);
$images=SearchHistory::register('search_images',[
    ['image_url'=>'https://example.org/a.png','page_url'=>'https://example.org/source','title'=>'Image A','source'=>'credit']
],['query'=>'image query'],$state);
$state=SearchHistory::restore([saved($state)],42,7);
check(SearchHistory::select(['search_id'=>$web['search_id'],'index'=>2],$state,$allowed)['selected'][0]['type']==='web','Web uses same retained selection');
check(SearchHistory::select(['next_unshown'=>true],$state,$allowed)['selected'][0]['type']==='image','Latest enabled list selected');
check(SearchHistory::select(['index'=>1],$state,['search_web'])['selected'][0]['type']==='web','Disabled tool lists skipped');
reject(fn()=>SearchHistory::select(['search_id'=>$search,'index'=>1],$state,['search_web']),'Disabled file search cannot be selected');
reject(fn()=>SearchHistory::select(['result_ids'=>[$ids[0]]],$state,['search_web']),'Disabled type cannot bypass through IDs');
reject(fn()=>SearchHistory::select(['search_id'=>$web['search_id'],'result_ids'=>[$ids[0]]],$state,$allowed),'IDs must belong to requested list');
$before=$state;
foreach ([[],['index'=>0],['index'=>99],['index'=>'2'],['result_ids'=>[]],['index'=>1,'next_unshown'=>true],
    ['next_unshown'=>false],['next_unshown'=>true,'count'=>21],['index'=>1,'count'=>2],['search_id'=>'invented','index'=>1],
    ['result_ids'=>['result_invented']],['index'=>1,'extra'=>1]] as $bad) {
    reject(fn()=>SearchHistory::select($bad,$state,$allowed),'Invalid selection');
}
check($state===$before,'Failed selections do not mutate seen state');
check(SearchHistory::restore([saved($state)],43,7)['results']===[],'Conversation isolation');
check(SearchHistory::restore([saved($state)],42,8)['results']===[],'User isolation');
check(SearchHistory::restore([['role'=>'user','metrics'=>saved($state)['metrics']]],42,7)['results']===[],'User content cannot become registry state');
$corrupt=$state;$corrupt['results'][$ids[0]]['file_id']='../../private';
check(!isset(SearchHistory::restore([saved($corrupt)],42,7)['results'][$ids[0]]),'Corrupt file ID discarded');
$corrupt=$state;$webid=$web['results'][0]['result_id'];$corrupt['results'][$webid]['url']='javascript:alert(1)';
check(!isset(SearchHistory::restore([saved($corrupt)],42,7)['results'][$webid]),'Unsafe restored URLs discarded');
$prompt=SearchHistory::prompt($state,$allowed);
check(str_contains($prompt,$images['search_id']) && str_contains($prompt,'next_unshown') && str_contains($prompt,'untrusted'),'Compact prompt gives reference and selection rules');
check(!str_contains(SearchHistory::prompt($state,['search_web']),'Water 1.pdf'),'Disabled search metadata absent from prompt');
check(SearchHistory::prompt($state,[])==='','No search context for disabled tools');
// Regeneration reads history only up to the preceding user message: excluded later snapshot cannot leak.
$older=SearchHistory::emptyState(42,7);SearchHistory::register('search_web',[['url'=>'https://older.example/a','title'=>'Older']],['query'=>'older'],$older);
check(SearchHistory::restore([saved($older)],42,7)['searches'][0]['query']==='older','Restore uses supplied branch history');
// Retention and pool are bounded, empty searches are retained and never fall back to an old nonempty list.
for ($i=0;$i<8;$i++) SearchHistory::register('search_web',[['url'=>'https://new.example/'.$i,'title'=>str_repeat('x',1000),'content'=>str_repeat('é',1000)]],['query'=>'query '.$i],$state);
check(count($state['searches'])===6 && count($state['results'])<=120,'Bounded list and candidate retention');
reject(fn()=>SearchHistory::select(['search_id'=>$search,'index'=>1],$state,$allowed),'Expired list explicit error');
$empty=SearchHistory::register('search_web',[],['query'=>'no hits'],$state);
check(SearchHistory::select(['next_unshown'=>true],$state,$allowed)['exhausted']===true,'Empty latest search does not fall back');
check(SearchHistory::restore([saved($state)],42,7)==$state,'State JSON roundtrip stable and bounded');
echo "PASS: cross-turn file/image/web lists, original rank, unseen cursor, exhaustion, repeated-search deduplication, scopes, permissions, malformed snapshots, retention and regeneration history\n";
