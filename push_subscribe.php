<?php
require __DIR__ . '/config/bootstrap.php';
require_login();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok'=>false,'error'=>'Method not allowed.']);
    exit;
}
if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    http_response_code(419);
    echo json_encode(['ok'=>false,'error'=>'Session expired. Refresh and try again.']);
    exit;
}
$data = json_decode(file_get_contents('php://input'), true);
$endpoint = $data['endpoint'] ?? '';
$keys = $data['keys'] ?? [];
$p256dh = $keys['p256dh'] ?? '';
$auth = $keys['auth'] ?? '';
if (!is_string($endpoint) || !filter_var($endpoint, FILTER_VALIDATE_URL)
    || !is_string($p256dh) || $p256dh === '' || !is_string($auth) || $auth === '') {
    http_response_code(422);
    echo json_encode(['ok'=>false,'error'=>'Invalid browser subscription.']);
    exit;
}
$hash = hash('sha256', $endpoint);
$stmt = $pdo->prepare('INSERT INTO push_subscriptions (user_id,endpoint,endpoint_hash,p256dh,auth)
 VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),endpoint=VALUES(endpoint),
 p256dh=VALUES(p256dh),auth=VALUES(auth),updated_at=CURRENT_TIMESTAMP');
$stmt->execute([(int)user()['id'], $endpoint, $hash, $p256dh, $auth]);
echo json_encode(['ok'=>true]);
