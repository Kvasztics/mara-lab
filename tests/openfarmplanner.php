<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/JsonApiClient.php';
require dirname(__DIR__).'/core/OpenFarmPlannerApi.php';
function check(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
function rejects(callable $fn,string $part): void {try {$fn();}catch(Throwable $e){check(str_contains($e->getMessage(),$part),$e->getMessage());return;}throw new RuntimeException('Expected rejection');}
class StubFarmClient extends mara\core\JsonApiClient {
    public array $calls=[]; public array $response=[]; public ?Throwable $error=null;
    public function get(string $origin,string $path,array $query=[],array $options=[]): array {$this->calls[]=[$origin,$path,$query,$options];if($this->error)throw $this->error;return $this->response;}
}
$c=new StubFarmClient();$api=new mara\core\OpenFarmPlannerApi($c);$cfg=['api_token'=>'ofp_pat_fixture'];
$r=$api->run(['resource'=>'tasks','describe'=>true]);check(isset($r['definition']['filters']['status'])&&!$c->calls,'Schema without token/network');
rejects(fn()=>$api->run([]),'Configure');
$c->response=['project_id'=>7,'project_name'=>'Fixture','token_scope'=>'read','echo'=>'ofp_pat_fixture','api_token'=>'other'];
$r=$api->run([],$cfg);check($r['data']['project_id']===7&&$r['data']['echo']==='[REDACTED]'&&$r['data']['api_token']==='[REDACTED]','Private context/redaction');
check($c->calls[0][3]['bearer_token']==='ofp_pat_fixture'&&!$c->calls[0][2],'Token in transport only');
$c->response=['count'=>3,'next'=>'https://evil.invalid/ignored','results'=>[['id'=>1,'name'=>'Tomato','raw'=>null,'effective_values'=>['spacing'=>30]]]];
$r=$api->run(['resource'=>'crops','search'=>'bean','limit'=>1],$cfg);check($r['returned']===0&&$r['next_request']['page']===2&&$r['api_total']===3,'Empty local match retains API continuation');
$r=$api->run(['resource'=>'crops','search'=>'tomato'],$cfg);check($r['records'][0]['raw']===null,'Null and effective values preserved');
$c->response=['id'=>1,'effective_values'=>['spacing'=>30]];
$r=$api->run(['resource'=>'crops','id'=>1,'field'=>'effective_values'],$cfg);check($r['data']['spacing']===30&&str_ends_with($c->calls[count($c->calls)-1][1],'/1/'),'Detail path and field');
$c->response=['count'=>0,'next'=>null,'results'=>[]];
$api->run(['resource'=>'tasks','season_id'=>3,'filters'=>['status'=>'pending','due_date__gte'=>'2026-12-14']],$cfg);
check($c->calls[count($c->calls)-1][3]['season_id']===3,'Season header');
rejects(fn()=>$api->run(['resource'=>'tasks','filters'=>['due_date__gte'=>'2026-02-31']],$cfg),'valid YYYY');
rejects(fn()=>$api->run(['resource'=>'tasks','filters'=>['status'=>'invented']],$cfg),'Invalid filter');
rejects(fn()=>$api->run(['resource'=>'crops','filters'=>['project_id'=>2]],$cfg),'Unknown filter');
rejects(fn()=>$api->run(['resource'=>'crops','season_id'=>1],$cfg),'season_id');
rejects(fn()=>$api->run(['resource'=>'../../delete'],$cfg),'Unknown resource');
rejects(fn()=>$api->run(['resource'=>'crops','id'=>'../1'],$cfg),'positive integer');
$c->error=new RuntimeException('secret echoed ofp_pat_fixture',403);
rejects(fn()=>$api->run([],$cfg),'authentication or permission');
echo "PASS: context, schema, credentials, fixed routes, filters, dates, season, page continuation, detail fields, inheritance, controlled errors\n";
