<?php
declare(strict_types=1);
// Exercise actual Chat orchestration across requests with fake model/database/tool transport only.
namespace mara\database {
    class mChat {
        public static array $rows=[['id'=>1,'role'=>'system','content'=>'Assistant instructions']];
        public static array $saved=[];
        public function getChat(int $id): ?array {return ['id'=>$id,'model_id'=>7];}
        public function saveMessage(int $chat,string $role,string $text,array $data=[]): int {
            $id=count(self::$rows)+1;self::$rows[]=['id'=>$id,'role'=>$role,'content'=>$text];return $id;
        }
        public function unansweredTurn(int $chat,int $model,int $id): ?array {return ['user'=>end(self::$rows),'history'=>self::$rows,'latest'=>true];}
        public function getContextState(int $id): array {return ['context_trimmed'=>true];}
        public function saveAssistantTurn(int $chat,int $model,array $turn,string $content,array $data,?array $rating,int $tokens,bool $trimmed): int {
            $id=count(self::$rows)+1;self::$saved[]=$data['metrics'];
            self::$rows[]=['id'=>$id,'role'=>'assistant','content'=>$content,'metrics'=>json_encode($data['metrics'],JSON_THROW_ON_ERROR)];return $id;
        }
        public function getHumanChatNames(int $id): array {return [];}
    }
}
namespace mara\core {
    class User {public static function id(): int {return 7;}public static function name(): string {return 'Tamás';}}
    class App {
        public static function get(string $key,mixed $default=null): mixed {
            return $key==='model' ? ['id'=>7,'provider'=>'fake','parameters'=>['num_ctx'=>4096,'context_limit'=>75,
                'capabilities'=>['tools'=>true],'builtin_tools'=>['search_file']]] : $default;
        }
    }
    class Models {} class Rag {}
    class Memgine {public static function enabled(): bool {return false;}}
    class Template {public function __construct(...$args) {} public function fetch(): string {return '<div>card</div>';}}
    class Status {public static function clear(): void {}}
    class Tools {
        public function registry(): object {return $GLOBALS['registry'];}
        public function get(array $names): array {return $GLOBALS['registry']->definitions(['search_file','show_results']);}
    }
    class ToolRunner {
        public static int $searches=0;
        public function __construct(private object $registry) {}
        public function run(string $name,array $args,array $context): array {
            if ($name==='search_file') {
                self::$searches++;if (($args['query'] ?? '')==='fail') return ['success'=>false,'tool'=>$name,'error'=>'webpage content is not HTML: application/json'];$files=[];
                for ($i=1;$i<=3;$i++) $files[]=['id'=>str_repeat((string)$i,32),'name'=>'Document '.$i,'description'=>'water document'];
                return ['success'=>true,'tool'=>$name,'result'=>['files'=>$files]];
            }
            try {return ['success'=>true,'tool'=>$name,'result'=>$this->registry->get($name)->execute($args,$context)];}
            catch (\Throwable $e) {return ['success'=>false,'tool'=>$name,'error'=>$e->getMessage()];}
        }
        public function log(...$args): void {}
    }
}
namespace mara\core\integration {class CharacterCardContext {public static function runtimeSystem(string $text,array $model): string {return $text;}}}
namespace mara\core\voice {class VoiceText {public static function clean(string $text): string {return $text;}}}
namespace mara\core\provider {
    class ProviderManager {
        public function activate(array $model): bool {return true;}
        public function getProvider(string $name): object {return $GLOBALS['provider'];}
    }
    class FakeProvider {
        public array $requests=[];
        public function __construct(private array $actions) {}
        public function chat(array $messages,array $options,array $tools,?\Closure $onText=null): object {
            $this->requests[]=$messages;$action=array_shift($this->actions);$calls=[];
            if (is_callable($action)) $action=$action($messages);
            if (is_array($action)) $calls[]=['id'=>'call_'.count($this->requests),'function'=>['name'=>$action[0],'arguments'=>json_encode($action[1],JSON_THROW_ON_ERROR)]];
            return (object)['content'=>$calls?'':'Done.','toolCalls'=>$calls,'usage'=>[],'meta'=>[]];
        }
    }
}
namespace {
    define('DIR_TPL','/unused');define('LANG',['CHAT_TURN_ERROR'=>'Turn error','CHAT_TURN_NO_REPLY'=>'No reply','STATUS_SHOWRESULTS'=>'Show','CHAT_TOOL_RAW'=>'Raw','CHAT_TOOL_RAW_NOTE'=>'Actual tool responses','CHAT_TOOL_COPY'=>'Copy']);
    require dirname(__DIR__).'/core/SearchResults.php';require dirname(__DIR__).'/core/SearchHistory.php';
    require dirname(__DIR__).'/core/tools/ToolInterface.php';require dirname(__DIR__).'/core/tools/ToolRegistry.php';
    $GLOBALS['registry']=new \mara\core\tools\ToolRegistry();
    $GLOBALS['registry']->register(require dirname(__DIR__).'/core/tools/ShowResults.tool.php');
    // Definition-only stand-in; the transport runner above returns controlled search data.
    $GLOBALS['registry']->register(new class implements \mara\core\tools\ToolInterface {
        public function name(): string {return 'search_file';}public function status(): string {return 'search';}
        public function definition(): array {return ['type'=>'function','function'=>['name'=>'search_file']];}
        public function execute(array $args,array $context=[]): mixed {return [];}
    });
    require dirname(__DIR__).'/core/ToolResponses.php';
    require dirname(__DIR__).'/core/ToolFeedback.php';
    require dirname(__DIR__).'/core/integration/ActiveUserContext.php';require dirname(__DIR__).'/core/Chat.php';
    class TestSearchChat extends \mara\core\Chat {
        public function renderRating(?array $rating): string {return '';}
        public function renderMetrics(array $metrics,array $model): string {return '';}
    }
    function check(bool $ok,string $why): void {if (!$ok) throw new \RuntimeException($why);}
    $_SESSION=['chat_id'=>42,'model_id'=>7];
    session_id('feedback-test-'.bin2hex(random_bytes(6)));
    \mara\core\ToolFeedback::begin('unit_a');
    \mara\core\ToolFeedback::record('one','first');
    \mara\core\ToolFeedback::record('two','second');
    check(\mara\core\ToolFeedback::snapshot()===\mara\core\ToolFeedback::current(),'Polling sees ordered errors');
    $ownSession=session_id();session_id($ownSession.'other');
    check(\mara\core\ToolFeedback::snapshot()['errors']===[],'Other session cannot see errors');session_id($ownSession);
    \mara\core\ToolFeedback::begin('unit_b');
    check(\mara\core\ToolFeedback::snapshot()['errors']===[],'New request clears earlier errors');
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([
        ['search_file',['query'=>'fail']],['search_file',['query'=>'water']],null]);
    $result=(new TestSearchChat())->send(['message'=>'Retry after failure','tool_error_token'=>'request_a']);
    check($result['success']===true,'Successful retry completes normally');
    check(count($result['tool_errors'])===1 && $result['tool_errors'][0]['tool']==='search_file','Failure survives successful retry');
    check(\mara\database\mChat::$saved[0]['tool_errors']===$result['tool_errors'],'Metrics preserve errors');
    check(\mara\core\ToolFeedback::snapshot()['token']==='request_a','Polling snapshot belongs to request');
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([
        ['search_file',['query'=>'fail']],['search_file',['query'=>'fail']],null]);
    $result=(new TestSearchChat())->send(['message'=>'Two failures','tool_error_token'=>'request_b']);
    check(count($result['tool_errors'])===2,'Every repeated failure is retained');
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([
        ['not_allowed',['query'=>'test']],null]);
    $result=(new TestSearchChat())->send(['message'=>'Unauthorized tool']);
    check(count($result['tool_errors'])===1 && $result['tool_errors'][0]['tool']==='not_allowed','Tool rejection appears');
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([
        ['search_file',[]],null]);
    $result=(new TestSearchChat())->send(['message'=>'Malformed call']);
    check(count($result['tool_errors'])===1 && str_contains($result['tool_errors'][0]['error'],'Malformed'),'Malformed call appears');
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([null]);
    $result=(new TestSearchChat())->send(['message'=>'No tools']);
    check($result['tool_errors']===[],'New clean turn has no stale errors');
    @unlink(sys_get_temp_dir().'/mara_tool_errors_'.hash('sha256',session_id()));
    echo "PASS: actual Chat loop, retry recovery, repeated failures, rejected and malformed calls, saved metrics, polling and session isolation\n";
}
