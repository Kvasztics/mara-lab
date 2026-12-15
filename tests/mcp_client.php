<?php
declare(strict_types=1);
namespace mara\core {class App {public static function get(string $key,mixed $default=null): mixed {return $default;}}}
namespace {
require dirname(__DIR__).'/core/McpClient.php';
require dirname(__DIR__).'/core/tools/ToolInterface.php';
require dirname(__DIR__).'/core/tools/McpRemoteTool.php';
function check(bool $ok,string $why): void{if(!$ok)throw new RuntimeException($why);}
function rejects(callable $fn,string $code): void{try{$fn();}catch(RuntimeException $e){check(str_contains($e->getMessage(),$code),'Expected '.$code.', got '.$e->getMessage());return;}throw new RuntimeException('Expected failure');}
use mara\core\McpClient;
$config=['url'=>'http://127.0.0.1:8091/mcp','api_token'=>'fixture-secret','allowed_tools'=>'stacon_catalog,stacon_energy_query','timeout'=>30];
$schema=['type'=>'object','properties'=>[]];$schemaJson='{"type":"object","properties":{}}';
$remote=['name'=>'stacon_catalog','description'=>'Read stored data','inputSchema'=>$schema,'inputSchemaJson'=>$schemaJson];
$calls=[];$client=new McpClient($config,static function($packet)use(&$calls,$remote){$calls[]=$packet;return ['ok'=>true,'result'=>['server'=>['name'=>'STACON'],'tools'=>[$remote],'content'=>[['type'=>'text','text'=>'fixture-secret']]]];});
$catalog=$client->catalog();check(count($catalog['tools'])===1&&$catalog['content'][0]['text']==='[REDACTED]','Discovery and token echo redaction');
$tool=new \mara\core\tools\McpRemoteTool($client,$remote,7);$definition=$tool->definition();
check(strlen($tool->name())<=64&&preg_match('/^[a-zA-Z0-9_]+$/D',$tool->name()),'Provider-safe stable alias');
check(McpClient::alias('https://other/mcp','stacon_catalog')!==$tool->name(),'Endpoint namespaces do not collide');
$json=json_encode($definition,JSON_THROW_ON_ERROR);check(str_contains($json,'"properties":{}')&&!str_contains($json,'fixture-secret'),'Zero-argument object schema preserved; no key in model definition');
$tool->execute([],['model_id'=>7]);check($calls[1]['arguments'] instanceof stdClass,'Root arguments encode as an object');
rejects(fn()=>$tool->execute([],['model_id'=>8]),'mcp_not_allowed');
$before=count($calls);rejects(fn()=>$client->call('delete_data',[]),'mcp_not_allowed');check(count($calls)===$before,'Local allowlist enforced before transport');
foreach(['http://example.test/mcp','file:///etc/passwd','https://user:password@example.test/mcp','https://example.test/mcp?token=secret'] as $url)rejects(fn()=>new McpClient(array_replace($config,['url'=>$url])),str_starts_with($url,'http://')?'mcp_https':'mcp_url');
$result=['structured_content'=>['x'=>1],'content'=>[['type'=>'text','text'=>'{"x":1}'],['type'=>'text','text'=>'Extra note']]];
$model=McpClient::forModel($result);check(count($model['content'])===1&&count($result['content'])===2,'Only exact duplicate JSON omitted from model context; raw reply unchanged');
$failed=new McpClient($config,static fn($p)=>['ok'=>false,'error'=>'mcp_auth']);rejects(fn()=>$failed->catalog(),'mcp_auth');
$remoteError=new McpClient($config,static fn($p)=>['ok'=>true,'result'=>['is_error'=>true,'content'=>[['type'=>'text','text'=>'Invalid calendar date']]]]);rejects(fn()=>$remoteError->call('stacon_energy_query',[]),'Invalid calendar date');
echo "PASS: stable aliases, exact object schemas, model scope, allowlist, URL policy, secret redaction, SDK error propagation, remote failures and lossless raw/model separation\n";
}
