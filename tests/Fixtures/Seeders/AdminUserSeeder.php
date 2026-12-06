<?php

declare(strict_types=1);

namespace Tests\Fixtures\Seeders;

use App\Domain\User\Seeders\UserSeeder;

class AdminUserSeeder extends UserSeeder
{
    public function data(): array
    {
        return [
            [
                'name' => 'Super Admin',
                'email' => 'admin@example.com',
                'roles' => [config('system.roles.system-admin')],
            ],
            [
                'name' => 'Admin',
                'email' => 'it@example.com',
            ],
        ];
    }
}
