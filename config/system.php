<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Letter\Enums\LetterAuditEvent;
use App\Domain\Shared\Sms\Gateways\LogGateway;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Enums\SignInResult;
use App\Livewire\Components\Navigation\Style;

return [
    'timezone' => 'Asia/Kuala_Lumpur',

    'locale' => 'en-MY',

    'locales' => ['en-MY', 'ms-MY', 'en-GB', 'en-US'],

    'language' => env('APP_LOCALE', 'en'),

    'languages' => ['en' => 'English', 'ms' => 'Bahasa Melayu'],

    'language_abbreviations' => ['ms' => 'BM'],

    'docs' => [
        'languages' => ['en'],
    ],

    'country' => 'MY',

    'features' => [
        Feature::PasswordReset,
        Feature::EmailVerification,
        Feature::TwoFactorAuthentication,
        Feature::Passkeys,
        Feature::PhoneVerification,
        Feature::SmsPasswordReset,
        Feature::UserCreation,
    ],

    'feature_options' => [
        Feature::TwoFactorAuthentication->value => [
            'confirm' => true,
            'confirmPassword' => true,
            // 'window' => 0
        ],
        Feature::Passkeys->value => [
            'confirmPassword' => true,
        ],
    ],

    'sms' => [
        'gateway' => env('SMS_GATEWAY', 'log'),
        'gateways' => [
            'log' => LogGateway::class,
        ],
        'calling_codes' => ['+60'],
        'block_prohibited_content' => true,
        'intercept' => [
            'enabled' => env('SMS_INTERCEPT', env('MAIL_INTERCEPT', false)),
            'phone' => (string) env('SMS_INTERCEPT_PHONE'),
        ],
    ],

    'navigation' => [
        'app' => Style::Topbar,
        'wrap_labels' => false,
    ],

    'app_home_route' => 'dashboard',

    'owner' => [
        'organization' => ['code' => 'OWNER', 'name' => 'Owner Organization'],
        'department' => ['code' => 'MAIN', 'name' => 'Main Department'],
        'branch' => ['code' => 'HQ', 'name' => 'Headquarters'],
    ],

    'audit' => [
        'retention_days' => env('AUDIT_RETENTION_DAYS'),
        'archive_disk' => env('AUDIT_ARCHIVE_DISK', 'local'),
        'queue_connection' => env('AUDIT_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'sync')),
        'events' => [LetterAuditEvent::class],
    ],

    'letters' => [
        'types' => [],
    ],

    'update_seeders' => [],

    'demo_seeders' => [],

    'message_log' => [
        'retention_days' => env('MESSAGE_RETENTION_DAYS'),
        'archive_disk' => env('MESSAGE_ARCHIVE_DISK', 'local'),
        'queue_connection' => env('MESSAGE_LOG_QUEUE_CONNECTION', env('AUDIT_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'sync'))),
    ],

    'api' => [
        'token_prefix' => env('API_TOKEN_PREFIX', 'app'),
        'scopes' => [],
        'token_lifetime_days' => 365,
        'rotation_overlap_days' => 7,
        'max_active_tokens' => 2,
        'failed_authentication_per_minute' => 10,
        'services' => [],
    ],

    'api_log' => [
        'retention_days' => env('API_LOG_RETENTION_DAYS', 365),
        'archive_disk' => env('API_LOG_ARCHIVE_DISK', 'local'),
        'queue_connection' => env('API_LOG_QUEUE_CONNECTION', env('AUDIT_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'sync'))),
        'body_limit' => 16_384,
        'masked_body_limit' => 1024 * 1024,
        'masked_keys' => ['password', 'token', 'secret', 'authorization', 'apikey', 'privatekey'],
        'unauthenticated_rows_per_minute' => 20,
    ],

    'sessions' => [
        'max_days' => env('SESSION_MAX_DAYS', 90),
    ],

    'sign_in_log' => [
        'retention_days' => env('SIGN_IN_LOG_RETENTION_DAYS', 365),
        'archive_disk' => env('SIGN_IN_LOG_ARCHIVE_DISK', 'local'),
        'queue_connection' => env('SIGN_IN_LOG_QUEUE_CONNECTION', env('AUDIT_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'sync'))),
        'methods' => [SignInMethod::class],
        'results' => [SignInResult::class],
    ],

    'identity_confirmation' => [
        'methods' => [ConfirmationMethod::class],
        // The password is hidden from a person who can use one of these methods, for example [ConfirmationMethod::TwoFactor].
        'password_unless' => [],
    ],

    'roles' => [
        'system-admin' => 'system-admin',
    ],

    'permissions' => [
        'bypass-authorization' => 'bypass-authorization',
        'internal' => [
            'access' => 'internal.access',
            'controls' => [
                'roles' => [
                    'view-any' => 'internal.controls.roles.view-any',
                    'view' => 'internal.controls.roles.view',
                    'create' => 'internal.controls.roles.create',
                    'update' => 'internal.controls.roles.update',
                    'update-permissions' => 'internal.controls.roles.update-permissions',
                    'delete' => 'internal.controls.roles.delete',
                    'view-audit-log' => 'internal.controls.roles.view-audit-log',
                ],
                'users' => [
                    'view-any' => 'internal.controls.users.view-any',
                    'view' => 'internal.controls.users.view',
                    'create' => 'internal.controls.users.create',
                    'update' => 'internal.controls.users.update',
                    'update-permissions' => 'internal.controls.users.update-permissions',
                    'update-roles' => 'internal.controls.users.update-roles',
                    'update-sessions' => 'internal.controls.users.update-sessions',
                    'update-status' => 'internal.controls.users.update-status',
                    'update-two-factor' => 'internal.controls.users.update-two-factor',
                    'delete' => 'internal.controls.users.delete',
                    'impersonate' => 'internal.controls.users.impersonate',
                    'view-audit-log' => 'internal.controls.users.view-audit-log',
                    'view-sign-in-log' => 'internal.controls.users.view-sign-in-log',
                ],
                'organizations' => [
                    'view-any' => 'internal.controls.organizations.view-any',
                    'view' => 'internal.controls.organizations.view',
                    'create' => 'internal.controls.organizations.create',
                    'update' => 'internal.controls.organizations.update',
                    'delete' => 'internal.controls.organizations.delete',
                    'view-audit-log' => 'internal.controls.organizations.view-audit-log',
                ],
                'geography' => [
                    'view-any' => 'internal.controls.geography.view-any',
                    'view' => 'internal.controls.geography.view',
                    'create' => 'internal.controls.geography.create',
                    'update' => 'internal.controls.geography.update',
                    'delete' => 'internal.controls.geography.delete',
                    'view-audit-log' => 'internal.controls.geography.view-audit-log',
                ],
                'letterheads' => [
                    'view-any' => 'internal.controls.letterheads.view-any',
                    'view' => 'internal.controls.letterheads.view',
                    'create' => 'internal.controls.letterheads.create',
                    'update' => 'internal.controls.letterheads.update',
                    'delete' => 'internal.controls.letterheads.delete',
                ],
            ],
        ],
        'system' => [
            'access' => 'system.access',
            'horizon' => [
                'view' => 'system.horizon.view',
            ],
            'api-clients' => [
                'view-any' => 'system.api-clients.view-any',
                'view' => 'system.api-clients.view',
                'create' => 'system.api-clients.create',
                'update' => 'system.api-clients.update',
                'delete' => 'system.api-clients.delete',
                'view-audit-log' => 'system.api-clients.view-audit-log',
            ],
            'logs' => [
                'audits' => [
                    'view' => 'system.logs.audits.view',
                ],
                'messages' => [
                    'view' => 'system.logs.messages.view',
                    'resend' => 'system.logs.messages.resend',
                ],
                'api' => [
                    'view' => 'system.logs.api.view',
                ],
                'sign-ins' => [
                    'view' => 'system.logs.sign-ins.view',
                ],
            ],
            'letters' => [
                'compose' => 'system.letters.compose',
            ],
        ],
    ],
];
