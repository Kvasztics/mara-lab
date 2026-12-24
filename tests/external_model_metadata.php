<?php
declare(strict_types=1);
require __DIR__.'/openai_provider.php';
use mara\core\provider\ExternalModelMetadata as Metadata;
use mara\core\provider\OpenAICompatibleProvider as Provider;
use mara\core\provider\HttpFixture as HTTP;
use mara\core\ModelCommunicationLog as Log;
$venice = ['id'=>'chat-model', 'type'=>'text', 'owned_by'=>'venice.ai', 'model_spec'=>[
    'name'=>'Example <model>', 'description'=>'A model description', 'availableContextTokens'=>64000,
    'capabilities'=>['supportsFunctionCalling'=>false, 'supportsVision'=>false, 'supportsReasoning'=>false, 'supportsWebSearch'=>true, 'quantization'=>'fp8'],
    'privacy'=>'private', 'offline'=>false, 'pricing'=>['input'=>['usd'=>0.19], 'output'=>['usd'=>0.88]],
]];
$known=Metadata::normalize($venice);
check($known['tools']===false && $known['provider_web_search']===true && $known['context']===64000, 'Venice explicit false differs from supported web search and context');
check(!array_key_exists('video',$known) && !array_key_exists('max_output',$known), 'Missing Venice fields remain unknown');
check($known['input_usd_per_million']===0.19 && $known['quantization']==='fp8', 'Venice rates retain the documented per-million unit');
$feather=['id'=>'Owner/Model', 'context_length'=>262144, 'max_completion_tokens'=>32768,
    'features'=>['tool_use'=>true], 'vision_supported'=>false, 'parameter_size'=>27000000000,
    'active_parameters'=>3000000000, 'is_gated'=>false, 'available_on_current_plan'=>false,
    'availability'=>['tier'=>'warm'], 'pricing'=>['prompt'=>'0.0000004', 'completion'=>'0.000003']];
$partial=Metadata::normalize($feather);
check($partial['tools']===true && $partial['vision']===false && !array_key_exists('thinking',$partial), 'Featherless optional capabilities remain independently known or unknown');
check($partial['max_output']===32768 && $partial['size']==='27B' && $partial['available_on_current_plan']===false, 'Featherless output, parameter count and explicit plan restriction retained');
check(abs($partial['input_usd_per_million']-0.4)<0.000001 && $partial['output_usd_per_million']===3.0, 'Featherless per-token pricing converts to per-million units');
$unknown=Metadata::normalize(['id'=>'only-id', 'features'=>['tool_use'=>'false']]);
check($unknown['capabilities_known']===false && !array_key_exists('tools',$unknown), 'Missing or invalid booleans are not false');
$provider=new Provider(['url'=>'https://api.example.test/v1', 'api_key'=>'DUMMY-META-KEY']);
fixture(['data'=>[$venice,['id'=>'painting','type'=>'image']]]);
check(array_column($provider->models(),'name')===['chat-model'], 'Text selector excludes explicitly typed image entries');
$requests=count(HTTP::$requests);$info=$provider->capabilities('chat-model');
check($info['tools']===false && count(HTTP::$requests)===$requests && $info['metadata_endpoint']==='https://api.example.test/v1', 'Model metadata reuses fetched catalogue and records its origin');
$featherProvider=new Provider(['url'=>'https://api.featherless.ai/v1','api_key'=>'DUMMY-FEATHER-KEY']);
fixture($feather);$info=$featherProvider->capabilities('Owner/Model');
check(end(HTTP::$requests)->url==='https://api.featherless.ai/v1/models/Owner%2FModel' && $info['max_output']===32768, 'Featherless exact model retrieval works outside the top-50 catalogue');
$provider->prepare(['basemodel'=>'chat-model']);
$response=['error'=>['message'=>'Unsupported tools; echo DUMMY-META-KEY Bearer unrelated-secret', 'code'=>'unsupported_tools',
    'api_key'=>'another-private-value', 'request_url'=>'https://example.test/?token=hidden-value&ok=1'], 'request_id'=>'upstream-fixture'];
fixture($response,400);fails(fn()=>$provider->chat([['role'=>'user','content'=>'Hi']]),'HTTP');
$entry=end(Log::$entries);$body=json_decode($entry['raw_response'],true,512,JSON_THROW_ON_ERROR);
check($entry['http_status']===400 && $body['error']['code']==='unsupported_tools' && $body['request_id']==='upstream-fixture' && !$entry['raw_response_truncated'], 'Full small HTTP error JSON retained with status and request ID');
foreach (['DUMMY-META-KEY','unrelated-secret','another-private-value','hidden-value'] as $secret) check(!str_contains($entry['raw_response'],$secret),'HTTP error response removes credential: '.$secret);
HTTP::$status=502;HTTP::$chunks=['<html>Upstream gateway failed</html>'];HTTP::$errno=0;
fails(fn()=>$provider->chat([]),'HTTP');check(str_contains(end(Log::$entries)['raw_response'],'Upstream gateway failed'), 'Non-JSON HTTP error body preserved');
HTTP::$chunks=[str_repeat('x',1024*1024+25)];
fails(fn()=>$provider->chat([]),'HTTP');$entry=end(Log::$entries);
check($entry['raw_response_truncated'] && strlen($entry['raw_response'])===1024*1024 && $entry['raw_response_bytes_received']===1024*1024+25, 'Oversized diagnostic body has explicit bounded truncation');
HTTP::$status=200;HTTP::$chunks=['data: {"error":{"message":"stream rejected DUMMY-META-KEY","code":"stream-fixture"}}'."\n\n"];
fails(fn()=>$provider->chat([],[],[],static function(string $text):void{}),'stream error');
$entry=end(Log::$entries);
check(str_contains($entry['raw_response'],'stream-fixture') && !str_contains($entry['raw_response'],'DUMMY-META-KEY'), 'HTTP 200 in-band SSE errors retain redacted wire data even when parser throws');
echo "PASS external metadata and error bodies: Venice/Featherless schemas, unknown vs false, exact detail endpoint, pricing, raw HTTP JSON/HTML, redaction and truncation.\n";
