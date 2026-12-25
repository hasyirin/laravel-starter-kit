<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire\Tabs;

use App\Livewire\Component;
use App\Livewire\Components\Tab;
use Livewire\Attributes\Layout;

#[Layout('layouts.guest')]
class ManualTabsPage extends Component
{
    public string $tab = '';

    /**
     * @return list<Tab>
     */
    public function panels(): array
    {
        return [
            Tab::make('documents')->content(DocumentsPanel::class)->keepAlive()->markDefault(),
            Tab::make('owner')->content(OwnerPanel::class),
        ];
    }

    public function currentTab(): Tab
    {
        return collect($this->panels())->first(fn (Tab $tab): bool => $tab->slug() === ($this->tab ?: 'documents')) ?? $this->panels()[0];
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-tabs.content :panels="$this->panels()" :current-tab="$this->currentTab()" />
            </div>
            BLADE;
    }
}
