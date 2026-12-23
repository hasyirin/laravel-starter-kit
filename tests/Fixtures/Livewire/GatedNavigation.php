<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire;

use App\Livewire\Components\Navigation;
use App\Livewire\Components\Navigation\Group;
use App\Livewire\Components\Navigation\Item;
use App\Livewire\Components\Navigation\Spacer;

class GatedNavigation extends Navigation
{
    /**
     * @return array<Group|Spacer|Item>
     */
    protected function items(): array
    {
        return [
            Item::make(label: 'Reports', href: 'https://example.com/reports', disabled: $this->unverified()),
        ];
    }
}
