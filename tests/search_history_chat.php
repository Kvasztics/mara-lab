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
                self::$searches++;$files=[];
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
    require dirname(__DIR__).'/core/ToolResponses.php';require dirname(__DIR__).'/core/ToolFeedback.php';
    require dirname(__DIR__).'/core/integration/ActiveUserContext.php';require dirname(__DIR__).'/core/Chat.php';
    class TestSearchChat extends \mara\core\Chat {
        public function renderRating(?array $rating): string {return '';}
        public function renderMetrics(array $metrics,array $model): string {return '';}
    }
    function check(bool $ok,string $why): void {if (!$ok) throw new \RuntimeException($why);}
    $_SESSION=['chat_id'=>42,'model_id'=>7];
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([
        ['search_file',['query'=>'water']],
        function ($messages) {
            $tool=json_decode(end($messages)['content'],true);$search=$tool['result']['search_id'];
            return ['show_results',['search_id'=>$search,'index'=>1]];
        },null]);
    check((new TestSearchChat())->send(['message'=>'Search and show one'])['success']===true,'Initial request succeeds');
    $runtimeSystem=$GLOBALS['provider']->requests[0][0];
    check($runtimeSystem['role']==='system' && str_contains($runtimeSystem['content'],'"user_id":7') && str_contains($runtimeSystem['content'],'"preferred_name":"Tamás"'),'Actual provider receives the signed-in identity in the preserved first system message');
    check(\mara\database\mChat::$rows[0]['content']==='Assistant instructions','Runtime identity does not rewrite the saved system prompt');
    $first=\mara\database\mChat::$saved[0];$search=$first['search_state']['searches'][0]['search_id'];
    check(count($first['shown_results'])===1 && count($first['search_state']['shown_ids'])===1,'Actual chat persists full list plus only selected card');
    $firstId=$first['shown_results'][0]['result_id'];
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([
        function ($messages) use($search) {
            check(str_contains($messages[0]['content'],$search),'Restored search survives rolling context trim');
            check(str_contains($messages[0]['content'],'"shown":true'),'Model gets shown status');
            return ['show_results',['next_unshown'=>true]];
        },null]);
    check((new TestSearchChat())->send(['message'=>'Show another'])['success']===true,'Follow-up succeeds');
    $second=\mara\database\mChat::$saved[1];
    check($second['shown_results'][0]['result_id']!==$firstId && count($second['search_state']['shown_ids'])===2,'Follow-up advances instead of repeating');
    check(\mara\core\ToolRunner::$searches===1,'No repeated network search across turns');
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([['show_results',['search_id'=>$search,'index'=>2]],null]);
    check((new TestSearchChat())->send(['message'=>'Show original second'])['success']===true,'Original-rank follow-up succeeds');
    check(\mara\database\mChat::$saved[2]['shown_results'][0]['result_id']===$second['shown_results'][0]['result_id'],'Explicit original rank stable');
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([['show_results',['next_unshown'=>true,'count'=>20]],null]);
    check((new TestSearchChat())->send(['message'=>'Show the rest'])['success']===true,'Remaining results');
    check(count(\mara\database\mChat::$saved[3]['shown_results'])===1,'Only remaining result displayed');
    $GLOBALS['provider']=new \mara\core\provider\FakeProvider([['show_results',['next_unshown'=>true]],null]);
    check((new TestSearchChat())->send(['message'=>'Anything else?'])['success']===true,'Exhausted list still normal reply');
    check(\mara\database\mChat::$saved[4]['shown_results']===[],'Exhaustion creates no duplicate card');
    check(!isset(\mara\database\mChat::$saved[4]['search_state']),'Unchanged state not redundantly persisted');
    check(\mara\core\ToolRunner::$searches===1,'All five turns used only one search');
    echo "PASS: actual Chat loop, metrics save/restore, rolling context, five follow-up turns, original rank, unseen selection and exhaustion with one search\n";
}
