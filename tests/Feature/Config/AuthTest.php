<?php

declare(strict_types=1);

test('an identity confirmation lasts 10 minutes when the server does not set a timeout', function (): void {
    $server = $_SERVER;
    $env = $_ENV;
    $putenv = getenv('AUTH_PASSWORD_TIMEOUT');
    unset($_SERVER['AUTH_PASSWORD_TIMEOUT'], $_ENV['AUTH_PASSWORD_TIMEOUT']);
    putenv('AUTH_PASSWORD_TIMEOUT');

    try {
        $timeout = (require config_path('auth.php'))['password_timeout'];
    } finally {
        $_SERVER = $server;
        $_ENV = $env;

        if ($putenv !== false) {
            putenv("AUTH_PASSWORD_TIMEOUT={$putenv}");
        }
    }

    expect($timeout)->toBe(600);
});
