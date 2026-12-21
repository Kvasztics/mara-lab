<?php
declare(strict_types=1);
namespace {
    class SettingsResult extends mysqli_result {
        private int $index=0;
        public function __construct(private array $rows) {}
        public function fetch_assoc(): array|null|false {return $this->rows[$this->index++]??null;}
        public function fetch_all(int $mode=MYSQLI_NUM): array {return $this->rows;}
    }
    class SettingsStatement extends mysqli_stmt {
        private array $args=[];
        public function __construct(private string $sql) {}
        public function bind_param(string $types,mixed &...$vars): bool {
            $this->args=[];foreach($vars as &$value)$this->args[]=&$value;return true;
        }
        public function execute(?array $params=null): bool {
            if(str_starts_with($this->sql,'INSERT')) {[$type,$key,$value]=$this->args;SettingsConnection::$rows[$type][$key]=$value;}
            if(str_starts_with($this->sql,'UPDATE')) {[$value,$type,$key]=$this->args;SettingsConnection::$rows[$type][$key]=$value;}
            return true;
        }
        public function get_result(): mysqli_result|false {
            $rows=[];foreach(SettingsConnection::$rows[$this->args[0]]??[] as $key=>$value)$rows[]=['datakey'=>$key,'datavalue'=>$value];return new SettingsResult($rows);
        }
        // mysqli's return type changed from bool to true in PHP 8.5; let the inherited tentative type apply.
        #[ReturnTypeWillChange] public function close() {return true;}
    }
    class SettingsConnection extends mysqli {
        public static array $rows=[];
        private array $snapshot=[];
        public function __construct() {}
        public function prepare(string $query): mysqli_stmt|false {return new SettingsStatement($query);}
        public function execute_query(string $query,?array $params=null): mysqli_result|bool {
            return new SettingsResult(array_map(fn($key)=>['datakey'=>$key],array_keys(self::$rows[$params[0]]??[])));
        }
        public function begin_transaction(int $flags=0,?string $name=null): bool {$this->snapshot=self::$rows;return true;}
        public function commit(int $flags=0,?string $name=null): bool {return true;}
        public function rollback(int $flags=0,?string $name=null): bool {self::$rows=$this->snapshot;return true;}
    }
}
namespace mara\database {
    class Database {
        public static function getInstance(): self {return new self();}
        public function getConnection(): \mysqli {return new \SettingsConnection();}
    }
}
namespace {
    require dirname(__DIR__).'/core/provider/ProviderInterface.php';
    require dirname(__DIR__).'/core/provider/OpenAICompatibleProvider.php';
    require dirname(__DIR__).'/core/Settings.php';
    function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
    $settings=new \mara\core\Settings();
    $base=['url'=>'https://api.example.test/v1','timeout'=>'180'];
    $settings->saveExternalApi($base+['api_key'=>'first-dummy-key']);
    check($settings->values('openai')['api_key']==='first-dummy-key','Insert missing settings without migration.');
    $settings->saveExternalApi($base+['api_key'=>'']);
    check($settings->values('openai')['api_key']==='first-dummy-key','Empty key keeps stored token.');
    $settings->saveExternalApi($base+['api_key'=>'replacement-dummy-key']);
    check($settings->values('openai')['api_key']==='replacement-dummy-key','Replacement key saved.');
    $before=SettingsConnection::$rows;
    try {$settings->saveExternalApi(['url'=>'https://example.test?token=bad','api_key'=>'new-key','timeout'=>'180']);throw new LogicException('Expected invalid URL.');}catch(RuntimeException){}
    check(SettingsConnection::$rows===$before,'Invalid configuration does not overwrite existing credentials.');
    $settings->saveExternalApi($base+['clear_key'=>'1']);
    check($settings->values('openai')['api_key']==='','Explicit deletion clears key.');
    check(!isset(SettingsConnection::$rows['ollama']),'Other providers unchanged.');
    echo "PASS OpenAI settings: first insert, blank preservation, replacement, deletion, invalid-save preservation.\n";
}
