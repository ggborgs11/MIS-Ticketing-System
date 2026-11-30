<?php
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect(string $to): never { header('Location: '.$to); exit; }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD']==='POST' && !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419); exit('Invalid form token. Please go back and retry.');
    }
}
function user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void { if (!user()) redirect('index.php?page=login'); }
function require_role(array $roles): void { require_login(); if (!in_array(user()['role'], $roles, true)) { http_response_code(403); exit('You are not authorized to access this page.'); } }

/**
 * Send an email using the cPanel mailbox configured in config/config.php.
 * Missing addresses or disabled SMTP never interrupt in-app notifications.
 */
function send_system_email(string $toEmail, string $toName, string $subject, string $htmlBody, string $plainBody=''): bool {
    global $config;
    $smtp=$config['smtp'] ?? [];
    if (empty($smtp['enabled']) || !filter_var($toEmail,FILTER_VALIDATE_EMAIL)) return false;
    $autoload=__DIR__.'/../vendor/autoload.php';
    if (!is_file($autoload)) { error_log('MIS Ticketing email not sent: PHPMailer vendor/autoload.php is missing.'); return false; }
    require_once $autoload;
    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) { error_log('MIS Ticketing email not sent: PHPMailer is unavailable.'); return false; }
    try {
        $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host=(string)($smtp['host'] ?? '');
        $mail->SMTPAuth=true;
        $mail->Username=(string)($smtp['username'] ?? '');
        $mail->Password=(string)($smtp['password'] ?? '');
        $mail->Port=(int)($smtp['port'] ?? 465);
        $encryption=strtolower((string)($smtp['encryption'] ?? 'ssl'));
        if ($encryption==='ssl') $mail->SMTPSecure=\PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        elseif ($encryption==='tls') $mail->SMTPSecure=\PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        else $mail->SMTPSecure='';
        $mail->CharSet='UTF-8';
        $mail->setFrom((string)($smtp['from_email'] ?? $smtp['username'] ?? ''),(string)($smtp['from_name'] ?? 'YUMEX PHILIPPINES CORPORATION MIS TICKETING'));
        $mail->addAddress($toEmail,$toName);
        $mail->isHTML(true);
        $mail->Subject=$subject;
        $mail->Body=$htmlBody;
        $mail->AltBody=$plainBody!==''?$plainBody:trim(strip_tags(str_replace(['</p>','<br>','<br/>','<br />'],["\n","\n","\n","\n"],$htmlBody)));
        $mail->send();
        return true;
    } catch (\\Throwable $e) {
        error_log('MIS Ticketing SMTP error: '.$e->getMessage());
        return false;
    }
}
function ticket_link(int $ticketId): string {
    global $config;
    $base=trim((string)($config['app_url'] ?? ''));
    if ($base==='') {
        $https=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off');
        $scheme=$https?'https':'http';
        $host=$_SERVER['HTTP_HOST'] ?? 'localhost';
        $dir=str_replace('\\\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $base=$scheme.'://'.$host.($dir==='/'?'':rtrim($dir,'/'));
    }
    return rtrim($base,'/').'/index.php?page=ticket&id='.$ticketId;
}
function send_ticket_notification_email(PDO $pdo, int $userId, int $ticketId, string $title, string $message): void {
    $s=$pdo->prepare('SELECT full_name,email FROM users WHERE id=? AND is_active=1');
    $s->execute([$userId]); $recipient=$s->fetch();
    if (!$recipient || empty($recipient['email'])) return;
    $t=$pdo->prepare('SELECT title,priority,created_at FROM tickets WHERE id=?');
    $t->execute([$ticketId]); $ticket=$t->fetch();
    $reference=ticket_ref($ticketId);
    $link=ticket_link($ticketId);
    $safeTitle=e($title); $safeMessage=nl2br(e($message));
    $safeName=e($recipient['full_name']); $safeRef=e($reference);
    $subject='['.$reference.'] '.$title;
    $html='<div style="font-family:Arial,sans-serif;line-height:1.6;color:#172033;max-width:640px;margin:auto"><h2 style="color:#17345f">YUMEX PHILIPPINES CORPORATION</h2><h3>'.$safeTitle.'</h3><p>Hello '.$safeName.',</p><p>'.$safeMessage.'</p><table cellpadding="8" cellspacing="0" style="border-collapse:collapse;background:#f4f6fa;width:100%"><tr><td><b>Ticket</b></td><td>'.$safeRef.'</td></tr><tr><td><b>Subject</b></td><td>'.e($ticket['title'] ?? 'Ticket').'</td></tr><tr><td><b>Priority</b></td><td>'.e($ticket['priority'] ?? '').'</td></tr></table><p><a href="'.e($link).'" style="display:inline-block;background:#2457a6;color:#fff;padding:12px 18px;text-decoration:none;border-radius:6px">Open ticket</a></p><p style="color:#687386;font-size:12px">This is an automated notification from the Yumex Philippines Corporation MIS Ticketing System. Please do not reply to this email.</p></div>';
    $plain="Hello ".$recipient['full_name'].",\n\n".$title."\n".$message."\nTicket: ".$reference."\nSubject: ".($ticket['title'] ?? '')."\nOpen ticket: ".$link;
    send_system_email($recipient['email'],$recipient['full_name'],$subject,$html,$plain);
}

/** Send a Web Push alert to every browser subscribed by this user. */
function send_browser_push(PDO $pdo, int $userId, string $title, string $message, int $ticketId): void {
    global $config;
    $push=$config['web_push'] ?? [];
    if (empty($push['enabled'])) return;
    $autoload=__DIR__.'/../vendor/autoload.php';
    if (!is_file($autoload)) { error_log('MIS Ticketing push unavailable: vendor/autoload.php missing.'); return; }
    require_once $autoload;
    if (!class_exists(\\Minishlink\\WebPush\\WebPush::class)) { error_log('MIS Ticketing push unavailable: minishlink/web-push missing.'); return; }
    $s=$pdo->prepare('SELECT id,endpoint,p256dh,auth FROM push_subscriptions WHERE user_id=?');
    $s->execute([$userId]);
    $subscriptions=$s->fetchAll();
    if (!$subscriptions) return;
    try {
        $auth=['VAPID'=>[
            'subject'=>(string)($push['subject'] ?? 'mailto:admin@example.com'),
            'publicKey'=>(string)($push['public_key'] ?? ''),
            'privateKey'=>(string)($push['private_key'] ?? ''),
        ]];
        $webPush=new \\Minishlink\\WebPush\\WebPush($auth);
        $payload=json_encode(['title'=>$title,'body'=>$message,'url'=>ticket_link($ticketId),'tag'=>'ticket-'.$ticketId],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        foreach ($subscriptions as $sub) {
            $webPush->queueNotification(
                \\Minishlink\\WebPush\\Subscription::create([
                    'endpoint'=>$sub['endpoint'],
                    'publicKey'=>$sub['p256dh'],
                    'authToken'=>$sub['auth'],
                ]),
                $payload
            );
        }
        foreach ($webPush->flush() as $report) {
            if (!$report->isSuccess()) {
                if ($report->isSubscriptionExpired()) $pdo->prepare('DELETE FROM push_subscriptions WHERE endpoint=?')->execute([$report->getEndpoint()]);
                else error_log('MIS Ticketing push failed: '.$report->getReason());
            }
        }
    } catch (\\Throwable $e) { error_log('MIS Ticketing push error: '.$e->getMessage()); }
}

function notify_user(PDO $pdo, int $userId, int $ticketId, string $title, string $message): void {
    $s=$pdo->prepare('INSERT INTO notifications (user_id,ticket_id,title,message) VALUES (?,?,?,?)');
    $s->execute([$userId,$ticketId,$title,$message]);
    send_ticket_notification_email($pdo,$userId,$ticketId,$title,$message);
    send_browser_push($pdo,$userId,$title,$message,$ticketId);
}
function notify_role(PDO $pdo, string $role, ?int $departmentId, int $ticketId, string $title, string $message): void {
    $sql='SELECT id FROM users WHERE role=? AND is_active=1'; $args=[$role];
    if ($departmentId !== null) { $sql.=' AND department_id=?'; $args[]=$departmentId; }
    $s=$pdo->prepare($sql); $s->execute($args);
    foreach ($s->fetchAll() as $u) notify_user($pdo,(int)$u['id'],$ticketId,$title,$message);
}
function ticket_ref(int $id): string { return 'MIS-'.date('Y').'-'.str_pad((string)$id,5,'0',STR_PAD_LEFT); }
function status_label(string $s): string { return ucwords(str_replace('_',' ',$s)); }
function layout_header(string $title): void {
    $u=user(); global $config,$pdo;
    $unread=0;
    if ($u) { $q=$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0'); $q->execute([$u['id']]); $unread=(int)$q->fetchColumn(); }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' · YUMEX PHILIPPINES CORPORATION MIS TICKETING</title><link rel="stylesheet" href="assets/style.css"></head><body><header class="top"><a class="brand" href="index.php">YUMEX PHILIPPINES CORPORATION MIS TICKETING</a><nav>';
    if ($u) {
        echo '<a href="index.php">Dashboard</a><a href="index.php?page=tickets">Tickets</a><a href="index.php?page=notifications">Notifications <span class="count">'.($unread?:'').'</span></a><a href="index.php?page=reports">History / Reports</a>';
        if ($u['role']==='superuser') echo '<a href="index.php?page=users">Users</a>';
        echo '<span class="who">'.e($u['full_name']).' · '.e(status_label($u['role'])).'</span><a href="index.php?page=logout">Sign out</a>';
    } else echo '<a href="index.php?page=login">Login</a><a href="index.php?page=register">Register</a>';
    echo '</nav></header><main class="wrap">';
        if ($u) echo '<script src="assets/push-notifications.js" defer></script>';
    if ($u) {
        $pushEnabled=!empty(($config['web_push'] ?? [])['enabled']);
        echo '<div class="push-tools" data-push-enabled="'.($pushEnabled?'1':'0').'" data-vapid-key="'.e(($config['web_push']['public_key'] ?? '')).'" data-csrf="'.e(csrf_token()).'"><button type="button" id="enablePush" class="small">Enable desktop notifications</button><span id="pushStatus" class="muted" aria-live="polite"></span></div>';
    }
}
function layout_footer(): void { echo '</main><footer>YUMEX PHILIPPINES CORPORATION MIS TICKETING</footer></body></html>'; }
function get_departments(PDO $pdo): array { return $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll(); }
