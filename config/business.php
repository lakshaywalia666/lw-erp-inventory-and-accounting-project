<?php

return [
    'version' => env('APP_VERSION', '1.0.0'),
    'force_https' => env('APP_FORCE_HTTPS', false),
    'public_path' => env('PUBLIC_PATH'),
    'login' => [
        'max_attempts_per_minute' => 5,
        'account_lock_attempts' => 8,
        'account_lock_minutes' => 15,
    ],
    'uploads' => [
        'image_max_kb' => 2048,
        'document_max_kb' => 10240,
    ],
];
