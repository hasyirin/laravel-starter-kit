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
        ->toMatch('/^\| Permission +\| Label +\| user\/roles\.auditor +\| System Administrator +\|$/m')
        ->toMatch('/^\| `system\.access` +\| System > Access +\| +\| ✓ +\|$/m')
        ->toMatch('/^\| `internal\.controls\.roles\.delete` +\| Internal > Controls > Roles > Delete +\| +\| ✓ +\|$/m')
        ->toMatch('/^\| `internal\.access` +\| Internal > Access +\| ✓ +\| ✓ +\|$/m')
        ->toEndWith('A role with `bypass-authorization` passes every check.');
});

test('the matrix has no bypass note when no role bypasses the checks', function (): void {
    $this->seed([PermissionSeeder::class, AuditorRoleSeeder::class]);

    expect(new PermissionMatrix()->render([]))->not->toContain('passes every check');
});

test('the label column names the segments and the ability of each permission in the language of the section', function (string $language, string $header, string $roles, string $bypass, string $bypassNote): void {
    config([
        'system.roles.system-admin' => 'system-admin',
        'system.permissions.bypass-authorization' => 'bypass-authorization',
    ]);
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class]);
    app()->setLocale($language);

    expect(new PermissionMatrix()->render(['language' => $language]))
        ->toMatch("/^\\| {$header} +\\| Label +\\|/m")
        ->toMatch("/^\\| `internal\\.controls\\.users\\.update-roles` +\\| {$roles} +\\| ✓ +\\|$/m")
        ->toMatch("/^\\| `bypass-authorization` +\\| {$bypass} +\\| ✓ +\\|$/m")
        ->toEndWith($bypassNote);
})->with([
    'English' => ['en', 'Permission', 'Internal > Controls > Users > Update roles', 'Bypass authorization', 'A role with `bypass-authorization` passes every check.'],
    'Malay' => ['ms', 'Akses', 'Dalaman > Kawalan > Pengguna > Kemas kini peranan', 'Akses penuh', 'Peranan dengan `bypass-authorization` melepasi setiap semakan.'],
]);
