<?php
declare(strict_types=1);
namespace mara\core;

/** CLI provisioning only. Creates ordinary accounts, never administrators. */
final class UserAccounts
{
    public static function create(\mysqli $db, string $name, string $email, string $password): int
    {
        $name=trim($name);$email=trim($email);
        if ($name==='' || !preg_match('//u',$name) || mb_strlen($name,'UTF-8')>32 || preg_match('/\p{C}/u',$name)) {
            throw new \InvalidArgumentException('Use a name of 1 to 32 characters.');
        }
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>64) throw new \InvalidArgumentException('Use a valid email address up to 64 bytes.');
        if (strlen($password)<8 || strlen($password)>72 || str_contains($password,"\0")) throw new \InvalidArgumentException('Use a password of 8 to 72 bytes.');
        $hash=password_hash($password,PASSWORD_DEFAULT);
        $db->begin_transaction();
        try {
            $check=$db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1 FOR UPDATE');
            $check->bind_param('s',$email);$check->execute();
            if ($check->get_result()->fetch_assoc()!==null) throw new \InvalidArgumentException('This email address already has an account.');
            $stmt=$db->prepare("INSERT INTO users (name,email,pass,role) VALUES (?,?,?,'user')");
            $stmt->bind_param('sss',$name,$email,$hash);$stmt->execute();
            $check->execute();$created=$check->get_result()->fetch_assoc();
            if (!$created || (int)$created['id']<1) throw new \RuntimeException('Created account could not be verified.');
            $db->commit();
            return (int)$created['id'];
        } catch (\Throwable $error) { $db->rollback();throw $error; }
    }
}
