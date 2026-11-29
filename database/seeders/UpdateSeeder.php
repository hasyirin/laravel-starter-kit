<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\Shared\Permission\Seeders\RoleSeeder;
use Illuminate\Database\Seeder;

class UpdateSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            ...config('system.update_seeders'),
        ]);
    }
}
