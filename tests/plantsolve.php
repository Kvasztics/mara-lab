<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/JsonApiClient.php';
require dirname(__DIR__).'/core/PlantSolveApi.php';
require dirname(__DIR__).'/core/tools/ToolInterface.php';
require dirname(__DIR__).'/core/tools/PlantSolveLookup.tool.php';
function check(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
function rejects(callable $fn,string $part): void {try {$fn();}catch (Throwable $e) {check(str_contains($e->getMessage(),$part),'Expected '.$part.', got '.$e->getMessage());return;}throw new RuntimeException('Expected rejection '.$part);}
class StubPlantSolveClient extends mara\core\JsonApiClient {
    public array $responses=[];public array $calls=[];
    public function get(string $origin,string $path,array $query=[],array $options=[]): array {
        $this->calls[]=[$origin,$path,$query,$options];
        $result=$this->responses[$path] ?? new RuntimeException('Missing test fixture: '.$path);
        if ($result instanceof Throwable) throw $result;
        return $result;
    }
}
$stub=new StubPlantSolveClient();$api=new mara\core\PlantSolveApi($stub);
$stub->responses['/api/v1/plants/index.json']=[['slug'=>'monstera-albo','scientificName'=>'Monstera deliciosa albo'],['slug'=>'monstera-deliciosa','scientificName'=>'Monstera deliciosa'],['slug'=>'monstera-deliciosa','scientificName'=>'duplicate'],['slug'=>'aloe-vera','scientificName'=>'Aloe vera'],['slug'=>'monstera','scientificName'=>'Monstera deliciosa']];
$r=$api->run(['query'=>'Monstera deliciosa','limit'=>1]);
check($r['records'][0]['slug']==='monstera-deliciosa','Exact scientific name ranks first');
check($r['matched_records']===3 && $r['index_records']===4 && $r['next_offset']===1,'Duplicates removed, explicit counts and paging');
check(!isset($r['records'][0]['data']) && str_contains($r['note'],'METADATA ONLY'),'Search never pretends to be a full care record');
$stub->responses['/api/v1/plants/monstera-deliciosa.json']=['slug'=>'monstera-deliciosa','summary'=>'Fixture care data','unknown'=>null,'citation'=>['source'=>'PlantSolve','canonicalUrl'=>'https://www.plantsolve.com/plants/monstera-deliciosa/','license'=>'CC BY 4.0','lastReviewed'=>'2026-10-30'],'sections'=>[['content'=>'A'],['content'=>'B'],['content'=>'C']]];
$detail=$api->run($r['records'][0]['next_request']);
check($detail['complete'] && $detail['data']===$stub->responses['/api/v1/plants/monstera-deliciosa.json'],'Exact source JSON and nulls preserved');
check($detail['source_url']===$detail['citation']['canonicalUrl'] && str_contains($detail['source_citation'],'CC BY 4.0'),'Canonical source and license retained');
$r=$api->run(['slug'=>'monstera-deliciosa','field'=>'sections','limit'=>2]);
check(!$r['complete'] && $r['data']===[['content'=>'A'],['content'=>'B']] && $r['next_request']['offset']===2,'List fields paginate without splitting entries');
$r=$api->run($r['next_request']);check($r['data']===[['content'=>'C']] && !$r['truncated'],'Second list page');
$r=$api->run(['slug'=>'monstera-deliciosa','field'=>'sections.0.content']);check($r['data']==='A' && $r['complete'],'Nested field paths');
$r=$api->run(['slug'=>'monstera-deliciosa','field'=>'unknown']);check($r['data']===null && $r['complete'],'Null fields are not invented');
$stub->responses['/api/v1/plants/monstera-deliciosa.json']['long']=str_repeat('á',9000);
$r=$api->run(['slug'=>'monstera-deliciosa','field'=>'long']);check(mb_strlen($r['data'])===8000 && $r['next_request']['offset']===8000,'UTF-8 character paging');
$r=$api->run($r['next_request']);check(mb_strlen($r['data'])===1000 && !$r['truncated'],'UTF-8 continuation');
$stub->responses['/api/v1/plants/monstera-deliciosa.json']['long']=str_repeat('x',40000);
$r=$api->run(['slug'=>'monstera-deliciosa']);check(!$r['complete'] && $r['data']===null && in_array('long',array_column($r['available_fields'],'field'),true),'Large root reports field index instead of silent truncation');
$stub->responses['/api/v1/problems/root-rot.json']=['name'=>'Root rot','symptom'=>'Fixture symptom','fix'=>'Fixture fix'];
$r=$api->run(['kind'=>'problems','slug'=>'root-rot']);check($r['source_url']==='https://www.plantsolve.com/api/v1/problems/root-rot.json','No invented canonical page when citation is absent');
$stub->responses['/api/v1/problems/root-rot.json']['citation']=['canonicalUrl'=>'javascript:alert(1)'];
$r=$api->run(['kind'=>'problems','slug'=>'root-rot']);check(str_starts_with($r['source_url'],'https://www.plantsolve.com/'),'Unsafe canonical URLs never become citation targets');
$stub->responses['/api/v1/plants/missing.json']=new RuntimeException('HTTP 404',404);
rejects(fn()=>$api->run(['slug'=>'missing']),'Check kind and slug');
$empty=$api->run(['query'=>'not-a-real-plant']);check($empty['empty'] && $empty['records']===[],'No fabricated matches');
rejects(fn()=>$api->run(['query'=>'x','slug'=>'x']),'query to search OR slug');
rejects(fn()=>$api->run(['slug'=>'../../private']),'Invalid PlantSolve slug');
rejects(fn()=>$api->run(['kind'=>'https://evil.invalid','query'=>'x']),'Unknown PlantSolve kind');
rejects(fn()=>$api->run(['query'=>'x','field'=>'summary']),'only used with a slug');
rejects(fn()=>$api->run(['slug'=>'monstera-deliciosa','field'=>'missing']),'Unknown field');
rejects(fn()=>$api->run(['query'=>'x','limit'=>21]),'limit must');
check((new mara\core\tools\PlantSolveLookup())->definition()['function']['name']==='plantsolve_lookup','Provider definition');
if (in_array('--live',$argv,true)) {
    $live=new mara\core\PlantSolveApi();
    $search=$live->run(['kind'=>'plants','query'=>'Monstera deliciosa','limit'=>1]);check($search['returned']===1,'Live name search');
    $record=$live->run($search['records'][0]['next_request']);
    check($record['complete'] && ($record['data']['slug'] ?? '')==='monstera-deliciosa','Live full plant profile');
    check(isset($record['citation']['canonicalUrl']) && str_contains($record['source_citation'],'PlantSolve'),'Live license attribution');
    $problem=$live->run(['kind'=>'problems','query'=>'root rot','limit'=>1]);check($problem['returned']===1,'Live problem discovery');
    $fix=$live->run($problem['records'][0]['next_request']);check(!empty($fix['data']['fix']),'Live source-provided problem guidance');
    $calculator=$live->run(['kind'=>'calculators','slug'=>'compost-calculator']);check($calculator['mode']==='detail' && isset($calculator['citation']['canonicalUrl']),'Live calculator documentation');
    echo "LIVE PASS: scientific-name search, full Monstera record, root-rot lookup, calculator documentation and canonical citations\n";
}
echo "PASS: PlantSolve search/dedup/ranking, full records, citations, Unicode/list paging, large fields, empty/error handling and fixed-origin paths\n";
