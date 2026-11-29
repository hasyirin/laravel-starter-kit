<?php

declare(strict_types=1);

return [
    'driver' => env('WORD_DRIVER', 'soffice'),

    'timeout' => (int) env('WORD_TIMEOUT', 120),

    'soffice' => [
        'binary' => env('WORD_SOFFICE_BINARY', 'soffice'),
    ],

    'gotenberg' => [
        'url' => env('WORD_GOTENBERG_URL'),
        'username' => env('WORD_GOTENBERG_USERNAME'),
        'password' => env('WORD_GOTENBERG_PASSWORD'),
    ],
];
