<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire\Tabs;

use App\Livewire\Components\Tab;

class DottedTabsPage extends TabsPage
{
    /**
     * @return list<Tab>
     */
    public function tabs(): array
    {
        $tabs = parent::tabs();

        collect($tabs)
            ->filter(fn (Tab $tab): bool => in_array($tab->slug(), ['owner', 'notes'], true))
            ->each(fn (Tab $tab): Tab => $tab->dot('New'));

        return $tabs;
    }
}
