<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Local\Examples;

use App\Livewire\Component;
use App\Livewire\Components\Tab;
use App\Livewire\Concerns\InteractsWithTabs;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class Tabs extends Component
{
    use InteractsWithTabs;

    #[Locked]
    public string $queryAs = 'tab';

    #[Locked]
    public TabBarType $bar = TabBarType::Tabs {
        // Livewire puts a tag attribute, such as bar="card", into the property as a string.
        set(TabBarType|string $bar) => is_string($bar) ? TabBarType::from($bar) : $bar;
    }

    #[Locked]
    public ?string $variant = null;

    #[Locked]
    public bool $strip = false;

    #[Locked]
    public bool $nested = false;

    #[Locked]
    public string $orientation = 'horizontal';

    /**
     * @var array<string, mixed>
     */
    #[Locked]
    public array $contentParams = [];

    #[Locked]
    public ?string $ariaLabel = null;

    public function queryTabAs(): string
    {
        return $this->queryAs;
    }

    /**
     * @return list<Tab>
     */
    public function tabs(): array
    {
        return array_values(collect([
            Tab::make('profile')
                ->label((string) __('docs.examples.tabs.profile'))
                ->icon('user')
                ->dot((string) __('docs.examples.tabs.profile_dot'), 'red')
                ->content(TabPanel::class)
                ->params(['label' => __('docs.examples.tabs.display_name')])
                ->keepAlive(),
            Tab::make('notes')
                ->label((string) __('docs.examples.tabs.notes'))
                ->icon('pencil-square')
                ->badge('3')
                ->content(TabPanel::class)
                ->params(['label' => __('docs.examples.tabs.note')]),
            $this->nested ? Tab::make('settings')
                ->label((string) __('docs.examples.tabs.settings'))
                ->icon('cog-6-tooth')
                ->content(self::class)
                ->params(['queryAs' => "{$this->queryAs}-settings"]) : null,
            Tab::make('billing')
                ->label((string) __('docs.examples.tabs.billing'))
                ->icon('credit-card')
                ->disabled(true)
                ->tooltip(disabled: (string) __('docs.examples.tabs.billing_disabled')),
        ])->filter()->all());
    }

    public function render(): View
    {
        return view('livewire.pages.local.examples.tabs');
    }
}
