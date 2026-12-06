<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\Shared\Permission\Seeders\RoleSeeder;
use Tests\Fixtures\Seeders\AuditorRoleSeeder;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

beforeEach(function (): void {
    config([
        'system.roles.system-admin' => 'system-admin',
        'system.permissions.bypass-authorization' => 'bypass-authorization',
    ]);
    $this->seed(PermissionSeeder::class);
});

test('seeding creates the system-admin role as a system role, with only the bypass-authorization permission', function (): void {
    $this->seed(RoleSeeder::class);

    expect(Role::findByName('system-admin')->is_system)->toBeTrue()
        ->and(Role::findByName('system-admin')->permissions->pluck('name')->all())->toBe(['bypass-authorization']);
});

test('seeding gives the system-admin role the bypass permission that the config names', function (): void {
    config(['system.permissions.bypass-authorization' => 'skip-authorization']);
    $this->seed(PermissionSeeder::class);

    $this->seed(RoleSeeder::class);

    expect(Role::findByName('system-admin')->permissions->pluck('name')->all())->toBe(['skip-authorization']);
});

test('seeding leaves out permissions that match an except pattern', function (): void {
    config(['system.permissions' => [
        'internal' => [
            'access' => 'internal.access',
            'controls' => [
                'users' => [
                    'view' => 'internal.controls.users.view',
                    'update' => 'internal.controls.users.update',
                    'update-roles' => 'internal.controls.users.update-roles',
                    'delete' => 'internal.controls.users.delete',
                ],
                'roles' => [
                    'view' => 'internal.controls.roles.view',
                    'update-permissions' => 'internal.controls.roles.update-permissions',
                    'delete' => 'internal.controls.roles.delete',
                ],
                'letterheads' => [
                    'view' => 'internal.controls.letterheads.view',
                    'delete' => 'internal.controls.letterheads.delete',
                ],
            ],
        ],
        'system' => [
            'access' => 'system.access',
        ],
    ]]);
    $this->seed(PermissionSeeder::class);

    $this->seed(AuditorRoleSeeder::class);

    expect(Role::findByName('auditor')->permissions->pluck('name')->sort()->values()->all())->toBe([
        'internal.access',
        'internal.controls.letterheads.view',
        'internal.controls.roles.update-permissions',
        'internal.controls.roles.view',
        'internal.controls.users.update',
        'internal.controls.users.view',
    ]);
});

test('seeding keeps permissions that were given to a role later', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    Role::findByName('system-admin')->givePermissionTo('system.access');

    $this->seed(SystemAdminRoleSeeder::class);

    expect(Role::findByName('system-admin')->hasPermissionTo('system.access'))->toBeTrue();
});

test('seeding reuses an existing role with the same name', function (): void {
    Role::query()->create(['name' => 'system-admin']);

    $this->seed(SystemAdminRoleSeeder::class);

    expect(Role::query()->where('name', 'system-admin')->count())->toBe(1)
        ->and(Role::findByName('system-admin')->is_system)->toBeTrue()
        ->and(Role::findByName('system-admin')->permissions)->toHaveCount(1);
});
