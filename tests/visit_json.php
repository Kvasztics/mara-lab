<?php
declare(strict_types=1);
namespace mara\core {
    class ToolSettings {public static function config(string $name,array $context): array {return ['max_length'=>$GLOBALS['limit'] ?? 15000];}}
}
namespace mara\core\tools {
    // Controlled transport: the real execute() chooses MIME/HTTP branches and parses the response.
    function curl_init(string $url): object {return (object)['url'=>$url];}
    function curl_setopt_array(object $handle,array $options): bool {return true;}
    function curl_exec(object $handle): string|false {return $GLOBALS['body'];}
    function curl_getinfo(object $handle,int $key): mixed {return $key===CURLINFO_HTTP_CODE ? ($GLOBALS['http'] ?? 200) : $GLOBALS['mime'];}
    function curl_error(object $handle): string {return 'transport failed';}
    function curl_close(object $handle): void {}
}
namespace {
    require dirname(__DIR__).'/core/tools/ToolInterface.php';
    $tool=require dirname(__DIR__).'/core/tools/VisitWebpage.tool.php';
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    function read(string $body,string $mime='application/json',int $limit=15000,int $http=200): array {
        $GLOBALS['body']=$body;$GLOBALS['mime']=$mime;$GLOBALS['limit']=$limit;$GLOBALS['http']=$http;
        return $GLOBALS['tool']->execute(['url'=>'https://example.test/api?date=01/10/2026&country=HU']);
    }
    function reject(callable $fn,string $message): void {
        try {$fn();}catch(RuntimeException $e){check(str_contains($e->getMessage(),$message),'Expected error '.$message.', got '.$e->getMessage());return;}
        throw new RuntimeException('Expected failure: '.$message);
    }
    $raw='[{"price":"€235,86","unit":"TONNES","productName":"Feed maize","id":1234567890123456789012345,"exact":1.2300}]';
    foreach(['application/json','Application/JSON; charset=UTF-8','application/vnd.api+json','application/ld+json','text/json'] as $mime) {
        $r=read($raw,$mime);check($r['content']===$raw,'Original number/price representation preserved');
        check($r['format']==='json' && $r['truncated']===false && $r['total_items']===1,'JSON metadata');
        check($r['url']==='https://example.test/api?date=01/10/2026&country=HU','Exact URL retained');
    }
    foreach(['{"rows":[1,2]}','null','false','123','"text"'] as $body)check(read($body)['total_items']===null,'Non-array is not miscounted as rows');
    check(read('[]')['total_items']===0,'Empty result array is valid');
    check(read("\xEF\xBB\xBF".$raw)['content']===$raw,'UTF-8 BOM accepted');
    $long=json_encode(array_fill(0,200,['text'=>str_repeat('ő',30)]),JSON_UNESCAPED_UNICODE);
    $r=read($long,'application/json',1000);check($r['truncated']===true && $r['total_items']===200,'Truncated response reports total source items');
    check(str_contains($r['content'],'partial response') && mb_check_encoding($r['content'],'UTF-8'),'Truncation marked and UTF-8 safe');
    reject(fn()=>read('{broken}'),'JSON is invalid');
    reject(fn()=>read('null'.str_repeat(' ',2*1024*1024)),'exceeds 2 MiB');
    reject(fn()=>read('%PDF','application/pdf'),'expected HTML or JSON');
    reject(fn()=>read($raw,'application/json',15000,403),'HTTP error: 403');
    $html='<html><head><title>Page title</title><script>evil()</script></head><body><p>Useful data</p></body></html>';
    foreach(['text/html; charset=UTF-8','application/xhtml+xml',''] as $mime) {
        $r=read($html,$mime);check($r['title']==='Page title' && str_contains($r['content'],'Useful data') && !str_contains($r['content'],'evil()'),'HTML parsing unchanged');
        check($r['format']==='html' && $r['truncated']===false,'HTML metadata');
    }
    echo "PASS: execute MIME routing, JSON arrays/objects/scalars, original numbers and prices, vendor JSON, UTF-8, BOM, limits, HTTP errors and HTML regression\n";
}
