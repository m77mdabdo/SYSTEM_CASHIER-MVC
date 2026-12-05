<?php

declare(strict_types=1);

return [
    'driver' => env('SESSION_DRIVER', 'file'),
    // Idle lifetime in minutes (a full shift by default).
    'lifetime' => (int) env('SESSION_LIFETIME', 480),
    'cookie' => env('SESSION_COOKIE', 'pos_session'),
];
