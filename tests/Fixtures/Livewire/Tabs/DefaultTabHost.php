<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire\Tabs;

use App\Livewire\Components\Tab;
use App\Livewire\Pages\Local\Examples\TabPanel;

class DefaultTabHost extends TabsPage
{
    public ?string $defaultSlug = null;

    /**
     * @return list<Tab>
     */
    public function tabs(): array
    {
        $tabs = parent::tabs();

        collect($tabs)
            ->filter(fn (Tab $tab): bool => $tab->slug() === 'documents')
            ->each(fn (Tab $tab): Tab => $tab->content(TabPanel::class)->params(['label' => 'Documents']));

        return $tabs;
    }

    protected function defaultTab(): ?string
    {
        return $this->defaultSlug;
    }
}
