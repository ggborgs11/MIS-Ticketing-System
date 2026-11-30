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
function notify_user(PDO $pdo, int $userId, int $ticketId, string $title, string $message): void {
    $s=$pdo->prepare('INSERT INTO notifications (user_id,ticket_id,title,message) VALUES (?,?,?,?)');
    $s->execute([$userId,$ticketId,$title,$message]);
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
}
function layout_footer(): void { echo '</main><footer>YUMEX PHILIPPINES CORPORATION MIS TICKETING</footer></body></html>'; }
function get_departments(PDO $pdo): array { return $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll(); }
