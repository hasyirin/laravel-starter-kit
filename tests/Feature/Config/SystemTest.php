<?php

declare(strict_types=1);

use App\Domain\Shared\Geography\Seeders\GeographySeeder;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\Shared\Permission\Seeders\RoleSeeder;
use App\Domain\User\Seeders\UserSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UpdateSeeder;
use Illuminate\Database\Seeder;

/**
 * @param  array<string, string>  $values
 */
function smsInterceptSetting(array $values): mixed
{
    $server = $_SERVER;
    unset($_SERVER['SMS_INTERCEPT'], $_SERVER['MAIL_INTERCEPT']);
    $_SERVER = [...$_SERVER, ...$values];

    try {
        return (require config_path('system.php'))['sms']['intercept']['enabled'];
    } finally {
        $_SERVER = $server;
    }
}

test('the sms intercept follows the mail intercept when a server does not set it', function (string $mail, bool $enabled): void {
    expect(smsInterceptSetting(['MAIL_INTERCEPT' => $mail]))->toBe($enabled);
})->with([
    'the mail intercept is on' => ['true', true],
    'the mail intercept is off' => ['false', false],
]);

test('a server can turn the sms intercept off while the mail intercept is on', function (): void {
    expect(smsInterceptSetting(['MAIL_INTERCEPT' => 'true', 'SMS_INTERCEPT' => 'false']))->toBeFalse();
});

test('the update seeders are seeders that the update does not already run and that an update must not run', function (): void {
    expect(config('system.update_seeders'))->toBeArray();

    foreach (config('system.update_seeders') as $seeder) {
        expect(is_subclass_of($seeder, Seeder::class))->toBeTrue("{$seeder} in system.update_seeders must be a class that extends ".Seeder::class.'.')
            ->and($seeder)->not->toBeIn(
                [GeographySeeder::class, UserSeeder::class, PermissionSeeder::class, RoleSeeder::class, UpdateSeeder::class, DatabaseSeeder::class],
                "{$seeder} must not be in system.update_seeders.",
            );
    }
});

test('the demo seeders are seeders that an update or the kit seeders do not already run', function (): void {
    expect(config('system.demo_seeders'))->toBeArray();

    foreach (config('system.demo_seeders') as $seeder) {
        expect(is_subclass_of($seeder, Seeder::class))->toBeTrue("{$seeder} in system.demo_seeders must be a class that extends ".Seeder::class.'.')
            ->and($seeder)->not->toBeIn(
                [GeographySeeder::class, UserSeeder::class, PermissionSeeder::class, RoleSeeder::class, UpdateSeeder::class, DatabaseSeeder::class],
                "{$seeder} must not be in system.demo_seeders.",
            )
            ->and($seeder)->not->toBeIn(config('system.update_seeders'), "{$seeder} must not be in system.update_seeders.");
    }
});
