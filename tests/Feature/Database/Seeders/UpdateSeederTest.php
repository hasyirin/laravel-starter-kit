<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Models\Permission;
use App\Domain\Shared\Permission\Models\Role;
use Database\Seeders\UpdateSeeder;
use Tests\Fixtures\Seeders\SystemAdminPermissionSeeder;

test('the update seeder seeds the permissions and the roles', function (): void {
    $this->seed(UpdateSeeder::class);

    expect(Permission::query()->where('name', config()->string('system.permissions.bypass-authorization'))->exists())->toBeTrue()
        ->and(Role::query()->where('name', config()->string('system.roles.system-admin'))->exists())->toBeTrue();
});

test('the update seeder runs the configured seeders after the permissions and the roles', function (): void {
    config(['system.update_seeders' => [SystemAdminPermissionSeeder::class]]);

    $this->seed(UpdateSeeder::class);

    expect(Role::findByName(config()->string('system.roles.system-admin'))->permissions->pluck('name')->all())->toContain('system.access');
});
