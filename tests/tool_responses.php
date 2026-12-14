<?php
declare(strict_types=1);
namespace mara\core {
    class ToolSettings {
        public static bool $fail=false;
        public static function values(int $id): array {if(self::$fail)throw new \RuntimeException('DB unavailable');return ['test'=>['api_token'=>'fixture-secret']];}
        public static function definitions(): array {return [['name'=>'test','parameters'=>[['name'=>'api_token','secret'=>true]]]];}
    }
}
namespace {
    define('LANG',['CHAT_TOOL_RAW'=>'Raw','CHAT_TOOL_COPY'=>'Copy','CHAT_TOOL_RAW_NOTE'=>'Redacted']);
    require dirname(__DIR__).'/core/ToolResponses.php';
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    use mara\core\ToolResponses as R;
    R::begin();
    $original=['success'=>true,'result'=>['records'=>[['name'=>'<img src=x onerror=alert(1)>','value'=>null,'zero'=>0]],'api_token'=>'abc','echo'=>'fixture-secret','url'=>'https://x.test/?token=other&x=1','header'=>'Bearer abc123']];
    R::record('test',$original,1);
    $rows=R::current();$clean=json_decode($rows[0]['json'],true,512,JSON_THROW_ON_ERROR);
    check($clean['result']['records']===$original['result']['records'],'Raw values/nulls preserved');
    check($clean['result']['api_token']==='[REDACTED]'&&!str_contains($rows[0]['json'],'fixture-secret')&&!str_contains($rows[0]['json'],'abc123')&&!str_contains($rows[0]['json'],'token=other'),'Secrets redacted');
    check($original['result']['echo']==='fixture-secret','Original model payload unchanged');
    $html=R::render($rows);check(!str_contains($html,'<img')&&str_contains($html,'&lt;img')&&str_contains($html,'data-copy-tool-response'),'Escaped HTML and copy button');
    R::record('failed',['success'=>false,'error'=>'Not found'],1);check(count(R::current())===2&&R::current()[1]['attempt']===2,'All ordered attempts, including failure');
    R::record('big',['content'=>str_repeat('x',256001)],1);check(json_decode(R::current()[2]['json'],true)['omitted']===true,'Explicit size omission');
    mara\core\ToolSettings::$fail=true;R::record('secret',['echo'=>'fixture-secret'],1);check(!str_contains(R::current()[3]['json'],'fixture-secret'),'Secret lookup fails closed');
    R::begin();check(R::current()===[]&&R::render([])==='','No stale replies or empty panel');
    echo "PASS: exact values, secret redaction, unchanged model data, XSS escaping, ordered success/failure, explicit limits, fail closed, reset\n";
}
