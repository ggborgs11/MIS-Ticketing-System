<?php
return [
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'mis_ticketing',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'app_name' => 'MIS Ticketing System',
    'timezone' => 'Asia/Manila',

    // Optional browser desktop push. Generate your own VAPID keys.
    // Keep the private key secret and never commit config/config.php.
    'web_push' => [
        'enabled' => false,
        'subject' => 'mailto:admin@example.com',
        'public_key' => '',
        'private_key' => '',
    ],
];
