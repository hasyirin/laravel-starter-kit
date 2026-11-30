<?php

declare(strict_types=1);

use App\Domain\Shared\Documentation\Sections\PermissionMatrix;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use Tests\Fixtures\Seeders\AuditorRoleSeeder;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

test('the matrix marks the permissions of each seeded role', function (): void {
    config([
        'system.roles.system-admin' => 'system-admin',
        'system.permissions.bypass-authorization' => 'bypass-authorization',
    ]);
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class, AuditorRoleSeeder::class]);

    expect(new PermissionMatrix()->render([]))
        ->toMatch('/^\| Permission +\| user\/roles\.auditor +\| System Administrator +\|$/m')
        ->toMatch('/^\| `system\.access` +\| +\| ✓ +\|$/m')
        ->toMatch('/^\| `internal\.controls\.roles\.delete` +\| +\| ✓ +\|$/m')
        ->toMatch('/^\| `internal\.access` +\| ✓ +\| ✓ +\|$/m')
        ->toEndWith('A role with `bypass-authorization` passes every check.');
});

test('the matrix has no bypass note when no role bypasses the checks', function (): void {
    $this->seed([PermissionSeeder::class, AuditorRoleSeeder::class]);

    expect(new PermissionMatrix()->render([]))->not->toContain('passes every check');
});
