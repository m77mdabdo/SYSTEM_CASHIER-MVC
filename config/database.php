<?php

declare(strict_types=1);

return [
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => (int) env('DB_PORT', 3306),
    'database' => env('DB_DATABASE', 'pos'),
    'username' => env('DB_USERNAME', 'root'),
    'password' => env('DB_PASSWORD', ''),
    'read_host' => env('DB_READ_HOST', '') ?: null,
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
];
