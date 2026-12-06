<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use Faker\Generator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Tests\Fixtures\Seeders\AdminUserSeeder;
use Tests\Fixtures\Seeders\AuditorUserSeeder;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

beforeEach(function (): void {
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class]);
});

test('seeding creates the users in its data', function (): void {
    $this->seed(AdminUserSeeder::class);

    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseHas('users', ['name' => 'Super Admin', 'email' => 'admin@example.com']);
    $this->assertDatabaseHas('users', ['name' => 'Admin', 'email' => 'it@example.com']);
});

test('seeding gives each user a verified email, no phone, and the password password', function (): void {
    $this->seed(AdminUserSeeder::class);

    User::query()->get()->each(function (User $user): void {
        expect($user->email_verified_at)->not->toBeNull()
            ->and($user->phone)->toBeNull()
            ->and(Hash::check('password', $user->password))->toBeTrue();
    });
});

test('seeding works without Faker', function (): void {
    $missing = fn (): never => throw new RuntimeException('Faker is not installed.');
    app()->bind(Generator::class, $missing);
    app()->bind(Generator::class.':'.config('app.faker_locale'), $missing);

    $this->seed(AdminUserSeeder::class);

    $this->assertDatabaseCount('users', 2);
});

test('seeding skips a user whose email already exists', function (): void {
    User::factory()->create(['name' => 'Existing User', 'email' => 'admin@example.com']);

    $this->seed(AdminUserSeeder::class);

    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseHas('users', ['name' => 'Existing User', 'email' => 'admin@example.com']);
    $this->assertDatabaseHas('users', ['name' => 'Admin', 'email' => 'it@example.com']);
    expect(User::query()->where('email', 'admin@example.com')->sole()->profile)->toBeNull();
});

test('seeding with model events off gives a user the roles in their data', function (): void {
    $role = config()->string('system.roles.system-admin');

    Model::withoutEvents(fn () => $this->seed(AdminUserSeeder::class));

    expect(User::query()->where('email', 'admin@example.com')->sole()->hasRole($role))->toBeTrue()
        ->and(User::query()->where('email', 'it@example.com')->sole()->hasRole($role))->toBeFalse();
});

test('seeding gives a user the permissions in their data', function (): void {
    $this->seed(AuditorUserSeeder::class);

    expect(User::query()->where('email', 'auditor@example.com')->sole()->profile?->getPermissionNames()->sort()->values()->all())
        ->toBe(['system.access', 'system.horizon.view']);
});

test('seeding the database with model events off gives a user the system-admin role', function (): void {
    $role = config()->string('system.roles.system-admin');

    $this->seed();

    expect(User::query()->with('profile.roles')->get()->contains(fn (User $user): bool => $user->hasRole($role)))->toBeTrue();
});
