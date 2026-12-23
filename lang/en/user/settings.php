<?php

declare(strict_types=1);

return [
    'heading' => 'Settings',

    'nav' => [
        'user_information' => 'User information',
        'preferences' => 'Preferences',
        'security' => 'Security',
        'account' => 'Account',
    ],

    'user_information' => [
        'heading' => 'User information',
        'unverified' => 'Your email address is unverified.',
        'resend_verification' => 'Click here to re-send the verification email.',
        'verification_sent' => 'A new verification link has been sent to your email address.',
        'verification_throttled' => 'Too many verification emails. Try again in :seconds seconds.',
        'phone_unverified' => 'Your phone number is unverified.',
        'verify_phone' => 'Verify it now.',
        'updated' => 'User information updated.',
    ],

    'preferences' => [
        'heading' => 'Preferences',
        'updated' => 'Preferences updated.',
        'example' => 'Dates and times look like this: :example',
    ],

    'password' => [
        'heading' => 'Update password',
        'updated' => 'Password updated.',
    ],

    'two_factor' => [
        'heading' => 'Two-factor authentication',
        'enabled_description' => 'You will be prompted for a two-factor code during login, which you can retrieve from the TOTP-supported application on your phone.',
        'disabled_description' => 'When you enable two-factor authentication, you will be prompted for a two-factor code during login. This code can be retrieved from a TOTP-supported application on your phone.',
        'enable' => 'Enable 2FA',
        'disable' => 'Disable 2FA',
        'manual_entry' => 'or, enter the code manually',
        'setup_key' => 'Setup key',
        'setup_failed' => 'The setup data could not be loaded.',
        'modal' => [
            'setup' => [
                'title' => 'Enable two-factor authentication',
                'description' => 'To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app.',
            ],
            'verify' => [
                'title' => 'Verify two-factor code',
                'description' => 'Enter the 6-digit two-factor code from your authenticator app.',
            ],
            'enabled' => [
                'title' => 'Two-factor authentication enabled',
                'description' => 'Two-factor authentication is now enabled. Scan the QR code or enter the setup key in your authenticator app.',
            ],
        ],
    ],

    'sign_in_log' => [
        'heading' => 'Recent sign-ins',
        'description' => 'Sign-ins and failed sign-ins to your account in the last :days days.',
    ],

    'recovery_codes' => [
        'heading' => '2FA recovery codes',
        'description' => 'Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.',
        'show' => 'View recovery codes',
        'hide' => 'Hide recovery codes',
        'regenerate' => 'Regenerate codes',
        'list' => 'Recovery codes',
        'load_failed' => 'The recovery codes could not be loaded.',
        'help' => 'Each recovery code can be used once to access your account and will be removed after use. If you need more, click Regenerate codes above.',
    ],

    'appearance' => [
        'heading' => 'Appearance',
        'light' => 'Light',
        'dark' => 'Dark',
        'system' => 'System',
    ],

    'delete_account' => [
        'heading' => 'Delete account',
        'description' => 'Once your account is deleted, all of its resources and data will be permanently deleted.',
        'button' => 'Delete account',
        'confirm' => [
            'heading' => 'Are you sure you want to delete your account?',
            'description' => 'Once your account is deleted, all of its resources and data will be permanently deleted.',
        ],
        'submit' => 'Delete account',
    ],
];
