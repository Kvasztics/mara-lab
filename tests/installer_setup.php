<?php
declare(strict_types=1);
namespace MaraInstallerFixture;

use RuntimeException;

// Run actual setup control flow with a disposable config directory and SQL fixture.
function mysqli_report(int $flags): void {}
final class Statement {
    private array $values=[];
    public function __construct(private string $sql) {}
    public function bind_param(string $types, mixed &...$values): bool {$this->values=&$values;return true;}
    public function execute(): bool {$GLOBALS['fixture_sql'][]=[$this->sql,array_map(static fn($v)=>(string)$v,$this->values)];return true;}
}
final class mysqli {
    public function __construct(string $host,string $user,string $pass) {}
    public function set_charset(string $charset): bool {return true;}
    public function query(string $sql): object {$GLOBALS['fixture_queries'][]=$sql;return (object)['num_rows'=>0];}
    public function select_db(string $database): bool {return true;}
    public function multi_query(string $sql): bool {if (!str_contains($sql,'CREATE TABLE')) throw new RuntimeException('Schema missing');return true;}
    public function store_result(): bool {return false;}
    public function more_results(): bool {return false;}
    public function next_result(): bool {return false;}
    public function prepare(string $sql): Statement {return new Statement($sql);}
}
function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$project=dirname(__DIR__);
$source=file_get_contents($project.'/install/setup.php');
$read='stream_get_contents(STDIN)';
check(substr_count($source,$read)===1,'Expected one installer stdin reader');
$source=str_replace($read,'$GLOBALS["fixture_input"]',$source);
$source=str_replace("__DIR__.'/schema.sql'",var_export($project.'/install/schema.sql',true),$source);
$source=preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$source);
check(is_string($source),'Unable to load setup');
// Each run uses the production validator, SQL/settings loop and config generator.
$temp=sys_get_temp_dir().'/mara-setup-fixture-'.bin2hex(random_bytes(6));
mkdir($temp,0700);
try {
    foreach ([['openai','openai','','','',''],['llamacpp','llamacpp','','http://127.0.0.1:8082','/opt/llama/bin/llama-server','/var/lib/models'],['ollama,llamacpp','ollama','http://127.0.0.1:11434','http://127.0.0.1:8082','/opt/llama/bin/llama-server','/var/lib/models']] as $i=>$caseProvider) {
        $root=$temp.'/case'.$i;mkdir($root);mkdir($root.'/config');
        $GLOBALS['fixture_input']=implode("\0",array_merge(['Anna','anna@example.test','test-password-123'],$caseProvider));
        $GLOBALS['fixture_sql']=[];$GLOBALS['fixture_queries']=[];
        $argv=['setup.php',$root,'mara_fixture'];
        ob_start();eval('namespace MaraInstallerFixture; use RuntimeException;'.$source);ob_end_clean();
        $updates=[];
        foreach($GLOBALS['fixture_sql'] as [$sql,$values]) {
            if(str_starts_with($sql,'UPDATE settings'))$updates[$values[1].'.'.$values[2]]=$values[0];
            if(str_contains($sql,"INSERT INTO users"))check(password_verify('test-password-123',$values[2]),'Administrator hash mismatch');
        }
        check(($updates['system.provider']??null)===$caseProvider[1],'Default provider mismatch');
        check(($updates['system.providers']??null)===$caseProvider[0],'Provider list mismatch');
        check(($updates['system.multi_provider']??null)===($i===2?'1':'0'),'Multi-provider mismatch');
        if($i===0)check(!isset($updates['llamacpp.binary'])&&!isset($updates['ollama.url']),'External-only has local backend config');
        $config=file_get_contents($root.'/config/config.php');
        check(str_contains($config,"'openai'"),'Generated config lacks external provider');
        check(!str_contains($config,'test-password-123'),'Login password leaked into config');
        unlink($root.'/config/config.php');rmdir($root.'/config');rmdir($root);
    }
    echo "PASS actual installer setup: external-only, local and combined provider settings, generated config and administrator hashing.\n";
} finally {
    foreach(glob($temp.'/case*')?:[] as $dir){@unlink($dir.'/config/config.php');@rmdir($dir.'/config');@rmdir($dir);}
    rmdir($temp);
}
