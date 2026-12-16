<?php
declare(strict_types=1);

require __DIR__ . '/config/bootstrap.php';
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
if (empty($config['ypc_sso_enabled']) || empty($config['ypc_identity_db']['name'])) { http_response_code(404); exit('YPC sign-in is not enabled.'); }
$code=(string)($_GET['code']??'');
if (!preg_match('/^[a-f0-9]{64}$/D',$code)) { http_response_code(400); exit('Invalid sign-in code.'); }
$idb=$config['ypc_identity_db'];
$dsn=sprintf('mysql:host=%s;dbname=%s;charset=%s',$idb['host'],$idb['name'],$idb['charset']??'utf8mb4');
$identity=new PDO($dsn,$idb['user'],$idb['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$identity->beginTransaction();
try {
    $q=$identity->prepare("SELECT c.id,c.ypc_user_id FROM ypc_sso_codes c JOIN ypc_users u ON u.id=c.ypc_user_id AND u.is_active=1 WHERE c.code_hash=? AND c.audience='mis' AND c.consumed_at IS NULL AND c.expires_at>NOW() FOR UPDATE");
    $q->execute([hash('sha256',$code)]); $ticket=$q->fetch();
    if (!$ticket) throw new RuntimeException('This sign-in link has expired or was already used.');
    $m=$identity->prepare("SELECT application_user_id FROM ypc_account_links WHERE ypc_user_id=? AND application_key='mis'");
    $m->execute([(int)$ticket['ypc_user_id']]); $localId=$m->fetchColumn();
    if (!$localId) throw new RuntimeException('Your YPC account is not linked to MIS Ticketing.');
    $u=$pdo->prepare('SELECT u.*,d.name AS department FROM users u LEFT JOIN departments d ON d.id=u.department_id WHERE u.id=? AND u.is_active=1 LIMIT 1');
    $u->execute([(int)$localId]); $user=$u->fetch();
    if (!$user) throw new RuntimeException('Your linked MIS account is inactive or missing.');
    unset($user['password_hash']);
    $identity->prepare('UPDATE ypc_sso_codes SET consumed_at=NOW() WHERE id=?')->execute([(int)$ticket['id']]);
    $identity->prepare("INSERT INTO ypc_login_audit(ypc_user_id,username_attempted,event_type,ip_address,user_agent) VALUES(?,?,'sso_consumed',?,?)")
        ->execute([(int)$ticket['ypc_user_id'],(string)$user['username'],$_SERVER['REMOTE_ADDR']??null,substr($_SERVER['HTTP_USER_AGENT']??'',0,255)]);
    $identity->commit();
    session_regenerate_id(true);
    $_SESSION=[];
    $_SESSION['auth_source']='ypc_sso';
    $_SESSION['user']=$user;
    header('Referrer-Policy: no-referrer');
    header('Location: index.php'); exit;
} catch (Throwable $e) {
    if ($identity->inTransaction()) $identity->rollBack();
    http_response_code(403); exit($e instanceof RuntimeException ? e($e->getMessage()) : 'YPC sign-in could not be completed.');
}
