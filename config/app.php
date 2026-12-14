<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'Restaurant POS'),
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOL),
    'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/'),
    'locale' => env('APP_LOCALE', 'ar'),
    // New restaurants may sign up on /register (turn off for a private deployment).
    'registration' => filter_var(env('REGISTRATION_ENABLED', true), FILTER_VALIDATE_BOOL),
    // Public demo: shows the demo logins on the sign-in page, locks their passwords
    // and allows "php bin/console demo:reset" on a live server.
    'demo' => filter_var(env('DEMO_MODE', false), FILTER_VALIDATE_BOOL),
    'fallback_locale' => 'en',
    'locales' => ['ar', 'en'],
    'timezones' => ['Asia/Riyadh', 'Asia/Dubai', 'Asia/Kuwait', 'Asia/Bahrain', 'Asia/Qatar', 'Africa/Cairo', 'UTC'],
];
