<?php

declare(strict_types=1);

namespace App\Livewire\Layouts\App;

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
            Item::make(label: (string) __('navigation.dashboard'), icon: 'home', route: Area::App->homeRoute(), disabled: $this->unverified()),
            Spacer::make(),
            Item::make(label: (string) __('navigation.internal'), icon: 'briefcase', route: 'internal.dashboard', accessible: config('system.permissions.internal.access'), disabled: $this->unverified()),
            Item::make(label: (string) __('navigation.system'), icon: 'shield-check', route: 'system.dashboard', accessible: config('system.permissions.system.access'), disabled: $this->unverified()),
            Item::make(label: (string) __('navigation.docs'), icon: 'book-open', route: 'docs.components', accessible: app()->isLocal()),
        ];
    }
}
