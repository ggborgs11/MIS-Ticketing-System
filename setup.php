<?php
require __DIR__.'/config/bootstrap.php';
$count=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='superuser'")->fetchColumn();
if ($count>0) { exit('A Superuser already exists. Remove setup.php from the server.'); }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $name=trim($_POST['full_name']??''); $username=trim($_POST['username']??''); $email=trim($_POST['email']??''); $password=$_POST['password']??'';
    if ($name==='' || $username==='' || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<12) $error='Enter your name, username, valid email address, and a password with at least 12 characters.';
    else {
        $s=$pdo->prepare("INSERT INTO users (full_name,username,email,password_hash,role,is_active) VALUES (?,?,?,?,'superuser',1)");
        try { $s->execute([$name,$username,$email,password_hash($password,PASSWORD_DEFAULT)]); exit('Superuser created. Delete setup.php now, then sign in at index.php.'); }
        catch (PDOException $e) { $error='Username is already in use.'; }
    }
}
?><!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="assets/style.css"><title>Initial setup</title></head><body><main class="auth"><h1>Create first Superuser</h1><p>Use a unique username and a strong password (12+ characters).</p><?php if($error) echo '<p class="error">'.e($error).'</p>'; ?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><label>Full name<input name="full_name" required></label><label>Username<input name="username" required></label><label>Email address<input type="email" name="email" required></label><label>Password<input type="password" name="password" minlength="12" required></label><button>Create Superuser</button></form></main></body></html>
