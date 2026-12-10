<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/JsonApiClient.php';
require dirname(__DIR__).'/core/AgrifoodApi.php';
require dirname(__DIR__).'/core/tools/ToolInterface.php';
require dirname(__DIR__).'/core/tools/AgrifoodQuery.tool.php';
use mara\core\JsonApiClient;
use mara\core\AgrifoodApi;
function check(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
function rejects(callable $fn,string $part): void {try {$fn();}catch (Throwable $e) {check(str_contains($e->getMessage(),$part),'Expected '.$part.', got '.$e->getMessage());return;}throw new RuntimeException('Expected rejection '.$part);}
class StubApi extends JsonApiClient {
    public array $calls=[];
    public array $rows=[];
    public ?RuntimeException $error=null;
    public function get(string $origin,string $path,array $query=[],array $options=[]): array {
        $this->calls[]=[$origin,$path,$query,$options];if ($this->error) throw $this->error;return $this->rows;
    }
}
$stub=new StubApi();$api=new AgrifoodApi($stub);
$catalog=$api->run(['action'=>'catalog','search'=>'cereal']);
check($catalog['matched_records']>=4,'Cereal endpoint discovery');
check(count($stub->calls)===0,'Discovery works without network');
$d=$api->run(['action'=>'describe','endpoint'=>'/api/cereal/prices']);
check(isset($d['definition']['parameters']['productCodes']),'Documented product filters');
check(str_contains($d['definition']['parameters']['productCodes']['description'],'/api/cereal/products'),'Code list discovery');
$stub->rows=[['productName'=>'Milling wheat','price'=>'€198.20'],['productName'=>'Feed maize','price'=>'€201.30','unit'=>'TONNES','beginDate'=>'05/10/2026'],['productName'=>'Feed maize','price'=>'€202.40']];
$args=['action'=>'query','endpoint'=>'/api/cereal/prices','filters'=>['memberStateCodes'=>['hu'],'beginDate'=>'2026-10-01','endDate'=>'31/10/2026'],'search'=>'maize','limit'=>1];
$r=$api->run($args);
check($r['total_records']===3 && $r['matched_records']===2 && $r['returned']===1 && $r['next_offset']===1,'Filtering, totals and pagination');
check($r['records'][0]['price']==='€201.30' && $r['records'][0]['unit']==='TONNES','Exact official price and units preserved');
check($stub->calls[0][2]['memberStateCodes']==='HU' && $stub->calls[0][2]['beginDate']==='01/10/2026','ISO dates and countries normalized');
check(str_contains($r['source_url'],'memberStateCodes=HU') && str_contains($r['source_url'],'beginDate=01%2F10%2F2026'),'Exact reproducible URL');
$r=$api->run($args+['offset'=>1]);check($r['records'][0]['price']==='€202.40' && !$r['truncated'],'Second page');
$args['limit']=2;$r=$api->run($args,['limit'=>1]);check($r['returned']===2,'Call limit overrides default');
unset($args['limit']);$r=$api->run($args,['limit'=>1]);check($r['returned']===1,'Configured default limit');
rejects(fn()=>$api->run(['action'=>'query','endpoint'=>'https://evil.invalid/api/cereal/prices']),'Unknown Agrifood');
rejects(fn()=>$api->run(['action'=>'query','endpoint'=>'/api/cereal/prices','filters'=>['token'=>'secret']]),'Unknown filter');
rejects(fn()=>$api->run(['action'=>'query','endpoint'=>'/api/cereal/prices']),'date or year');
foreach (['31/02/2026','01/10/2026'] as $date) {
 $bad=$args;$bad['filters']['beginDate']=$date;$bad['filters']['endDate']='01/09/2026';
 rejects(fn()=>$api->run($bad),$date==='31/02/2026'?'Invalid date':'must not be after');
}
rejects(fn()=>$api->run(['action'=>'query','endpoint'=>'/api/cereal/production','filters'=>['years'=>'not-a-year']]),'integers');
rejects(fn()=>$api->run(['action'=>'query','endpoint'=>'/api/cereal/prices','filters'=>['beginDate'=>'01/10/2026']]),'both beginDate');
rejects(fn()=>$api->run(['action'=>'query','endpoint'=>'/api/cereal/production','filters'=>['years'=>2026,'months'=>13]]),'Unknown filter');
$stub->rows=[];$r=$api->run($args);check($r['empty'] && $r['records']===[],'Empty response stays empty');
$stub->rows=[['value'=>str_repeat('x',30000)],['value'=>str_repeat('y',30000)]];
$budgetArgs=$args;unset($budgetArgs['search']);$budgetArgs['limit']=200;
$r=$api->run($budgetArgs);check($r['returned']===1 && $r['next_offset']===1,'Output budget preserves whole records and reports continuation');
rejects(fn()=>JsonApiClient::url('https://api.example','//evil.invalid/x'),'endpoint path');
rejects(fn()=>JsonApiClient::url('https://api.example','/api/../secret'),'endpoint path');
rejects(fn()=>JsonApiClient::url('http://127.0.0.1','/api/x'),'HTTPS');
rejects(fn()=>JsonApiClient::decode('[]',429,'application/json'),'Rate limit');
rejects(fn()=>JsonApiClient::decode('[]',404,'application/json'),'No data');
rejects(fn()=>JsonApiClient::decode('<html/>',200,'text/html'),'not JSON');
rejects(fn()=>JsonApiClient::decode('{',200,'application/json'),'invalid JSON');
check(JsonApiClient::decode('[{"id":9223372036854775808123,"price":"1.2300"}]',200,'application/json; charset=utf-8')[0]['price']==='1.2300','JSON price string preserved');
$tool=new mara\core\tools\AgrifoodQuery();check($tool->definition()['function']['name']==='agrifood_query','Provider tool definition');
class FixtureSettings {
    public static array $requested=[];
    public static function config(string $name,array $context): array {self::$requested=[$name,$context];return ['limit'=>2];}
}
class_alias(FixtureSettings::class,'mara\\core\\ToolSettings');
$executed=$tool->execute(['action'=>'catalog'],['model_id'=>7]);
check($executed['returned']===2 && FixtureSettings::$requested[0]==='agrifood_query' && FixtureSettings::$requested[1]['model_id']===7,'Actual tool execute uses selected model settings');

// Reproduce Lara's failed calls and verify explicit recovery guidance.
rejects(fn()=>$api->run(['action'=>'query','endpoint'=>'/api/cereal/products','filters'=>['search'=>'maize']]),'TOP LEVEL');
rejects(fn()=>$api->run(['action'=>'query','endpoint'=>'/api/cereal/products','filters'=>['limit'=>5]]),'Move limit out of filters');
check(!isset($catalog['source_url']) && isset($catalog['documentation_url']),'Catalogue has documentation, not a misleading data citation');
$lookupDoc=$api->run(['action'=>'describe','endpoint'=>'/api/cereal/products']);
check(!isset($lookupDoc['source_url']) && $lookupDoc['examples'][0]['arguments']['search']==='maize','Code-list describe includes the real fetch example');
check(!in_array('search',$lookupDoc['argument_layout']['filters'],true),'Local search is never an upstream filter');
$priceDoc=$api->run(['action'=>'describe','endpoint'=>'/api/cereal/prices']);
check($priceDoc['examples'][0]['arguments']['endpoint']==='/api/cereal/products','Describe prices explicitly starts with product code lookup');
$stub->rows=[['productName'=>'Feed maize','productCode'=>'MAI']];
$codes=$api->run($lookupDoc['examples'][0]['arguments']);
check($codes['returned']===1 && $codes['records'][0]['productCode']==='MAI','Suggested code-list call executes successfully');
$wrong=['action'=>'query','endpoint'=>'/api/cereal/prices','filters'=>['productCodes'=>'Feed maize','memberStateCodes'=>'HU','beginDate'=>'01/10/2026','endDate'=>'31/10/2026']];
$stub->error=new RuntimeException('API HTTP 404: No data found.',404);
$count=count($stub->calls);
rejects(fn()=>$api->run($wrong),'"endpoint":"/api/cereal/products","search":"Feed maize"');
check(count($stub->calls)===$count+1,'404 does not automatically retry with a broader query');
rejects(fn()=>$api->run($wrong),'Do not remove the requested country, dates or product restriction');
$stub->error=new RuntimeException('API HTTP 429: Rate limit reached.',429);
rejects(fn()=>$api->run($wrong),'429: Rate limit reached');
$stub->error=null;
$stub->rows=[['productName'=>'Feed maize','price'=>'€235,86','weekNumber'=>17,'beginDate'=>'19/10/2026','endDate'=>'25/10/2026']];
$correct=$wrong;$correct['filters']['productCodes']=$codes['records'][0]['productCode'];
$recovered=$api->run($correct);
check($recovered['records']===$stub->rows,'Recovery preserves official prices, dates and marketing week');
check(str_contains($recovered['field_notes']['weekNumber'],'NOT an ISO/calendar week'),'Price result explains marketing-year weeks');
check($recovered['source_citation']==='[European Commission Agrifood]('.$recovered['source_url'].')','Ready-to-copy citation is the exact data URL');
check(!str_contains($recovered['source_citation'],'api-docs'),'Data citation does not refer to documentation');
check($recovered['applied_filters']['productCodes']==='MAI','Applied filters remain arrays for useful tool logs');
try {JsonApiClient::decode('[]',404,'application/json');}catch (RuntimeException $e) {check($e->getCode()===404,'Transport preserves HTTP status for specific recovery hints');}

if (in_array('--live',$argv,true)) {
 $live=new AgrifoodApi();$codes=$live->run(['action'=>'query','endpoint'=>'/api/cereal/products','search'=>'maize','limit'=>20]);
 check($codes['returned']>0,'Live maize code list');
 $october=$live->run(['action'=>'query','endpoint'=>'/api/cereal/prices','filters'=>['memberStateCodes'=>'HU','productCodes'=>$codes['records'][0]['productCode'],'beginDate'=>'01/10/2026','endDate'=>'31/10/2026'],'search'=>'maize','limit'=>50]);
 check($october['returned']>0,'Live Hungarian maize prices');
 echo 'LIVE PASS: maize codes '.$codes['returned'].', HU October records '.$october['returned']."\n";
}
echo "PASS: Agrifood discovery, validation, exact values, limits, paging, empty/error handling and shared JSON transport decoding\n";
