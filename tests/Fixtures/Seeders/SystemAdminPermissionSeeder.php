<?php

declare(strict_types=1);

namespace Tests\Fixtures\Seeders;

use App\Domain\Shared\Permission\Models\Role;
use Illuminate\Database\Seeder;

class SystemAdminPermissionSeeder extends Seeder
{
    public function run(): void
    {
        Role::findByName(config('system.roles.system-admin'))->givePermissionTo('system.access');
    }
}
