<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
if (($argv[1]??'')!=='--stdin') {fwrite(STDERR,"Run scripts/create-user.sh via an interactive SSH terminal.\n");exit(1);}
$root=dirname(__DIR__);
require $root.'/config/config.php';
require $root.'/core/UserAccounts.php';
$values=[];
for ($i=0;$i<3;$i++) {
    $line=fgets(STDIN,8192);
    if ($line===false || !str_ends_with($line,"\n")) {fwrite(STDERR,"Incomplete account data.\n");exit(1);}
    $values[]=substr($line,0,-1);
}
[$name,$email,$password]=$values;unset($values);
try {
    mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
    $db=new mysqli(DB_HOST,DB_USER,DB_PASS,DB_NAME);$db->set_charset(DB_CHARSET);
    $id=\mara\core\UserAccounts::create($db,$name,$email,$password);
    unset($password);
    fwrite(STDOUT,'Felhasználó létrehozva. ID: '.$id." · szerepkör: user\n");
} catch (\InvalidArgumentException $error) {
    unset($password);fwrite(STDERR,$error->getMessage()."\n");exit(1);
} catch (\Throwable) {
    unset($password);fwrite(STDERR,"A fiók létrehozása nem sikerült. Ellenőrizd az alkalmazás adatbázis-kapcsolatát és a users táblát.\n");exit(1);
}
