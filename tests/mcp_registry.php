<?php
declare(strict_types=1);
namespace mara\core {
 class App {public static function get(string $key,mixed $default=null): mixed{return $default;}}
 class ToolSettings {public static int $calls=0;public static function config(string $name,array $context): array{self::$calls++;return $context;}}
 class ToolFeedback {public static array $errors=[];public static function record(string $tool,string $message): void{self::$errors[]=[$tool,$message];}}
 class McpClient {
  public static bool $fail=false;public function __construct(private array $config){}
  public function catalog(): array{if(self::$fail)throw new \RuntimeException('Fixture unavailable');return ['tools'=>[['name'=>'stacon_catalog','description'=>'Read','inputSchemaJson'=>'{"type":"object","properties":{}}']]];}
  public function aliasFor(string $name): string{return 'mcp_fixture_'.$name;}
  public function call(string $name,array $args): array{return ['tool'=>$name,'model_id'=>$this->config['model_id']];}
  public static function fail(string $code): never{throw new \RuntimeException($code);}
 }
}
namespace {
 require dirname(__DIR__).'/core/tools/ToolInterface.php';
 require dirname(__DIR__).'/core/tools/ToolRegistry.php';
 require dirname(__DIR__).'/core/tools/McpRemoteTool.php';
 require dirname(__DIR__).'/core/Tools.php';
 function check(bool $ok,string $why): void{if(!$ok)throw new \RuntimeException($why);}
 $tools=new \mara\core\Tools();
 check($tools->get([])===[]&&\mara\core\ToolSettings::$calls===0,'Disabled MCP never connects');
 $definitions=$tools->get(['mcp_connect'],['model_id'=>7]);
 check(array_column(array_column($definitions,'function'),'name')===['mcp_connect','mcp_fixture_stacon_catalog'],'Discovered tools become normal provider functions');
 $remote=$tools->registry()->get('mcp_fixture_stacon_catalog');check($remote->execute([],['model_id'=>7])['model_id']===7,'Registered function is executable and model scoped');
 try{$remote->execute([],['model_id'=>8]);throw new \LogicException('Scope bypass');}catch(\RuntimeException $error){check($error->getMessage()==='mcp_not_allowed','Scope blocked');}
 \mara\core\McpClient::$fail=true;$definitions=$tools->get(['mcp_connect'],['model_id'=>8]);
 check(count($definitions)===1&&$definitions[0]['function']['name']==='mcp_connect','Discovery failure does not expose stale cached tools');
 check(\mara\core\ToolFeedback::$errors[0]===['mcp_connect','Fixture unavailable'],'Connection failure goes to visible feedback');
 echo "PASS: actual Tools registry discovery, executable model-scoped functions, disabled connection, failure feedback and no stale exposure\n";
}
