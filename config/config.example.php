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
    // Enable only after verified employee-to-application links are imported.
    'ypc_sso_enabled' => false,
    'ypc_portal_url' => 'https://portal.example.com',
    'ypc_identity_db' => [
        'host' => 'localhost',
        'name' => 'ypc_identity',
        'user' => 'ypc_identity_app',
        'pass' => 'CHANGE_THIS_IDENTITY_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    // Optional browser desktop push. Generate your own VAPID keys.
    // Keep the private key secret and never commit config/config.php.
    'web_push' => [
        'enabled' => false,
        'subject' => 'mailto:admin@example.com',
        'public_key' => '',
        'private_key' => '',
    ],
];
