<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'Restaurant POS'),
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOL),
    'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/'),
    'locale' => env('APP_LOCALE', 'ar'),
    'fallback_locale' => 'en',
    'locales' => ['ar', 'en'],
    'timezones' => ['Asia/Riyadh', 'Asia/Dubai', 'Asia/Kuwait', 'Asia/Bahrain', 'Asia/Qatar', 'Africa/Cairo', 'UTC'],
];
