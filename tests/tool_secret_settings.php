<?php
declare(strict_types=1);
namespace mara\database {
    class Database {
        public static array $rows=[];
        public static function getInstance(): self {return new self();}
        public function getConnection(): self {return $this;}
        public function prepare(string $sql): FakeStatement {return new FakeStatement($sql);}
    }
    class FakeStatement {
        private array $args=[];
        public function __construct(private string $sql) {}
        public function bind_param(string $types,&...$args): void {$this->args=&$args;}
        public function execute(): bool {
            if (str_starts_with($this->sql,'INSERT')) {
                [$model,$tool,$key,$value]=$this->args;Database::$rows[$model][$tool][$key]=$value;
            }
            return true;
        }
        public function get_result(): array {
            $out=[];foreach (Database::$rows[$this->args[0]] ?? [] as $tool=>$parameters) foreach ($parameters as $key=>$value) $out[]=['tool_name'=>$tool,'parameter_name'=>$key,'value'=>$value];return $out;
        }
        public function close(): void {}
    }
}
namespace {
    require dirname(__DIR__).'/core/ToolSettings.php';
    use mara\core\ToolSettings;
    function check(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
    $secret='PRIVATE-DUMMY-TOKEN-FOR-SETTINGS-TEST';
    ToolSettings::save(23,['trefle_lookup'=>['api_token'=>$secret,'limit'=>3]]);
    check(ToolSettings::config('trefle_lookup',['model_id'=>23])['api_token']===$secret,'Saved token reaches server-side config');
    $raw=ToolSettings::values(23);$editor=ToolSettings::forEditor($raw);
    check(!str_contains(json_encode($editor),$secret) && !isset($editor['values']['trefle_lookup']['api_token']),'Saved secret never enters editor JSON');
    check($editor['configured_secrets']['trefle_lookup']['api_token']===true,'Editor gets only saved-state indicator');
    check($raw['trefle_lookup']['api_token']===$secret,'Preparing editor data does not delete the server secret');
    ToolSettings::save(23,['trefle_lookup'=>['api_token'=>'','limit'=>4]]);
    check(ToolSettings::values(23)['trefle_lookup']['api_token']===$secret,'Empty field preserves existing token');
    ToolSettings::save(23,['trefle_lookup'=>['limit'=>5]]);
    check(ToolSettings::values(23)['trefle_lookup']['api_token']===$secret,'Omitted token also preserved');
    ToolSettings::save(23,['trefle_lookup'=>['api_token'=>null]]);
    check(ToolSettings::config('trefle_lookup',['model_id'=>23])['api_token']==='','Explicit deletion clears token without SQL migration');
    check(ToolSettings::forEditor(ToolSettings::values(23))['configured_secrets']['trefle_lookup']['api_token']===false,'Deleted token has no saved indicator');
    ToolSettings::save(23,['trefle_lookup'=>['api_token'=>' replacement-key ']]);
    check(ToolSettings::values(23)['trefle_lookup']['api_token']==='replacement-key','Replacement token saved and trimmed');
    check(ToolSettings::config('trefle_lookup',['model_id'=>24])['api_token']==='','Settings stay scoped to the selected model');
    try {ToolSettings::validate(['trefle_lookup'=>['api_token'=>"bad\nkey"]]);throw new LogicException('Expected validation failure');}
    catch (InvalidArgumentException $e) {check(!str_contains($e->getMessage(),"bad\nkey"),'Validation never echoes secret');}
    ToolSettings::save(23,['mcp_connect'=>['api_token'=>'MCP-PRIVATE-FIXTURE','url'=>'http://127.0.0.1:8091/mcp']]);
    check(ToolSettings::config('mcp_connect',['model_id'=>23])['api_token']==='MCP-PRIVATE-FIXTURE','MCP key reaches server-side config');
    check(!str_contains(json_encode(ToolSettings::forEditor(ToolSettings::values(23))),'MCP-PRIVATE-FIXTURE'),'MCP key does not enter editor JSON');
    echo "PASS: real ToolSettings save/config/editor with fake SQL transport, secret keep/replace/delete and model scope\n";
}
