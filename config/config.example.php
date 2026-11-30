<?php
return [
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'mis_ticketing',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'app_name' => 'YUMEX PHILIPPINES CORPORATION MIS TICKETING',
    'timezone' => 'Asia/Manila',
    // SMTP details for the cPanel mailbox. Copy this file to config.php,
    // then replace every placeholder with the values from cPanel Email Accounts.
    'app_url' => 'https://your-domain.com/ticketing',
    'smtp' => [
        'enabled' => false,
        'host' => 'mail.your-domain.com',
        'port' => 465,
        'encryption' => 'ssl', // Use ssl for port 465 or tls for port 587.
        'username' => 'mis-notifications@your-domain.com',
        'password' => 'CHANGE_THIS_TO_YOUR_MAILBOX_PASSWORD',
        'from_email' => 'mis-notifications@your-domain.com',
        'from_name' => 'YUMEX PHILIPPINES CORPORATION MIS TICKETING',
    ],
    // Generate VAPID keys once and keep the private key secret on the server.
    'web_push' => [
        'enabled' => false,
        'subject' => 'mailto:it@your-domain.com',
        'public_key' => 'PASTE_VAPID_PUBLIC_KEY',
        'private_key' => 'PASTE_VAPID_PRIVATE_KEY',
    ],
];
