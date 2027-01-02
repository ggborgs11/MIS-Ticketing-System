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
require_once __DIR__ . '/browser_push.php';

function notify_user(PDO $pdo, int $userId, int $ticketId, string $title, string $message): void {
    $s=$pdo->prepare('INSERT INTO notifications (user_id,ticket_id,title,message) VALUES (?,?,?,?)');
    $s->execute([$userId,$ticketId,$title,$message]);
    send_browser_push($pdo, $userId, $title, $message, $ticketId);
}
function notify_role(PDO $pdo, string $role, ?int $departmentId, int $ticketId, string $title, string $message): void {
    $sql='SELECT DISTINCT u.id FROM users u'; $args=[$role];
    if ($role==='department_head' && $departmentId !== null) {
        $sql.=' JOIN user_department_approvers uda ON uda.user_id=u.id AND uda.department_id=?';
        array_unshift($args,$departmentId);
    }
    $sql.=' WHERE u.role=? AND u.is_active=1';
    $s=$pdo->prepare($sql); $s->execute($args);
    foreach ($s->fetchAll() as $u) notify_user($pdo,(int)$u['id'],$ticketId,$title,$message);
}
function ticket_ref(int $id): string { return 'MIS-'.date('Y').'-'.str_pad((string)$id,5,'0',STR_PAD_LEFT); }
function status_label(string $s): string { return ucwords(str_replace('_',' ',$s)); }
function is_department_approver(PDO $pdo, int $userId, int $departmentId): bool {
    $s=$pdo->prepare('SELECT 1 FROM user_department_approvers WHERE user_id=? AND department_id=? LIMIT 1');
    $s->execute([$userId,$departmentId]);
    return (bool)$s->fetchColumn();
}
function role_label(string $role): string {
    return ['end_user'=>'User','department_head'=>'Department Approval','admin'=>'Admin','final_approval'=>'Final Approval','it'=>'IT','superuser'=>'Administrator'][$role] ?? status_label($role);
}
function layout_header(string $title): void {
    $u=user(); global $config,$pdo;
    $unread=0;
    if ($u) { $q=$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0'); $q->execute([$u['id']]); $unread=(int)$q->fetchColumn(); }
    $authPage = !$u && in_array(strtolower($title), ['login','register'], true);
    $pageTitle = $authPage ? 'YPC IT Helpdesk' : $title.' · YPC IT Helpdesk';
    $portalUrl = trim((string)($config['ypc_portal_url'] ?? ''));
    if ($portalUrl === '' || str_contains($portalUrl, 'portal.example.com')) $portalUrl = '../YPCPortal/';
    $portalUrl = rtrim($portalUrl, '/').'/';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="'.e(csrf_token()).'"><title>'.e($pageTitle).'</title><link rel="stylesheet" href="assets/style.css?v=carpass-login-3"></head><body class="'.($authPage?'auth-page':'app-page').'">';
    if ($authPage) {
        echo '<header class="top auth-top"><a class="brand" href="index.php">YPC IT Helpdesk</a><nav><a href="index.php?page=login">Login</a><a href="index.php?page=register">Register</a>'.($portalUrl!==''?'<a class="portal-return" href="'.e($portalUrl).'">← Return to YPC Portal</a>':'').'</nav></header>';
    } else {
        echo '<header class="top"><a class="brand" href="index.php">YPC IT Helpdesk</a><nav>';
        if ($u) {
            echo '<a href="index.php">Dashboard</a><a href="index.php?page=tickets">Tickets</a><a href="index.php?page=notifications">Notifications <span class="count">'.($unread?:'').'</span></a><a href="index.php?page=reports">History / Reports</a>';
            if ($u['role']==='superuser') echo '<a href="index.php?page=users">Users</a><a href="index.php?page=departments">Departments</a>';
            echo '<span class="who">'.e($u['full_name']).' · '.e(role_label($u['role'])).'</span><a href="index.php?page=logout">Sign out</a>';
        }
        echo '</nav></header>';
    }
    $publicKey = (string)($config['web_push']['public_key'] ?? '');
    if ($u && !empty($config['web_push']['enabled']) && $publicKey !== '') {
        echo '<div class="push-tools"><button type="button" id="enable-push" class="small">Enable desktop notifications</button><span id="push-status" role="status">Desktop notifications are not enabled on this browser.</span></div>';
        echo '<script src="assets/push.js" defer data-public-key="'.e($publicKey).'"></script>';
    }
    echo '<main class="wrap">';
}
function layout_footer(): void { echo '</main><footer>© '.date('Y').' Yumex Philippines Corporation</footer></body></html>'; }
function get_departments(PDO $pdo): array { return $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll(); }
