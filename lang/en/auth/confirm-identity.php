<?php

declare(strict_types=1);

return [
    'title' => 'Identity confirmation',
    'heading' => 'Confirm your identity',
    'description' => 'This is a secure area of the application. Please confirm your identity before continuing.',
    'separator' => 'Or',
    'none' => 'No confirmation method is available to you.',
    'throttled' => 'Too many wrong passwords. Try again in :seconds seconds.',
    'use_two_factor' => 'Use a two-factor code',
    'use_password' => 'Use your password',
    'two_factor' => [
        'label' => 'Two-factor code',
        'wrong' => 'The provided two-factor code is incorrect.',
        'throttled' => 'Too many wrong codes. Try again in :seconds seconds.',
        'hint' => 'Enable two-factor authentication on the Security tab, then try again.',
    ],
];
