<?php
declare(strict_types=1);

return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'bamstay_onboarding',
    'username' => 'bamstay_app',
    // Never use root/empty for the application. Create a dedicated MySQL user with a strong password.
    'password' => 'change-me',
    'charset' => 'utf8mb4',
    'app_url' => 'http://127.0.0.1:8000',
    'private_storage_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bamstay-private',
    'temporary_password_expiry_hours' => 24,
    'notifications' => [
        'to' => 'bamstaydormies@gmail.com',
        'from' => 'bamstaydormies@gmail.com',
    ],
];
