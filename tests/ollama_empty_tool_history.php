<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/provider/ProviderInterface.php';
require dirname(__DIR__).'/core/provider/OllamaProvider.php';
$method=new ReflectionMethod(\mara\core\provider\OllamaProvider::class,'normalizeToolHistory');
$messages=[
 ['role'=>'assistant','content'=>'','tool_calls'=>[
  ['id'=>'catalog','function'=>['name'=>'mcp_stacon_catalog','arguments'=>[]]],
  ['id'=>'query','function'=>['name'=>'mcp_energy','arguments'=>['metric'=>'day_ahead_price','optional'=>null,'items'=>[]]]],
  ['id'=>'object','function'=>['name'=>'already_object','arguments'=>new stdClass()]]
 ]],
 ['role'=>'tool','content'=>'{"records":[],"value":null}'],
 ['role'=>'user','content'=>'List metrics']
];
$result=$method->invoke(null,$messages);
$json=json_encode($result,JSON_THROW_ON_ERROR);
if(!str_contains($json,'"name":"mcp_stacon_catalog","arguments":{}') ||
 !str_contains($json,'"optional":null,"items":[]') ||
 $messages[0]['tool_calls'][0]['function']['arguments']!==[] ||
 $result[1]!==$messages[1] || $result[2]!==$messages[2]) throw new RuntimeException('History normalization corrupted arguments or other messages');
echo "PASS: empty tool arguments encode as objects; nonempty arguments, nested arrays, nulls and original history preserved\n";
