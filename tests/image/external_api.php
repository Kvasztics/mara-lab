<?php
declare(strict_types=1);
namespace mara\core\integration {
    class ApiHttpFixture {
        public static array $responses=[], $requests=[];
        public static function push(string $body,string $type='application/json',int $status=200,int $errno=0):void {self::$responses[]=compact('body','type','status','errno');}
    }
    function curl_init(string $url): object {return (object)['url'=>$url,'options'=>[],'response'=>[]];}
    function curl_setopt_array(object $ch,array $options): bool {$ch->options=$options;return true;}
    function curl_exec(object $ch): bool {
        $ch->response=array_shift(ApiHttpFixture::$responses)??throw new \LogicException('Unexpected HTTP request: '.$ch->url);
        $entry=['url'=>$ch->url,'options'=>$ch->options];
        if(is_array($ch->options[CURLOPT_POSTFIELDS]??null))foreach($ch->options[CURLOPT_POSTFIELDS] as $value)if($value instanceof \CURLFile){$entry['upload_path']=$value->getFilename();$entry['upload_bytes']=file_get_contents($entry['upload_path']);$entry['upload_mode']=fileperms($entry['upload_path'])&0777;}
        ApiHttpFixture::$requests[]=$entry;
        if($ch->response['errno'])return false;
        foreach(str_split($ch->response['body'],97) as $chunk)if(($ch->options[CURLOPT_WRITEFUNCTION])($ch,$chunk)!==strlen($chunk))return false;
        return true;
    }
    function curl_getinfo(object $ch,int $field): mixed {return $field===CURLINFO_CONTENT_TYPE?$ch->response['type']:$ch->response['status'];}
    function curl_errno(object $ch): int {return $ch->response['errno'];}
    function curl_close(object $ch): void {}
    function gethostbynamel(string $host): array|false {return $host==='private.test'?['127.0.0.1']:['93.184.216.34'];}
}
namespace {
    $root=dirname(__DIR__,2);
    define('LANG',parse_ini_file($root.'/public/assets/languages/en.ini'));
    define('DIR_HOST','https://mara.test');define('DIR_ROOT',sys_get_temp_dir().'/mara-image-api-test-'.bin2hex(random_bytes(6)));
    foreach(['ExternalImageException','ExternalImageSettings','ExternalImageApi','ImageInput','ImageJob'] as $name)require $root.'/core/integration/'.$name.'.php';
    use mara\core\integration\ExternalImageApi as Api;
    use mara\core\integration\ExternalImageException as ApiError;
    use mara\core\integration\ExternalImageSettings as Config;
    use mara\core\integration\ApiHttpFixture as HTTP;
    function check(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
    function reject(callable $fn,int $code=400):void {try{$fn();throw new LogicException('Expected rejection');}catch(ApiError $e){check($e->getCode()===$code,'Unexpected rejection code: '.$e->getCode());}}
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==');
    $venice=['profile'=>'venice','url'=>'https://api.example.test/v1','api_key'=>'DUMMY-PRIVATE-KEY','timeout'=>300];
    $openai=['profile'=>'openai']+array_diff_key($venice,['profile'=>true]);
    $input=['model'=>'painting','prompt'=>'A canal','mode'=>'txt2img','image_count'=>1];
    $api=new Api($venice);
    HTTP::push(json_encode(['data'=>[['id'=>'painting','type'=>'image','model_spec'=>['constraints'=>['aspectRatios'=>['1:1','16:9'],'qualities'=>['low','high'],'resolutions'=>['1K','2K'],'promptCharacterLimit'=>100],'capabilities'=>['supportsTransparentBackground'=>true]]],['id'=>'a-chat-model','type'=>'text']]]));
    $models=$api->models('txt2img');
    check(array_keys($models)===['painting'],'Venice only lists image models, not chat models.');
    check($models['painting']['aspectRatios']===['1:1','16:9'],'Catalogue constraints preserved without guessed capabilities.');
    check(str_ends_with(HTTP::$requests[0]['url'],'/models?type=image'),'Venice generation catalogue is typed.');
    $request=$api->buildRequest($input+['api_sizing'=>'ratio','api_ratio'=>'16:9','api_resolution'=>'2K','api_quality'=>'low','api_format'=>'png'],$models['painting']);
    check($request['path']==='/image/generate'&&$request['payload']['aspect_ratio']==='16:9'&&!isset($request['payload']['width']),'Native aspect-ratio sizing does not mix pixels.');
    check(!isset($request['payload']['steps'],$request['payload']['safe_mode']),'No unrequested advanced/moderation options.');
    reject(fn()=>$api->buildRequest($input+['api_sizing'=>'pixels','width'=>1024,'height'=>1024],$models['painting']));
    reject(fn()=>$api->buildRequest($input+['api_resolution'=>'4K'],$models['painting']));
    reject(fn()=>$api->buildRequest($input+['api_ratio'=>'3:4','api_sizing'=>'ratio'],$models['painting']));
    reject(fn()=>$api->buildRequest(array_replace($input,['prompt'=>str_repeat('x',101)]),$models['painting']));
    $advanced=$api->buildRequest($input+['api_advanced'=>true,'steps'=>10,'cfg_scale'=>3,'seed'=>123,'negative_prompt'=>'fog'],['supportsSteps'=>false]);
    check(!isset($advanced['payload']['steps'])&&$advanced['payload']['cfg_scale']===3.0&&$advanced['payload']['seed']===123,'Explicit unsupported fields suppressed; advanced values otherwise preserved.');
    $edit=array_replace($input,['model'=>'painting-edit','mode'=>'img2img','init_image'=>base64_encode($png)]);
    $request=$api->buildRequest($edit+['api_format'=>'webp','api_safe_mode'=>'off']);
    check($request['path']==='/image/edit'&&$request['payload']['image']===base64_encode($png)&&$request['payload']['output_format']==='webp','Venice edit uses native image payload.');
    reject(fn()=>$api->buildRequest($edit+['api_quality'=>'high']));
    reject(fn()=>$api->buildRequest($edit+['mask'=>'ignored-mask']));
    $generic=new Api($openai);
    $request=$generic->buildRequest($input+['api_size'=>'1536x1024','api_quality'=>'low','api_format'=>'png']);
    check($request['path']==='/images/generations'&&$request['payload']['n']===1&&$request['payload']['size']==='1536x1024','Generic generation uses the OpenAI schema.');
    check(!isset($request['payload']['negative_prompt'],$request['payload']['steps'],$request['payload']['sampler_name']),'Local sampler fields never leak into generic API.');
    $request=$generic->buildRequest($edit);
    check($request['path']==='/images/edits'&&isset($request['files']['image'])&&!isset($request['payload']['image']),'Generic edit uses multipart upload.');
    HTTP::push(json_encode(['data'=>[['id'=>'llama-text'],['id'=>'image-typed','type'=>'image']]]));
    check(array_keys($generic->models('txt2img'))===['image-typed'],'Untyped generic model catalogue is not falsely classified as image-capable.');
    $directory=DIR_ROOT.'/public/genimages/user_1';
    HTTP::push(json_encode(['images'=>[base64_encode($png)]]));
    $result=$api->generate($input,$directory,'/genimages/user_1',1,str_repeat('a',32));
    $saved=$directory.'/'.basename($result['image']);
    check(file_get_contents($saved)===$png&&str_starts_with($result['image'],'https://mara.test/genimages/user_1/gen_'),'Image bytes reach the existing per-user gallery naming scheme.');
    HTTP::push(json_encode(['data'=>[['id'=>'painting-edit','type'=>'inpaint']]]));
    HTTP::push($png,'image/png');
    check(count($api->generate($edit,$directory,'/genimages/user_1',1,str_repeat('b',32))['images'])===1,'Binary Venice edit response saved.');
    HTTP::push(json_encode(['data'=>[['b64_json'=>base64_encode($png)]]]));
    $generic->generate($edit,$directory,'/genimages/user_1',1,str_repeat('c',32));
    $last=end(HTTP::$requests);
    check($last['upload_bytes']===$png&&$last['upload_mode']===0600&&!file_exists($last['upload_path']),'Generic multipart file is private and removed after request.');
    check(!in_array('Content-Type: application/json',$last['options'][CURLOPT_HTTPHEADER],true),'Let curl set multipart boundaries.');
    HTTP::push('{"error":"upstream failure"}','application/json',500);
    reject(fn()=>$generic->generate($edit,$directory,'/genimages/user_1',1,str_repeat('d',32)),500);
    check(!file_exists(end(HTTP::$requests)['upload_path']),'Multipart input removed after HTTP failure too.');
    symlink($directory,DIR_ROOT.'/linked-gallery');$before=count(HTTP::$requests);
    reject(fn()=>$generic->generate($input,DIR_ROOT.'/linked-gallery','/genimages/user_1',1,str_repeat('d',32)),500);
    check(count(HTTP::$requests)===$before,'Unwritable/unsafe storage is rejected before a paid request.');
    foreach([401,402,429,500] as $status){
        HTTP::push('{"error":"DUMMY-PRIVATE-KEY"}','application/json',$status);$count=count(HTTP::$requests);
        reject(fn()=>$generic->generate($input,$directory,'/genimages/user_1',1,str_repeat('d',32)),$status);
        check(count(HTTP::$requests)===$count+1,'No automatic generation retry.');
    }
    HTTP::push(json_encode(['data'=>[['url'=>'https://cdn.example.test/image.png?signature=opaque']]]));HTTP::push($png,'image/png');
    $generic->generate($input,$directory,'/genimages/user_1',1,str_repeat('e',32));
    $download=end(HTTP::$requests)['options'];
    check($download[CURLOPT_RESOLVE]===['cdn.example.test:443:93.184.216.34']&&$download[CURLOPT_PROXY]==='','API result download pins a public IP and bypasses ambient proxies.');
    check(!array_filter($download[CURLOPT_HTTPHEADER],fn($h)=>str_starts_with($h,'Authorization:'))&&$download[CURLOPT_FOLLOWLOCATION]===false,'Do not forward credentials or follow arbitrary result redirects.');
    foreach(['https://private.test/image.png','http://cdn.example.test/image.png','https://user:pass@cdn.example.test/image.png','https://127.0.0.1/image.png'] as $url){
        HTTP::push(json_encode(['data'=>[['url'=>$url]]]));$before=count(HTTP::$requests);
        reject(fn()=>$generic->generate($input,$directory,'/genimages/user_1',1,str_repeat('f',32)),502);
        check(count(HTTP::$requests)===$before+1,'Unsafe image URL blocked before download.');
    }
    $safe=Config::forEditor($venice);check(!isset($safe['api_key'])&&$safe['key_configured'],'Browser settings never contain token.');
    foreach(['http://remote.test/v1','https://user:pass@example.test/v1','https://example.test?token=bad'] as $url)reject(fn()=>Config::validate(['url'=>$url]));
    echo "PASS external images: protocols/catalogues, edit/generate payloads, constraints, storage, multipart cleanup, errors/no retries and safe result downloads.\n";
}
