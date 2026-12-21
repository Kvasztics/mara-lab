<?php
declare(strict_types=1);
namespace mara\core\provider {
    class TimingClock {public static array $ticks=[];}
    function hrtime(bool $asNumber=false): int {return array_shift(TimingClock::$ticks) ?? throw new \LogicException('Unexpected clock read.');}
}
namespace mara\core {
    class Template {
        public static array $last=[];
        public function __construct(private string $path,private array $data) {}
        public function fetch(): string {self::$last=$this->data;extract($this->data);ob_start();include $this->path;return ob_get_clean();}
    }
}
namespace {
    $root=dirname(__DIR__);
    define('DIR_TPL',$root.'/tpl');
    define('LANG',parse_ini_file($root.'/public/assets/languages/en.ini'));
    require $root.'/core/provider/ProviderInterface.php';
    require $root.'/core/provider/ProviderResponse.php';
    require $root.'/core/provider/OpenAICompatibleProvider.php';
    require $root.'/core/Chat.php';
    use mara\core\provider\TimingClock;
    use mara\core\provider\OpenAICompatibleProvider;
    use mara\core\Template;
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    $provider=new OpenAICompatibleProvider(['api_key'=>'dummy-test-key'],static function($method,$path,$payload,$onText):array{
        if($onText!==null){$onText('');$onText('Hi');$onText('!');}
        return ['choices'=>[['message'=>['content'=>'Hi!'],'finish_reason'=>'stop']],'usage'=>['prompt_tokens'=>10,'completion_tokens'=>20]];
    });
    $provider->prepare(['basemodel'=>'owner/model']);
    TimingClock::$ticks=[1000000000,3000000000,5000000000];$text='';
    $response=$provider->chat([],[],[],static function(string $chunk)use(&$text):void{$text.=$chunk;});
    check($text==='Hi!','Timing wrapper preserves streaming callback.');
    check($response->meta['api_elapsed_seconds']==4&&$response->meta['api_first_text_seconds']==2,'Monotonic total latency and first visible text measured separately.');
    $chat=(new ReflectionClass(\mara\core\Chat::class))->newInstanceWithoutConstructor();
    $model=['provider'=>'openai','basemodel'=>'owner/model','parameters'=>['num_ctx'=>4096]];
    $html=$chat->renderMetrics(['usage'=>$response->usage,'meta'=>$response->meta],$model);
    $metrics=Template::$last['metrics'];
    check($metrics['speed']==5&&$metrics['api_elapsed']==4&&$metrics['api_first_text']==2,'End-to-end throughput uses all API request time, including waiting.');
    check(str_contains($html,'API response time')&&str_contains($html,'Time to first text')&&str_contains($html,'Average throughput'),'Remote labels explain the measurement.');
    TimingClock::$ticks=[10000000000,15000000000];
    $plain=$provider->chat([]);
    $html=$chat->renderMetrics(['usage'=>$plain->usage,'meta'=>$plain->meta],$model);
    check($plain->meta['api_elapsed_seconds']==5&&$plain->meta['api_first_text_seconds']===null,'Non-streaming requests have total latency without invented TTFT.');
    check(!str_contains($html,'Time to first text'),'Missing first-text timing is omitted.');
    $chat->renderMetrics(['usage'=>[],'meta'=>$plain->meta],$model);
    check(Template::$last['metrics']['speed']===null,'Absent token usage is not reported as zero speed.');
    $html=$chat->renderMetrics(['usage'=>['completion_tokens'=>20],'meta'=>[]],$model);
    check(Template::$last['metrics']['speed']===null&&str_contains($html,'—'),'Old saved replies without timings show unknown values.');
    $chat->renderMetrics(['usage'=>['completion_tokens'=>20],'meta'=>['eval_duration'=>2000000000]],['provider'=>'llamacpp']);
    check(Template::$last['metrics']['generation']==2&&Template::$last['metrics']['speed']==10,'Local engine metrics stay unchanged.');
    foreach(['hu','en'] as $lang)check(count(array_filter(array_keys(parse_ini_file($root.'/public/assets/languages/'.$lang.'.ini')),fn($key)=>str_starts_with($key,'MODEL_API_')))===6,'Both languages define every new label.');
    echo "PASS OpenAI timings: monotonic total/first text, streaming/nonstreaming, end-to-end rate, unknown usage/history, local metrics and HU/EN.\n";
}
