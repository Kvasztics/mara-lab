<?php
declare(strict_types=1);
final class AccountResult extends mysqli_result {
    public function __construct(private ?array $row) {}
    public function fetch_assoc(): array|null|false {return $this->row;}
}
final class AccountStatement extends mysqli_stmt {
    private array $args=[];
    public function __construct(private AccountConnection $db,private string $sql) {}
    public function bind_param(string $types,mixed &...$vars): bool {
        foreach($vars as &$value)$this->args[]=&$value;return true;
    }
    public function execute(?array $params=null): bool {
        if (str_starts_with($this->sql,'INSERT')) {
            if ($this->db->failInsert) throw new RuntimeException('fixture insert failed');
            if (!str_contains($this->sql,"'user'")) throw new RuntimeException('Unexpected privileged role');
            [$name,$email,$hash]=$this->args;
            $this->db->rows[strtolower($email)]=['id'=>count($this->db->rows)+1,'name'=>$name,'email'=>$email,'pass'=>$hash,'role'=>'user'];
        }
        return true;
    }
    public function get_result(): mysqli_result|false {return new AccountResult($this->db->rows[strtolower($this->args[0])]??null);}
}
final class AccountConnection extends mysqli {
    public array $rows=[];
    public bool $failInsert=false;
    public int $commits=0;
    public int $rollbacks=0;
    private array $snapshot=[];
    public function __construct() {}
    public function prepare(string $query): mysqli_stmt|false {return new AccountStatement($this,$query);}
    public function begin_transaction(int $flags=0,?string $name=null): bool {$this->snapshot=$this->rows;return true;}
    public function commit(int $flags=0,?string $name=null): bool {$this->commits++;return true;}
    public function rollback(int $flags=0,?string $name=null): bool {$this->rows=$this->snapshot;$this->rollbacks++;return true;}
}
require dirname(__DIR__).'/core/UserAccounts.php';
function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
function reject(callable $call): void {try{$call();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected account validation failure');}
$db=new AccountConnection();$secret='DUMMY-test-password-123';
$id=\mara\core\UserAccounts::create($db,"O'Connor",'anna@example.test',$secret);
$row=$db->rows['anna@example.test'];
check($id===1 && $row['name']==="O'Connor" && $row['role']==='user','Prepared values create an ordinary account with the actual ID');
check($row['pass']!==$secret && password_verify($secret,$row['pass']),'Password is hashed using the same API as login verification');
reject(fn()=>\mara\core\UserAccounts::create($db,'Anna','ANNA@example.test',$secret));
check(count($db->rows)===1,'Existing account cannot be overwritten by case-variant email');
reject(fn()=>\mara\core\UserAccounts::create($db,'','new@example.test',$secret));
reject(fn()=>\mara\core\UserAccounts::create($db,'Anna','invalid-email',$secret));
reject(fn()=>\mara\core\UserAccounts::create($db,'Anna','new@example.test','short'));
reject(fn()=>\mara\core\UserAccounts::create($db,'Anna','new@example.test',str_repeat('x',73)));
$db->failInsert=true;
try {\mara\core\UserAccounts::create($db,'Anna','new@example.test',$secret);throw new LogicException('Expected insert failure');}
catch (RuntimeException $error) {check($error->getMessage()==='fixture insert failed','Original operation failed');}
check(count($db->rows)===1 && $db->rollbacks===2 && $db->commits===1,'Failed insert and duplicate leave stored accounts unchanged');
echo "PASS account creation: hashing/login compatibility, prepared values, ordinary role, duplicate protection, validation and rollback.\n";
