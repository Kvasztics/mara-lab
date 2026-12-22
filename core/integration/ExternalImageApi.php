<?php
declare(strict_types=1);
namespace mara\core\integration;

/** OpenAI image transport with an explicit Venice native profile. No automatic paid retries. */
final class ExternalImageApi
{
    private array $config;
    private $transport;
    private array $catalogues=[];
    public function __construct(array $config, ?callable $transport=null)
    {
        $this->config=ExternalImageSettings::validate($config);
        $this->transport=$transport;
    }

    /** Standard /models has no standard image capability flag. Unknown IDs remain manual. */
    public function models(string $mode): array
    {
        $edit=$mode==='img2img';
        if(isset($this->catalogues[$mode]))return $this->catalogues[$mode];
        $path='/models'.($this->config['profile']==='venice'?($edit?'?type=inpaint':'?type=image'):'');
        $result=$this->http('GET',$path);
        $data=$this->json($result);
        if(!is_array($data['data']??null))throw new ExternalImageException('RESPONSE');
        $models=[];
        foreach($data['data'] as $row){
            if(!is_array($row)||!self::validModel($row['id']??null))continue;
            $type=$row['type']??$row['model_type']??null;
            if($this->config['profile']==='openai' && !in_array($type,$edit?['inpaint','image-edit']:['image','image-generation'],true))continue;
            if($this->config['profile']==='venice' && is_string($type) && $type!==($edit?'inpaint':'image'))continue;
            $constraints=is_array($row['model_spec']['constraints']??null)?$row['model_spec']['constraints']:[];
            $caps=is_array($row['model_spec']['capabilities']??null)?$row['model_spec']['capabilities']:[];
            $info=[];
            foreach(['aspectRatios','aspect_ratios','resolutions','qualities','sizes','formats'] as $field){
                $list=$constraints[$field]??null;
                if(is_array($list))$info[$field]=self::stringOptions($list);
            }
            foreach(['promptCharacterLimit','supportsTransparentBackground','supportsSteps','supportsCfgScale','supportsSeed','supportsNegativePrompt'] as $field){
                $value=$constraints[$field]??$caps[$field]??null;
                if(($field==='promptCharacterLimit'&&is_int($value)&&$value>0&&$value<=32768)||($field!=='promptCharacterLimit'&&is_bool($value)))$info[$field]=$value;
            }
            // Some catalogues wrap a field's permitted values in an enum/options object.
            foreach(['width','height','steps','cfg_scale','seed','negative_prompt'] as $field){
                if(is_array($constraints[$field]??null))$info[$field]=array_intersect_key($constraints[$field],array_flip(['min','max','minimum','maximum','default']));
            }
            $models[$row['id']]=$info;
        }
        ksort($models,SORT_NATURAL|SORT_FLAG_CASE);
        return $this->catalogues[$mode]=$models;
    }

    private static function stringOptions(array $values): array
    {
        $values=$values['enum']??$values['options']??$values;
        if (!is_array($values)) return [];
        return array_values(array_unique(array_filter($values,static fn($value)=>is_string($value)&&strlen($value)<=100)));
    }
    private static function validModel(mixed $id): bool
    {
        return is_string($id)&&trim($id)!==''&&strlen($id)<=256&&!preg_match('/[\x00-\x1f\x7f]/',$id);
    }

    /** One explicit request generates one image; browser batches are deliberate sequential requests. */
    public function buildRequest(array $data,array $info=[]): array
    {
        $model=$data['model']??null;$prompt=$data['prompt']??null;$mode=$data['mode']??'txt2img';
        if(!self::validModel($model)||!is_string($prompt)||trim($prompt)===''||strlen($prompt)>80000||
            !in_array($mode,['txt2img','img2img'],true)||($data['image_count']??1)!==1 ||
            isset($data['mask'])||isset($data['reference_images']))throw new ExternalImageException('PARAMS',400);
        $limit=$info['promptCharacterLimit']??($this->config['profile']==='venice'&&$mode==='txt2img'?7500:20000);
        if(mb_strlen($prompt)>$limit)throw new ExternalImageException('PARAMS',400);
        $native=$this->config['profile']==='venice';$edit=$mode==='img2img';
        $payload=['model'=>trim($model),'prompt'=>trim($prompt)];
        $format=$data['api_format']??'';$quality=$data['api_quality']??'';$resolution=$data['api_resolution']??'';
        if(!in_array($format,['','png','jpeg','webp'],true)||!in_array($quality,['','auto','low','medium','high','standard','hd'],true)||!in_array($resolution,['','1K','2K','4K'],true))throw new ExternalImageException('PARAMS',400);
        if($native){
            $sizing=$data['api_sizing']??'auto';
            if(!in_array($sizing,['auto','ratio','pixels'],true))throw new ExternalImageException('PARAMS',400);
            if($sizing==='ratio'){
                $ratio=$data['api_ratio']??'';
                if(!is_string($ratio)||!preg_match('/^[1-9][0-9]?:[1-9][0-9]?$/D',$ratio))throw new ExternalImageException('PARAMS',400);
                $allowed=$info['aspectRatios']??$info['aspect_ratios']??[];
                if($allowed!==[]&&!in_array($ratio,$allowed,true))throw new ExternalImageException('PARAMS',400);
                $payload['aspect_ratio']=$ratio;
            }elseif($sizing==='pixels'){
                if($edit)throw new ExternalImageException('PARAMS',400);
                foreach(['width','height'] as $key){
                    if(!is_int($data[$key]??null)||$data[$key]<256||$data[$key]>4096)throw new ExternalImageException('PARAMS',400);
                    $payload[$key]=$data[$key];
                }
                // Avoid sending incompatible pixel dimensions to aspect-ratio models.
                if(($info['aspectRatios']??$info['aspect_ratios']??[])!==[])throw new ExternalImageException('PARAMS',400);
            }
            if($resolution!==''){
                if(isset($info['resolutions'])&&!in_array($resolution,$info['resolutions'],true))throw new ExternalImageException('PARAMS',400);
                $payload['resolution']=$resolution;
            }
            if($quality!==''){
                if($edit||!in_array($quality,$info['qualities']??[],true))throw new ExternalImageException('PARAMS',400);
                $payload['quality']=$quality;
            }
            if($format!=='')$payload[$edit?'output_format':'format']=$format;
            $safe=$data['api_safe_mode']??'';
            if(!in_array($safe,['','on','off'],true))throw new ExternalImageException('PARAMS',400);
            if($safe!=='')$payload['safe_mode']=$safe==='on';
            if(($data['api_advanced']??false)===true){
                if($edit)throw new ExternalImageException('PARAMS',400);
                foreach(['steps'=>[1,150],'cfg_scale'=>[0.1,20],'seed'=>[-1,999999999]] as $key=>[$min,$max]){
                    $value=$data[$key]??null;
                    if(!is_numeric($value)||!is_finite((float)$value)||$value<$min||$value>$max)throw new ExternalImageException('PARAMS',400);
                    if(($info['supports'.match($key){'steps'=>'Steps','cfg_scale'=>'CfgScale','seed'=>'Seed'}]??null)===false)continue;
                    if($key==='seed'&&$value===-1)continue;
                    $payload[$key]=$key==='cfg_scale'?(float)$value:(int)$value;
                }
                $negative=$data['negative_prompt']??'';
                if(!is_string($negative)||mb_strlen($negative)>7500)throw new ExternalImageException('PARAMS',400);
                if($negative!==''&&($info['supportsNegativePrompt']??null)!==false)$payload['negative_prompt']=$negative;
            }
        }else{
            $size=$data['api_size']??'auto';
            if(!is_string($size)||($size!=='auto'&&(!preg_match('/^([1-9][0-9]{2,3})x([1-9][0-9]{2,3})$/D',$size,$m)||max((int)$m[1],(int)$m[2])>4096)))throw new ExternalImageException('PARAMS',400);
            if($size!=='auto')$payload['size']=$size;
            $payload['n']=1;
            if($quality!=='')$payload['quality']=$quality;
            if($format!=='')$payload['output_format']=$format;
        }
        $files=[];
        if($edit){
            $input=$data['init_image']??null;
            if(!is_string($input)||$input==='')throw new ExternalImageException('PARAMS',400);
            $encoded=ImageInput::normalize($input);
            if($native)$payload['image']=$encoded;
            else $files['image']=$encoded;
        }
        return ['path'=>$native?($edit?'/image/edit':'/image/generate'):($edit?'/images/edits':'/images/generations'),'payload'=>$payload,'files'=>$files];
    }

    public function generate(array $data,string $directory,string $publicPath,int $userId,string $jobId): array
    {
        if($userId<=0||!preg_match('/^[a-f0-9]{32}$/D',$jobId))throw new ExternalImageException('PARAMS',400);
        $mode=$data['mode']??'txt2img';
        if(!in_array($mode,['txt2img','img2img'],true))throw new ExternalImageException('PARAMS',400);
        $this->ensureStorage($directory);
        $info=[];
        if($this->config['profile']==='venice'){
            $models=$this->models($mode);
            if(!array_key_exists($data['model']??'', $models))throw new ExternalImageException('MODEL',400);
            $info=$models[$data['model']];
        }
        $request=$this->buildRequest($data,$info);
        $job=new ImageJob($this->config['url'].'/external-images',$userId,$jobId);
        @set_time_limit($this->config['timeout']+30);
        $response=$this->http('POST',$request['path'],$request['payload'],$request['files']);
        if(str_starts_with(strtolower($response['type']??''),'image/') || str_starts_with($response['body'],"\x89PNG\r\n\x1a\n") || str_starts_with($response['body'],"\xff\xd8\xff") || (str_starts_with($response['body'],'RIFF')&&substr($response['body'],8,4)==='WEBP')){
            $bytes=$response['body'];
        }else{
            $json=$this->json($response);
            if(($json['content_policy_violation_count']??0)>0)throw new ExternalImageException('POLICY',422);
            $value=$this->config['profile']==='venice'?($json['images'][0]??null):($json['data'][0]['b64_json']??null);
            if(is_string($value)){
                if(str_starts_with($value,'data:image/'))$value=substr($value,strpos($value,',')+1);
                $bytes=base64_decode($value,true);
                if($bytes===false)throw new ExternalImageException('RESPONSE');
            }elseif($this->config['profile']==='openai'&&is_string($json['data'][0]['url']??null)){
                $bytes=$this->downloadImage($json['data'][0]['url']);
            }else throw new ExternalImageException('RESPONSE');
        }
        return ['prompt'=>trim($data['prompt'])]+$this->saveImage($bytes,$directory,$publicPath);
    }

    private function ensureStorage(string $directory): void
    {
        if(is_link($directory)||(!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory))||!is_writable($directory))throw new ExternalImageException('STORAGE',500);
    }

    private function saveImage(string $bytes,string $directory,string $publicPath): array
    {
        if(strlen($bytes)>16*1024*1024)throw new ExternalImageException('LIMIT');
        $info=@getimagesizefromstring($bytes);
        $extension=match($info['mime']??''){'image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp',default=>throw new ExternalImageException('RESPONSE')};
        if($info[0]>8192||$info[1]>8192||$info[0]*$info[1]>32000000)throw new ExternalImageException('LIMIT');
        $this->ensureStorage($directory);
        $name='gen_'.date('Ymd_His').'_'.bin2hex(random_bytes(8)).'.'.$extension;
        $path=rtrim($directory,'/').'/'.$name;
        if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)){@unlink($path);throw new ExternalImageException('STORAGE',500);}
        $image=rtrim(DIR_HOST,'/').'/'.trim($publicPath,'/').'/'.$name;
        return ['image'=>$image,'images'=>[$image],'seed'=>null];
    }
    private function json(array $response): array
    {
        try{$json=json_decode($response['body'],true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new ExternalImageException('RESPONSE');}
        if(!is_array($json)||isset($json['error']))throw new ExternalImageException('RESPONSE');
        return $json;
    }

    private function http(string $method,string $path,?array $payload=null,array $files=[]): array
    {
        if($this->config['api_key']===''&&parse_url($this->config['url'],PHP_URL_SCHEME)==='https')throw new ExternalImageException('AUTH',401);
        if($this->transport!==null)return ($this->transport)($method,$path,$payload,$files);
        $headers=['Accept: application/json, image/png, image/jpeg, image/webp'];
        if($this->config['api_key']!=='')$headers[]='Authorization: Bearer '.$this->config['api_key'];
        $body='';$overflow=false;$temporary=[];$fields=$payload;
        try{
            if($files!==[]){
                $private=DIR_ROOT.'/var/tmp';
                if(is_link($private)||(!is_dir($private)&&!mkdir($private,0700,true)&&!is_dir($private)))throw new ExternalImageException('STORAGE',500);
                foreach($files as $key=>$encoded){
                    $bytes=base64_decode($encoded,true);$info=getimagesizefromstring($bytes);
                    $temp=tempnam($private,'image-api-');if($temp===false)throw new ExternalImageException('STORAGE',500);
                    $temporary[]=$temp;chmod($temp,0600);
                    if(file_put_contents($temp,$bytes,LOCK_EX)!==strlen($bytes))throw new ExternalImageException('STORAGE',500);
                    $fields[$key]=new \CURLFile($temp,$info['mime'],'input.'.match($info['mime']){'image/jpeg'=>'jpg','image/webp'=>'webp',default=>'png'});
                }
                foreach($fields as &$value)if(!($value instanceof \CURLFile))$value=(string)$value;unset($value);
            }elseif($payload!==null){$headers[]='Content-Type: application/json';$fields=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
            $ch=curl_init($this->config['url'].$path);if(!$ch)throw new ExternalImageException('CONNECTION');
            try{
                $options=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>$method==='GET'?30:$this->config['timeout'],CURLOPT_HTTPHEADER=>$headers,
                    CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$body,&$overflow):int{if(strlen($body)+strlen($chunk)>24*1024*1024){$overflow=true;return 0;}$body.=$chunk;return strlen($chunk);}];
                if($fields!==null)$options[CURLOPT_POSTFIELDS]=$fields;
                curl_setopt_array($ch,$options);$ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
                if($overflow)throw new ExternalImageException('LIMIT');
                if($ok===false)throw new ExternalImageException(curl_errno($ch)===CURLE_OPERATION_TIMEDOUT?'TIMEOUT':'CONNECTION');
                if($status<200||$status>=300)throw new ExternalImageException(match($status){401,403=>'AUTH',402=>'BALANCE',404=>'MODEL',422=>'POLICY',429=>'RATE',400=>'PARAMS',default=>'HTTP'},$status>=400&&$status<=599?$status:502);
                return ['body'=>$body,'type'=>$type];
            }finally{curl_close($ch);}
        }finally{foreach($temporary as $file)@unlink($file);}
    }

    /** Fetch an API-returned URL without credentials; pin a validated public IPv4 address. */
    private function downloadImage(string $url): string
    {
        $p=parse_url($url);$host=$p['host']??'';
        if(strlen($url)>8192||!filter_var($url,FILTER_VALIDATE_URL)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||($p['port']??443)!==443||str_contains($url,'\\')||!preg_match('/\A(?=.{1,253}\z)[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z][a-z0-9-]*\z/i',$host))throw new ExternalImageException('DOWNLOAD');
        $addresses=gethostbynamel($host)?:[];if($addresses===[])throw new ExternalImageException('DOWNLOAD');
        foreach($addresses as $address)if(!filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)||(int)explode('.',$address)[0]>=224)throw new ExternalImageException('DOWNLOAD');
        $body='';$ch=curl_init($url);if(!$ch)throw new ExternalImageException('DOWNLOAD');
        try{
            curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_RESOLVE=>[$host.':443:'.$addresses[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>60,CURLOPT_HTTPHEADER=>['Accept: image/png, image/jpeg, image/webp'],CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$body):int{if(strlen($body)+strlen($chunk)>16*1024*1024)return 0;$body.=$chunk;return strlen($chunk);}]);
            $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            if($ok===false||$status<200||$status>=300)throw new ExternalImageException('DOWNLOAD');
            return $body;
        }finally{curl_close($ch);}
    }
}
