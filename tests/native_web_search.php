<?php
declare(strict_types=1);
require __DIR__.'/openai_provider.php';
use mara\core\provider\OpenAICompatibleProvider as Provider;
use mara\core\provider\HttpFixture as HTTP;
define('LANG',parse_ini_file(dirname(__DIR__).'/public/assets/languages/en.ini'));
$provider=new Provider(['url'=>'https://api.venice.ai/api/v1','api_key'=>'DUMMY-VENICE-KEY']);
$provider->prepare(['basemodel'=>'chat-model']);
$reply=['choices'=>[['message'=>['content'=>'A recent answer ^1^.'],'finish_reason'=>'stop']],
    'venice_parameters'=>['web_search_citations'=>[
        ['title'=>'A source [one]','url'=>'https://example.test/recent'],
        ['title'=>'Invalid','url'=>'javascript:alert(1)'],
        ['title'=>'<img src=x onerror=alert(1)>','url'=>'https://example.test/other'],
    ]]];
fixture($reply);
$result=$provider->chat([['role'=>'user','content'=>'What changed?']],['capabilities'=>['tools'=>false,'web_search'=>true]]);
$request=end(HTTP::$requests);$payload=json_decode($request->options[CURLOPT_POSTFIELDS],true);
check(!isset($payload['tools']) && $payload['venice_parameters']['enable_web_search']==='auto', 'Native search works independently of Mara function tools');
check($payload['venice_parameters']['enable_web_citations'] && !$payload['venice_parameters']['return_search_results_as_documents'], 'Citations enabled without synthetic tool calls');
check(str_contains($result->content,'https://example.test/recent') && count($result->meta['native_web_citations'])===2, 'Only returned safe URLs become source links');
check(!str_contains($result->content,'<img') && !str_contains($result->content,'javascript:'), 'Citation markup cannot inject HTML or unsafe URLs');
fixture($reply);$result=$provider->chat([],['capabilities'=>['web_search'=>false]]);
$payload=json_decode(end(HTTP::$requests)->options[CURLOPT_POSTFIELDS],true);
check($payload['venice_parameters']['enable_web_search']==='off' && !str_contains($result->content,'Web sources'), 'Switch off explicitly disables Venice search and citation appendix');
$provider->prepare(['basemodel'=>'chat-model','modelinfo'=>['provider_web_search'=>false,'metadata_endpoint'=>'https://api.venice.ai/api/v1','metadata_model'=>'chat-model']]);
fixture($reply);$provider->chat([],['capabilities'=>['web_search'=>true]]);
check(json_decode(end(HTTP::$requests)->options[CURLOPT_POSTFIELDS],true)['venice_parameters']['enable_web_search']==='off','Fresh explicit unsupported capability overrides an old enabled switch');
$other=new Provider(['url'=>'https://api.featherless.ai/v1','api_key'=>'DUMMY-FEATHER-KEY']);$other->prepare(['basemodel'=>'owner/model']);fixture($reply);
$other->chat([],['capabilities'=>['web_search'=>true]]);
check(!isset(json_decode(end(HTTP::$requests)->options[CURLOPT_POSTFIELDS],true)['venice_parameters']), 'No Venice-specific parameters leak to Featherless');
$provider->prepare(['basemodel'=>'chat-model']);
HTTP::$status=200;HTTP::$errno=0;HTTP::$chunks=[
    'data: '.json_encode(['venice_parameters'=>['web_search_citations'=>[['title'=>'Stream source','url'=>'https://example.test/stream']]]])."\n\n",
    'data: '.json_encode(['choices'=>[['delta'=>['content'=>'Answer'],'finish_reason'=>null]]])."\n\n",
    'data: '.json_encode(['venice_parameters'=>['enable_web_search'=>'auto'],'choices'=>[['delta'=>[],'finish_reason'=>'stop']]])."\n\n",
    "data: [DONE]\n\n",
];
$chunks='';$result=$provider->chat([],['capabilities'=>['web_search'=>true]],[],static function(string $text)use(&$chunks):void{$chunks.=$text;});
check($chunks===$result->content && str_contains($chunks,'https://example.test/stream'), 'Streaming and stored final content include identical source links and retain first-frame citations');
echo "PASS native Venice web search: independent on/off, capability restriction, provider isolation, validated citations and streaming parity.\n";
