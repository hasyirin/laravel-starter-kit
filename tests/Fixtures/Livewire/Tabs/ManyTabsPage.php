<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire\Tabs;

use App\Livewire\Component;
use App\Livewire\Components\Tab;
use App\Livewire\Concerns\InteractsWithTabs;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;

#[Layout('layouts.guest')]
class ManyTabsPage extends Component
{
    use InteractsWithTabs;

    public string $bar = 'underline';

    public bool $lateFont = false;

    public function mount(string $bar = 'underline'): void
    {
        $this->bar = $bar;
    }

    /**
     * @return list<Tab>
     */
    public function tabs(): array
    {
        return array_values(collect(range(1, 8))
            ->map(fn (int $number): Tab => Tab::make("tab-{$number}")
                ->label("Section {$number}")
                ->content(fn (): View => view()->file(__DIR__.'/notes.blade.php'))
                ->params(['source' => 'tab', 'heading' => "Section {$number}"]))
            ->all());
    }

    public function openLast(): void
    {
        $this->switchTab('tab-8');
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @if($lateFont)
                    <style>
                        @@font-face { font-family: "Late Tabs Font"; src: url("/browser/late-font") format("woff2"); font-display: swap; size-adjust: 140%; }
                        [data-tab] { font-family: "Late Tabs Font", sans-serif; }
                    </style>
                @endif

                @if($bar === 'navbar')
                    <x-tabs.navbar :$tabs :$currentTab :query-as="$queryTabAs" />
                @elseif($bar === 'dialog')
                    <dialog wire:ignore.self>
                        <x-tabs :$tabs :$currentTab :query-as="$queryTabAs" />
                    </dialog>
                @else
                    <x-tabs :$tabs :$currentTab :query-as="$queryTabAs" :variant="$bar === 'underline' ? null : $bar" />
                @endif

                <button type="button" wire:click="openLast" data-open-last>Open the last tab</button>

                <x-tabs.content :panels="$tabPanels" :$currentTab />
            </div>
            BLADE;
    }
}
