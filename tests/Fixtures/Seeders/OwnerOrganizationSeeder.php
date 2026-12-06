<?php

declare(strict_types=1);

namespace Tests\Fixtures\Seeders;

use App\Domain\Shared\Organization\Seeders\OrganizationSeeder;

class OwnerOrganizationSeeder extends OrganizationSeeder
{
    public function data(): array
    {
        return [
            [
                'code' => 'OWNER',
                'name' => 'Owner Organization',
                'owner' => true,
                'branches' => [
                    ['code' => 'HQ', 'name' => 'Headquarters', 'owner' => true],
                ],
                'departments' => [
                    [
                        'code' => 'MAIN',
                        'name' => 'Main Department',
                        'owner' => true,
                        'positions' => [
                            ['name' => 'Manager'],
                        ],
                    ],
                ],
                'positions' => [
                    ['name' => 'Chief Executive Officer'],
                ],
            ],
        ];
    }
}
