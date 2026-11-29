<?php

declare(strict_types=1);

namespace App\Livewire\Layouts\Internal;

use App\Domain\Shared\Geography\Models\Country;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\User\Models\User;
use App\Http\Enums\Area;
use App\Livewire\Components\Navigation as BaseNavigation;
use App\Livewire\Components\Navigation\Group;
use App\Livewire\Components\Navigation\Item;
use App\Livewire\Components\Navigation\Spacer;

class Navigation extends BaseNavigation
{
    /** @return array<Group|Spacer|Item> */
    protected function items(): array
    {
        return [
            Item::make(label: (string) __('navigation.dashboard'), icon: 'home', route: 'internal.dashboard'),
            Item::make(label: (string) __('navigation.controls'), icon: 'adjustments-horizontal', children: [
                Item::make(label: (string) __('navigation.users'), icon: 'users', route: 'internal.controls.users.index', active: 'internal.controls.users.*', accessible: ['viewAny', User::class]),
                Item::make(label: (string) __('navigation.roles'), icon: 'shield-check', route: 'internal.controls.roles.index', active: 'internal.controls.roles.*', accessible: ['viewAny', Role::class]),
                Item::make(label: (string) __('navigation.organizations'), icon: 'building-office-2', route: 'internal.controls.organizations.index', active: 'internal.controls.organizations.*', accessible: ['viewAny', Organization::class]),
                Item::make(label: (string) __('navigation.geography'), icon: 'globe-alt', route: 'internal.controls.geography.index', active: 'internal.controls.geography.*', accessible: ['viewAny', Country::class]),
            ]),
            Spacer::make(),
            Item::make(label: (string) __('navigation.system'), icon: 'shield-check', route: 'system.dashboard', accessible: config('system.permissions.system.access')),
            Item::make(label: (string) __('navigation.app'), icon: 'arrow-uturn-left', route: Area::App->homeRoute()),
            Item::make(label: (string) __('navigation.docs'), icon: 'book-open', route: 'docs.components', accessible: app()->isLocal()),
        ];
    }
}
