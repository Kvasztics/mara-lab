<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/JsonApiClient.php';require dirname(__DIR__).'/core/TrefleMetadata.php';require dirname(__DIR__).'/core/TrefleApi.php';
require dirname(__DIR__).'/core/tools/ToolInterface.php';require dirname(__DIR__).'/core/tools/TrefleLookup.tool.php';
function check(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
function rejects(callable $fn,string $part): void {try {$fn();}catch (Throwable $e) {check(str_contains($e->getMessage(),$part),'Expected '.$part.', got '.$e->getMessage());return;}throw new RuntimeException('Expected rejection '.$part);}
class StubTrefleClient extends mara\core\JsonApiClient {
    public array $calls=[];public array $response=[];public array $responses=[];public ?Throwable $error=null;public array $headers=[];
    public function rateHeaders(): array {return $this->headers;}
    public function get(string $origin,string $path,array $query=[],array $options=[]): array {
        $this->calls[]=[$origin,$path,$query,$options];if ($this->error) throw $this->error;return $this->responses[$path] ?? $this->response;
    }
}
$secret='PRIVATE-DUMMY-TREFLE-TOKEN-NOT-A-REAL-KEY';$config=['api_token'=>$secret,'limit'=>2];
$stub=new StubTrefleClient();$api=new mara\core\TrefleApi($stub);
rejects(fn()=>$api->run(['query'=>'tomato']),'Set the Trefle access token');check(!$stub->calls,'Missing key never triggers HTTP');
$stub->response=['data'=>[['id'=>999,'slug'=>'solanum-lycopersicum','scientific_name'=>'Solanum lycopersicum','links'=>['self'=>'/api/v1/species/solanum-lycopersicum?token='.$secret,'plant'=>'/api/v1/plants/42'],'secret_echo'=>$secret,'token'=>$secret]],'meta'=>['total'=>3,'page'=>1,'per_page'=>2],'links'=>['next'=>'/api/v1/species/search?token='.$secret.'&q=tomato&page=2']];
$r=$api->run(['query'=>'tomato','kind'=>'plants'],$config);
check($stub->calls[0][0]==='https://trefle.io' && $stub->calls[0][1]==='/api/v1/plants/search','Fixed origin and endpoint');
check($stub->calls[0][2]['token']===$secret && $stub->calls[0][2]['per_page']===2,'Credential stays in internal request; saved limit used');
check(!str_contains(json_encode($r),$secret) && !str_contains($r['source_url'],'token='),'No token in results/citations/links');
check($r['records'][0]['next_request']===['kind'=>'species','slug'=>'solanum-lycopersicum'],'Plant list species IDs not confused with plant IDs');
check($r['records'][0]['plant_request']===['kind'=>'plants','slug'=>'42'],'Plant-only followup uses plant link identity');
check($r['next_request']['page']===2,'API pagination without following a supplied external URL');
$record=['slug'=>'solanum-lycopersicum','edible'=>null,'growth'=>['ph_minimum'=>6.0,'ph_maximum'=>7.0],'sources'=>[['name'=>'Original source','url'=>'https://example.org/ref']],'token'=>$secret,'images'=>['leaf'=>[['url'=>'https://example.org/image?token='.$secret.'&size=small']]]];
$stub->response=['data'=>$record];$detail=$api->run(['slug'=>'solanum-lycopersicum'],$config);
check($detail['complete'] && $detail['data']['edible']===null && $detail['data']['growth']===$record['growth'],'Original values/unknowns preserved');
check(!isset($detail['data']['token']) && !str_contains(json_encode($detail),$secret),'Root/nested credential redaction');
$r=$api->run(['slug'=>'solanum-lycopersicum','field'=>'growth.ph_minimum'],$config);check($r['data']===6.0,'Nested field access');
$stub->response=['data'=>['slug'=>'x','text'=>str_repeat('ő',9000),'parts'=>[1,2,3],'large'=>str_repeat('z',40000)]];
$r=$api->run(['slug'=>'x','field'=>'text'],$config);check(mb_strlen($r['data'])===8000 && $r['next_request']['offset']===8000,'Unicode chunks');
$r=$api->run($r['next_request'],$config);check(mb_strlen($r['data'])===1000 && !$r['truncated'],'Unicode continuation');
$r=$api->run(['slug'=>'x','field'=>'parts','limit'=>2],$config);check($r['data']===[1,2] && $r['next_request']['offset']===2,'Detail list pagination');
$r=$api->run(['slug'=>'x'],$config);check(!$r['complete'] && $r['data']===null && $r['available_fields'],'Large detail explicitly offers field access');
$stub->response=['data'=>[],'links'=>[],'meta'=>['total'=>0]];
$r=$api->run(['filters'=>['edible'=>true]],$config);check($r['empty'] && str_contains($r['source_url'],'filter%5Bedible%5D=true'),'Boolean filters and honest no-match response');
foreach ([401=>'rejected the access token',429=>'rate limit',404=>'record not found',500=>'request failed'] as $code=>$message) {
    $stub->error=new RuntimeException('https://trefle.io/?token='.$secret,$code);$stub->headers=['retry-after'=>'12'];
    try {$api->run(['query'=>'tomato'],$config);throw new LogicException('Expected error');}
    catch (RuntimeException $error) {check(str_contains($error->getMessage(),$message) && !str_contains($error->getMessage(),$secret),'Credential-free actionable HTTP error');check($error->getPrevious()===null,'No private upstream exception retained');}
}
$stub->error=null;
rejects(fn()=>$api->run(['slug'=>'../../private'],$config),'Invalid Trefle identifier');
rejects(fn()=>$api->run(['query'=>'x','slug'=>'x'],$config),'not both');
rejects(fn()=>$api->run(['query'=>'x','filters'=>['token'=>'malicious']],$config),'Supported Trefle filters');
rejects(fn()=>$api->run(['query'=>'x','offset'=>1],$config),'only to slug');
rejects(fn()=>$api->run(['query'=>'x','kind'=>'evil'],$config),'kind must');
rejects(fn()=>$api->run(['query'=>'x','limit'=>21],$config),'limit must');
$definition=(new mara\core\tools\TrefleLookup())->definition();check(!str_contains(json_encode($definition),$secret) && !isset($definition['function']['parameters']['properties']['token']),'Model schema never requests credentials');
// Reproduce the user's real field calls and the actual plants/main_species nesting.
$growth=['ph_minimum'=>6.0,'ph_maximum'=>7.0];$distribution=['native'=>['Peru'],'introduced'=>['Hungary']];
$stub->response=['data'=>['slug'=>'solanum-lycopersicum','scientific_name'=>'Solanum lycopersicum',
    'family'=>['name'=>'Solanaceae'],'genus'=>['name'=>'Solanum'],
    'main_species'=>['growth'=>$growth,'distribution'=>$distribution,'images'=>['leaf'=>str_repeat('x',87500)]]]];
$bulk=$api->run(['slug'=>'solanum-lycopersicum','kind'=>'plants','field'=>'growth,distribution'],$config);
check($bulk['complete'] && $bulk['data']['growth']===$growth && $bulk['data']['distribution']===$distribution,'Legacy comma syntax reads both requested fields');
check($bulk['field_status']['growth']['source_path']==='main_species.growth','Plants fallback exposes exact source path');
$one=$api->run(['slug'=>'solanum-lycopersicum','kind'=>'plants','field'=>'growth'],$config);
check($one['data']===$growth && $one['source_path']==='main_species.growth','Original single growth call now resolves nested species data');
$typed=$api->run(['slug'=>'solanum-lycopersicum','kind'=>'plants','fields'=>['family','genus','growth','distribution']],$config);
check($typed['complete'] && $typed['data']['family']===['name'=>'Solanaceae'],'Typed multi-field selection keeps root taxonomy and nested attributes');
$singleBatch=$api->run(['slug'=>'solanum-lycopersicum','kind'=>'plants','fields'=>['growth']],$config);
check($singleBatch['data']['growth']===$growth,'One-item fields array still returns a field map');
$missing=$api->run(['slug'=>'solanum-lycopersicum','kind'=>'plants','fields'=>['growth','not_a_field']],$config);
check(!$missing['complete'] && $missing['missing_fields']===['not_a_field'] && !$missing['field_status']['not_a_field']['found'],'Missing field is explicit, never successful access');
$overview=$api->run(['slug'=>'solanum-lycopersicum','kind'=>'plants'],$config);
check(!$overview['complete'] && $overview['data']===null && $overview['overview']['growth']===$growth && $overview['overview']['distribution']===$distribution,'Large root includes actual requested overview values, not just metadata');
check($overview['overview_source_paths']['growth']==='main_species.growth' && isset($overview['suggested_request']['fields']),'Overview provenance and ready follow-up');
$stub->response['data']['growth']=null;
$null=$api->run(['slug'=>'solanum-lycopersicum','kind'=>'plants','fields'=>['growth','distribution']],$config);
check($null['data']['growth']===null && $null['field_status']['growth']['found'] && $null['field_status']['growth']['source_path']==='growth','Explicit root null wins over nested non-null value');
$stub->response['data']['growth']=str_repeat('z',40000);
$large=$api->run(['slug'=>'solanum-lycopersicum','kind'=>'plants','fields'=>['growth','distribution']],$config);
check(!$large['complete'] && !$large['field_status']['growth']['complete'] && isset($large['field_status']['growth']['next_request']) && $large['field_status']['distribution']['complete'],'Large multi-field value supplies continuation without dropping other fields');
rejects(fn()=>$api->run(['slug'=>'x','field'=>'growth','fields'=>['growth']],$config),'not both');
rejects(fn()=>$api->run(['slug'=>'x','fields'=>[]],$config),'1..10');
rejects(fn()=>$api->run(['slug'=>'x','field'=>'growth,,distribution'],$config),'dot-separated');
rejects(fn()=>$api->run(['slug'=>'x','fields'=>['growth','distribution'],'offset'=>1],$config),'offset=0');
check(!str_contains(json_encode($bulk),$secret),'Multi-field selection preserves credential privacy');

// Local models may encode fields as a JSON string and attach them to a search.
$wanted=['scientific_name','family','genus','growth','distribution'];$encoded=json_encode($wanted);
$searchRows=[['slug'=>'solanum-lycopersicum','scientific_name'=>'Solanum lycopersicum','common_name'=>'Tomato'],
    ['slug'=>'solanum-lycopersicum-var-lycopersicum','scientific_name'=>'Solanum lycopersicum var. lycopersicum','common_name'=>null]];
$stub->responses=['/api/v1/species/search'=>['data'=>$searchRows,'meta'=>['total'=>2],'links'=>[]],
    '/api/v1/species/solanum-lycopersicum'=>['data'=>['scientific_name'=>'Solanum lycopersicum','family'=>'Solanaceae','genus'=>'Solanum','growth'=>$growth,'distribution'=>$distribution]]];
$before=count($stub->calls);
$combined=$api->run(['kind'=>'species','query'=>'Solanum lycopersicum','fields'=>$encoded],$config);
check($combined['mode']==='detail' && $combined['complete'] && $combined['data']['growth']===$growth,'Exact logged query plus JSON-string fields resolves to actual detail values');
check(count($stub->calls)===$before+2 && $combined['search_resolution']['selected_slug']==='solanum-lycopersicum','Combined lookup uses exactly one search and one deterministic detail call');
check(!isset($stub->calls[$before][2]['fields']) && !isset($stub->calls[$before][2]['field']),'Local field selections are not sent as upstream filters');
check(!str_contains(json_encode($combined),$secret),'Combined lookup still protects credentials');
$bySlug=$api->run(['slug'=>'solanum-lycopersicum','fields'=>$encoded],$config);check($bySlug['data']['family']==='Solanaceae','JSON-string fields also work with direct slug');
$stub->responses['/api/v1/species/search']['data'][1]['common_name']='Tomato';
$ambiguous=$api->run(['query'=>'tomato','fields'=>$encoded],$config);
check($ambiguous['mode']==='search' && $ambiguous['records'][0]['next_request']['fields']===$wanted,'Ambiguous exact common names remain candidates with field-preserving followups');
$stub->responses['/api/v1/species/search']['links']['next']='/api/v1/species/search?page=2';
$partial=$api->run(['query'=>'Solanum lycopersicum','fields'=>$encoded],$config);
check($partial['mode']==='search' && $partial['next_request']['fields']===$wanted,'Incomplete API search pages never auto-select; next search page retains fields');
$stub->responses['/api/v1/species/search']=['data'=>[],'meta'=>['total'=>0],'links'=>[]];
$emptyCombined=$api->run(['query'=>'absent','fields'=>$encoded],$config);check($emptyCombined['empty'] && $emptyCombined['requested_fields']===$wanted,'No-match combined query never invents detail values');
rejects(fn()=>$api->run(['slug'=>'x','fields'=>'["growth",]'],$config),'malformed JSON');
rejects(fn()=>$api->run(['slug'=>'x','fields'=>'{"growth":true}'],$config),'not an object');
rejects(fn()=>$api->run(['slug'=>'x','fields'=>'"growth"'],$config),'not an object');
rejects(fn()=>$api->run(['slug'=>'x','fields'=>'[1]'],$config),'Invalid Trefle field path');
$stub->responses=[];

if (in_array('--live',$argv,true)) {
    $liveToken=getenv('TREFLE_TOKEN');if (!is_string($liveToken) || $liveToken==='') throw new RuntimeException('Set TREFLE_TOKEN locally; never paste it into chat or logs.');
    $live=new mara\core\TrefleApi();$search=$live->run(['query'=>'Solanum lycopersicum','limit'=>1],['api_token'=>$liveToken]);
    check($search['returned']>0 && $search['records'][0]['next_request'],'Live search');
    $detail=$live->run($search['records'][0]['next_request'],['api_token'=>$liveToken]);
    check($detail['mode']==='detail' && !str_contains(json_encode($detail),$liveToken),'Live authenticated detail without secret echo');
    echo "LIVE PASS: authenticated Trefle search/detail and credential-free results\n";
}
echo "PASS: Trefle validation, auth privacy, page limits, species/plant identity, full records, fields, paging, rate/error handling and token redaction\n";
