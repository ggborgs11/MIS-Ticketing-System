<?php
/** Web Push delivery. Email is deliberately not used. */
function ticket_link(int $ticketId): string {
    global $config;
    $base = rtrim((string)($config['app_url'] ?? ''), '/');
    if ($base === '') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $scheme = $https ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $dir = str_replace('\\\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $base = $scheme . '://' . $host . ($dir === '/' ? '' : rtrim($dir, '/'));
    }
    return rtrim($base, '/') . '/index.php?page=ticket&id=' . $ticketId;
}

function send_browser_push(PDO $pdo, int $userId, string $title, string $message, int $ticketId): void {
    global $config;
    $push = $config['web_push'] ?? [];
    $publicKey = (string)($push['public_key'] ?? '');
    $privateKey = (string)($push['private_key'] ?? '');
    if (empty($push['enabled']) || $publicKey === '' || $privateKey === '') return;

    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('MIS Ticketing push unavailable: run composer install.');
        return;
    }
    require_once $autoload;
    if (!class_exists(\\Minishlink\\WebPush\\WebPush::class)) {
        error_log('MIS Ticketing push unavailable: minishlink/web-push is not installed.');
        return;
    }

    $stmt = $pdo->prepare('SELECT endpoint, p256dh, auth FROM push_subscriptions WHERE user_id=?');
    $stmt->execute([$userId]);
    $subscriptions = $stmt->fetchAll();
    if (!$subscriptions) return;

    try {
        $auth = ['VAPID' => [
            'subject' => (string)($push['subject'] ?? 'mailto:admin@example.com'),
            'publicKey' => $publicKey,
            'privateKey' => $privateKey,
        ]];
        $webPush = new \\Minishlink\\WebPush\\WebPush($auth);
        $payload = json_encode([
            'title' => $title,
            'body' => $message,
            'url' => ticket_link($ticketId),
            'tag' => 'ticket-' . $ticketId,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        foreach ($subscriptions as $sub) {
            $subscription = \\Minishlink\\WebPush\\Subscription::create([
                'endpoint' => $sub['endpoint'],
                'keys' => ['p256dh' => $sub['p256dh'], 'auth' => $sub['auth']],
            ]);
            $webPush->queueNotification($subscription, $payload);
        }
        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                $delete = $pdo->prepare('DELETE FROM push_subscriptions WHERE endpoint=?');
                $delete->execute([(string)$report->getEndpoint()]);
            }
        }
    } catch (\\Throwable $e) {
        error_log('MIS Ticketing push error: ' . $e->getMessage());
    }
}
