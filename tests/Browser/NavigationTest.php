<?php

declare(strict_types=1);

use App\Livewire\Components\Navigation\Item;
use App\Livewire\Components\Navigation\Style;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

test('a disabled item in the collapsed sidebar shows its label on hover', function (): void {
    Route::get('/browser/navigation', fn (): string => Blade::render(<<<'BLADE'
        <x-layouts::guest>
            <flux:sidebar collapsible>
                <flux:sidebar.header>
                    <flux:sidebar.collapse />
                </flux:sidebar.header>

                {{ $item->render($style) }}
            </flux:sidebar>
        </x-layouts::guest>
        BLADE, [
        'item' => Item::make(label: 'Reports', icon: 'home', route: 'settings', disabled: true),
        'style' => Style::Sidebar,
    ]))->middleware('web');

    $page = visit('/browser/navigation');

    expect($page->script(browserScript(<<<'SCRIPT'
        const tooltip = document.querySelector('[data-flux-sidebar-item][disabled]').closest('ui-tooltip').querySelector('[data-flux-tooltip-content]');

        document.querySelector('[data-flux-sidebar-collapse] button').click();

        return await until(() => document.querySelector('[data-flux-sidebar]').hasAttribute('data-flux-sidebar-collapsed-desktop'))
            && ! tooltip.matches(':popover-open');
        SCRIPT)))->toBeTrue();

    $page->hover('[data-flux-sidebar-item][disabled]');

    expect($page->script(browserScript(<<<'SCRIPT'
        const tooltip = document.querySelector('[data-flux-sidebar-item][disabled]').closest('ui-tooltip').querySelector('[data-flux-tooltip-content]');

        return await until(() => tooltip.matches(':popover-open') && tooltip.checkVisibility()) && tooltip.textContent.trim();
        SCRIPT)))->toBe('Reports');
});
