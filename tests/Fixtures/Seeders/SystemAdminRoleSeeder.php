<?php

declare(strict_types=1);

namespace Tests\Fixtures\Seeders;

use App\Domain\Shared\Permission\Seeders\RoleSeeder;

class SystemAdminRoleSeeder extends RoleSeeder
{
    public function data(): array
    {
        return [
            config('system.roles.system-admin') => [
                'permissions' => [config()->string('system.permissions.bypass-authorization')],
                'except' => [],
            ],
        ];
    }
}
