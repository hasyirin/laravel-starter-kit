<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Livewire\Components\Tab;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Livewire;

trait InteractsWithTabs
{
    public string $tab = '';

    /**
     * @var list<string>
     */
    #[Locked]
    public array $visitedTabs = [];

    #[Locked]
    public string $defaultTabSlug = '';

    private ?string $tabBeforeUpdate = null;

    /**
     * @var array{visible: list<Tab>, available: list<Tab>, current: ?Tab, panels: list<Tab>}|null
     */
    private ?array $tabState = null;

    /**
     * @return list<Tab>
     */
    abstract public function tabs(): array;

    public function queryTabAs(): string
    {
        return 'tab';
    }

    /**
     * @return array{tab: array{as: string, history: bool, except: string}}
     */
    public function queryStringInteractsWithTabs(): array
    {
        return [
            'tab' => [
                'as' => $this->queryTabAs(),
                'history' => true,
                'except' => '',
            ],
        ];
    }

    public function mountInteractsWithTabs(): void
    {
        $availableTabs = $this->availableTabs();
        $tab = $this->findTab($availableTabs, $this->tab) ?? $this->resolveDefaultTab($availableTabs);

        if ($tab === null) {
            abort_unless($this->rendersWithoutTabs(), 404);

            return;
        }

        $this->selectTab($availableTabs, $tab);
    }

    public function updatingInteractsWithTabs(string $property): void
    {
        if ($property === 'tab') {
            $this->tabBeforeUpdate = $this->tab;
        }
    }

    public function updatedInteractsWithTabs(string $property): void
    {
        if ($property !== 'tab') {
            return;
        }

        $availableTabs = $this->availableTabs();
        $tab = $this->resolveTab($availableTabs, $this->tab);

        if ($tab === null) {
            $this->tab = $this->tabBeforeUpdate ?? '';
            $this->forgetTabState();

            return;
        }

        $this->selectTab($availableTabs, $tab);
    }

    public function switchTab(string $slug): void
    {
        $availableTabs = $this->availableTabs();
        $tab = $this->findTab($availableTabs, $slug);

        if ($tab !== null) {
            $this->selectTab($availableTabs, $tab);
        }
    }

    #[Computed]
    public function currentTab(): ?Tab
    {
        return $this->tabState()['current'];
    }

    public function renderingInteractsWithTabs(View $view): void
    {
        $this->forgetTabState();

        $tabState = $this->tabState();
        $currentTab = $tabState['current'];

        if ($currentTab !== null) {
            $this->tab = $this->storedSlug($tabState['available'], $currentTab);
            $this->rememberKeptAliveTab($currentTab);
        }

        $availableSlugs = collect($tabState['available'])->map(fn (Tab $tab): string => $tab->slug());
        $this->visitedTabs = array_values(collect($this->visitedTabs)->intersect($availableSlugs)->all());
        $this->defaultTabSlug = $this->resolveDefaultTab($tabState['available'])?->slug() ?? '';

        $view->with([
            'tabs' => $tabState['visible'],
            'currentTab' => $currentTab,
            'queryTabAs' => $this->queryTabAs(),
            'tabPanels' => $tabState['panels'],
        ]);
    }

    /**
     * @return list<Tab>
     */
    protected function availableTabs(): array
    {
        return $this->partitionTabs()['available'];
    }

    protected function rendersWithoutTabs(): bool
    {
        return false;
    }

    protected function defaultTab(): ?string
    {
        return null;
    }

    /**
     * @return array{visible: list<Tab>, available: list<Tab>}
     */
    private function partitionTabs(): array
    {
        $visibleTabs = [];
        $availableTabs = [];

        foreach ($this->tabs() as $tab) {
            if (! $tab->isVisible()) {
                continue;
            }

            $visibleTabs[] = $tab;

            if (! $tab->isDisabled()) {
                $availableTabs[] = $tab;
            }
        }

        return ['visible' => $visibleTabs, 'available' => $availableTabs];
    }

    /**
     * @return array{visible: list<Tab>, available: list<Tab>, current: ?Tab, panels: list<Tab>}
     */
    private function tabState(): array
    {
        if ($this->tabState !== null) {
            return $this->tabState;
        }

        ['visible' => $visibleTabs, 'available' => $availableTabs] = $this->partitionTabs();
        $defaultTab = $this->resolveDefaultTab($availableTabs);
        $currentTab = $this->resolveTab($availableTabs, $this->tab) ?? $defaultTab;
        $pageUrl = Livewire::originalUrl();
        $pageQuery = $this->pageQueryString();

        foreach ($visibleTabs as $tab) {
            $default = $tab === $defaultTab;

            $tab->url($this->tabUrl($pageUrl, $pageQuery, $default ? null : $tab->slug()))->markDefault($default);
        }

        $panels = array_values(collect($availableTabs)
            ->filter(fn (Tab $tab): bool => $tab === $currentTab || ($tab->keptAlive() && in_array($tab->slug(), $this->visitedTabs, true)))
            ->all());

        return $this->tabState = [
            'visible' => $visibleTabs,
            'available' => $availableTabs,
            'current' => $currentTab,
            'panels' => $panels,
        ];
    }

    private function forgetTabState(): void
    {
        $this->tabState = null;

        unset($this->currentTab);
    }

    /**
     * @param  list<Tab>  $availableTabs
     */
    private function selectTab(array $availableTabs, Tab $tab): void
    {
        $this->tab = $this->storedSlug($availableTabs, $tab);
        $this->rememberKeptAliveTab($tab);
        $this->forgetTabState();
    }

    /**
     * @param  list<Tab>  $availableTabs
     */
    private function storedSlug(array $availableTabs, Tab $tab): string
    {
        return $tab->slug() === $this->resolveDefaultTab($availableTabs)?->slug() ? '' : $tab->slug();
    }

    /**
     * @param  list<Tab>  $availableTabs
     */
    private function resolveTab(array $availableTabs, string $slug): ?Tab
    {
        return $slug === '' ? $this->resolveDefaultTab($availableTabs) : $this->findTab($availableTabs, $slug);
    }

    /**
     * @param  list<Tab>  $availableTabs
     */
    private function resolveDefaultTab(array $availableTabs): ?Tab
    {
        return $this->findTab($availableTabs, $this->defaultTab() ?? '') ?? $availableTabs[0] ?? null;
    }

    /**
     * @param  list<Tab>  $availableTabs
     */
    private function findTab(array $availableTabs, string $slug): ?Tab
    {
        foreach ($availableTabs as $tab) {
            if ($tab->slug() === $slug) {
                return $tab;
            }
        }

        return null;
    }

    private function rememberKeptAliveTab(Tab $tab): void
    {
        if ($tab->keptAlive() && ! in_array($tab->slug(), $this->visitedTabs, true)) {
            $this->visitedTabs[] = $tab->slug();
        }
    }

    private function pageQueryString(): string
    {
        if (! Livewire::isLivewireRequest()) {
            return request()->server->getString('QUERY_STRING');
        }

        return (string) parse_url((string) request()->header('Referer'), PHP_URL_QUERY);
    }

    private function tabUrl(string $pageUrl, string $pageQuery, ?string $slug): string
    {
        $key = $this->queryTabAs();

        $pairs = collect(explode('&', $pageQuery))
            ->filter(fn (string $pair): bool => $pair !== '' && urldecode(explode('=', $pair, 2)[0]) !== $key);

        if ($slug !== null) {
            $pairs->push(rawurlencode($key).'='.rawurlencode($slug));
        }

        return $pairs->isEmpty() ? $pageUrl : $pageUrl.'?'.$pairs->implode('&');
    }
}
