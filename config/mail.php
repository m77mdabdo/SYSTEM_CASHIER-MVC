<?php

declare(strict_types=1);

return [
    // smtp | log (storage/logs/mail.log, for local work) | array (tests)
    'driver' => env('MAIL_DRIVER', 'log'),
    'host' => env('MAIL_HOST', 'smtp.hostinger.com'),
    'port' => (int) env('MAIL_PORT', 465),
    // ssl (port 465) | tls (port 587) | none
    'encryption' => env('MAIL_ENCRYPTION', 'ssl'),
    'username' => (string) env('MAIL_USERNAME', ''),
    'password' => (string) env('MAIL_PASSWORD', ''),
    'from_address' => (string) env('MAIL_FROM_ADDRESS', env('MAIL_USERNAME', 'no-reply@localhost')),
    'from_name' => (string) env('MAIL_FROM_NAME', env('APP_NAME', 'Restaurant POS')),
];
