<?php
declare(strict_types=1);
namespace mara\core {
    class ModelCommunicationLog {
        public static array $entries=[];
        public static function write(array $entry): void {self::$entries[]=$entry;}
    }
}
namespace mara\core\provider {
    // Exercise the real HTTP adapter without external requests or a live token.
    class HttpFixture {
        public static array $requests=[];
        public static int $status=200;
        public static int $errno=0;
        public static array $chunks=[];
    }
    function curl_init(string $url): object {return (object)['url'=>$url,'options'=>[]];}
    function curl_setopt_array(object $ch,array $options): bool {$ch->options=$options;return true;}
    function curl_getinfo(object $ch,int $option): int {return HttpFixture::$status;}
    function curl_errno(object $ch): int {return HttpFixture::$errno;}
    function curl_exec(object $ch): bool {
        HttpFixture::$requests[]=$ch;
        if (HttpFixture::$errno) return false;
        foreach(HttpFixture::$chunks as $chunk) if (($ch->options[CURLOPT_WRITEFUNCTION])($ch,$chunk)!==strlen($chunk)) return false;
        return true;
    }
    function curl_close(object $ch): void {}
}
namespace {
    require dirname(__DIR__).'/core/provider/ProviderInterface.php';
    require dirname(__DIR__).'/core/provider/ProviderResponse.php';
    require dirname(__DIR__).'/core/provider/ChatStream.php';
    require dirname(__DIR__).'/core/provider/ExternalModelMetadata.php';
    require dirname(__DIR__).'/core/provider/OpenAICompatibleProvider.php';
    use mara\core\provider\OpenAICompatibleProvider as Provider;
    use mara\core\provider\HttpFixture as HTTP;
    use mara\core\ModelCommunicationLog as Log;
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    function fixture(array $response,int $status=200): void {HTTP::$status=$status;HTTP::$errno=0;HTTP::$chunks=[json_encode($response,JSON_THROW_ON_ERROR)];}
    function fails(callable $fn,string $code): void {
        try {$fn();throw new LogicException('Expected '.$code);}
        catch (RuntimeException $error) {check(str_contains($error->getMessage(),$code),'Wrong error: '.$error->getMessage());}
    }
    $secret='dummy-key-NOT-A-REAL-SECRET';
    $p=new Provider(['url'=>'https://api.example.test/v1/','api_key'=>$secret]);
    check($p->prepare(['basemodel'=>'owner/model']),'Remote model prepares.');
    check(HTTP::$requests===[],'Prepare must not send paid warmup or catalogue requests.');
    check($p->capabilities()['capabilities_known']===false,'Do not invent model capabilities.');
    fixture(['data'=>[['id'=>'Z/model'],['id'=>'a/model'],['id'=>'Z/model'],['id'=>"bad\nvalue"]]]);
    check(array_column($p->models(),'name')===['a/model','Z/model'],'Models sorted/deduplicated/validated.');
    $request=HTTP::$requests[0];
    check($request->url==='https://api.example.test/v1/models','URL normalization.');
    check(in_array('Authorization: Bearer '.$secret,$request->options[CURLOPT_HTTPHEADER],true),'Server-side Bearer authentication.');
    check($request->options[CURLOPT_FOLLOWLOCATION]===false,'Do not redirect credentials.');
    check(!isset($request->options[CURLOPT_SSL_VERIFYPEER]),'Keep default TLS verification.');
    fixture(['model'=>'owner/model','usage'=>['prompt_tokens'=>10,'completion_tokens'=>3],'choices'=>[['finish_reason'=>'stop','message'=>['content'=>'Szia!']]]]);
    $tools=[['type'=>'function','function'=>['name'=>'stacon_catalog','parameters'=>['type'=>'object','properties'=>new stdClass()]]]];
    $history=[['role'=>'user','content'=>'Hi'],['role'=>'assistant','content'=>null,'tool_calls'=>[['index'=>0,'id'=>'call_1','function'=>['name'=>'stacon_catalog','arguments'=>[]]]]],['role'=>'tool','tool_call_id'=>'call_1','content'=>'{}']];
    $result=$p->chat($history,['num_ctx'=>4096,'repeat_penalty'=>1.1,'think'=>false,'temperature'=>0.7,'top_p'=>0.9,'max_tokens'=>-1,'seed'=>9],$tools);
    $payload=json_decode(end(HTTP::$requests)->options[CURLOPT_POSTFIELDS],true,512,JSON_THROW_ON_ERROR);
    check(array_intersect_key($payload,array_flip(['num_ctx','repeat_penalty','think','max_tokens']))===[],'Omit local/vendor params and auto token sentinel.');
    check($payload['model']==='owner/model'&&$payload['tools']===json_decode(json_encode($tools),true),'Model and tools forwarded.');
    check($payload['messages'][1]['tool_calls'][0]['function']['arguments']==='{}','Empty arguments must serialize to JSON object string.');
    check(!isset($payload['messages'][1]['tool_calls'][0]['index'])&&$payload['messages'][2]['tool_call_id']==='call_1','OpenAI tool call history links preserved.');
    check($result->content==='Szia!'&&$result->usage['prompt_tokens']===10,'ProviderResponse content and usage.');
    $p->chat([['role'=>'user','content'=>'Hi']],['max_tokens'=>128]);
    check(json_decode(end(HTTP::$requests)->options[CURLOPT_POSTFIELDS],true)['max_tokens']===128,'Positive output token budget forwarded.');
    $messages=Provider::messages([['role'=>'user','content'=>'Describe','images'=>['data:image/png;base64,abc']]]);
    check($messages[0]['content'][1]['image_url']['url']==='data:image/png;base64,abc'&&!isset($messages[0]['images']),'Image message protocol conversion.');

    $frames=[
        ['id'=>'chat1','model'=>'owner/model','choices'=>[['delta'=>['reasoning'=>'brief'],'finish_reason'=>null]]],
        ['choices'=>[['delta'=>['content'=>'Árvíz '],'finish_reason'=>null]]],
        ['choices'=>[['delta'=>['content'=>'tűrő','tool_calls'=>[['index'=>0,'id'=>'call_2','type'=>'function','function'=>['name'=>'lookup','arguments'=>'{"q":']]]],'finish_reason'=>null]]],
        ['choices'=>[['delta'=>['tool_calls'=>[['index'=>0,'function'=>['arguments'=>'"alma"}']]]],'finish_reason'=>'tool_calls']]],
        ['choices'=>[],'usage'=>['prompt_tokens'=>12,'completion_tokens'=>5]],
    ];
    $wire=implode('',array_map(fn($frame)=>'data: '.json_encode($frame,JSON_UNESCAPED_UNICODE)."\r\n\r\n",$frames))."data: [DONE]\n\n";
    HTTP::$chunks=str_split($wire,7);$text='';
    $streamed=$p->chat([['role'=>'user','content'=>'Test']],[],[],function(string $chunk)use(&$text):void{$text.=$chunk;});
    check($text==='Árvíz tűrő'&&$streamed->content===$text,'Fragmented UTF-8 SSE content.');
    check($streamed->reasoning==='brief'&&$streamed->usage['completion_tokens']===5,'Stream reasoning and trailing usage.');
    check($streamed->toolCalls[0]['id']==='call_2'&&$streamed->toolCalls[0]['function']['arguments']==='{"q":"alma"}','Fragmented native tool call arguments.');
    check($streamed->finishReason==='tool_calls','Finish reason retained.');
    $payload=json_decode(end(HTTP::$requests)->options[CURLOPT_POSTFIELDS],true);
    check($payload['stream']&&$payload['stream_options']['include_usage'],'Stream usage requested.');
    HTTP::$chunks=["data: {\"choices\":[{\"delta\":{\"content\":\"partial\"}}]}\n\n"];
    fails(fn()=>$p->chat([],[],[],static function(string $chunk):void{}),'before completion');
    foreach([401=>'AUTH',402=>'BALANCE',403=>'AUTH',404=>'MODEL',429=>'RATE',500=>'HTTP'] as $status=>$error) {
        fixture(['error'=>['message'=>'echo '.$secret]],$status);$before=count(HTTP::$requests);
        fails(fn()=>$p->chat([]),$error);
        check(count(HTTP::$requests)===$before+1,'No automatic paid retry.');
    }
    HTTP::$errno=CURLE_OPERATION_TIMEDOUT;fails(fn()=>$p->chat([]),'TIMEOUT');
    fixture(['choices'=>[['message'=>['content'=>'echo '.$secret.' Bearer other-secret']]]]);$p->chat([]);
    check(!str_contains(json_encode(Log::$entries),$secret)&&!str_contains(json_encode(Log::$entries),'other-secret'),'Logs redact credentials and HTTP error bodies.');
    fixture(['unexpected'=>'not a catalogue']);fails(fn()=>$p->models(),'RESPONSE');
    fixture(['choices'=>[['message'=>['content'=>null,'tool_calls'=>[['id'=>'empty','type'=>'function','function'=>['name'=>'catalog','arguments'=>'{}']]]],'finish_reason'=>'tool_calls']]]);
    check(count($p->chat([])->toolCalls)===1,'Null content accepted for tool-only responses.');
    foreach(['http://remote.test/v1','https://user:pass@example.test/v1','https://example.test/v1?token=bad'] as $url) {
        try {new Provider(['url'=>$url]);throw new LogicException('URL should be rejected.');}catch(RuntimeException){}
    }
    new Provider(['url'=>'http://127.0.0.1:8082/v1']);
    fails(fn()=>(new Provider([]))->prepare(['basemodel'=>'owner/model']),'AUTH');
    fails(fn()=>(new Provider([]))->models(),'AUTH');
    check(!$p->prepare(['basemodel'=>str_repeat('x',257)]),'Model ID database length enforced.');
    echo "PASS OpenAI provider: HTTP/auth, model catalogue, payload/history, SSE/tools/usage, errors/redaction, no retries.\n";
}
