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

test('a closed parent shows the total of its children and hides it while open', function (): void {
    Route::get('/browser/navigation/total', fn (): string => Blade::render(<<<'BLADE'
        <x-layouts::guest>
            <flux:sidebar>
                {{ $item->render($style) }}
            </flux:sidebar>
        </x-layouts::guest>
        BLADE, [
        'item' => Item::make(label: 'Reports', icon: 'chart-bar', children: [
            Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3),
            Item::make(label: 'Payroll', href: 'https://example.com/payroll', badge: 2),
        ]),
        'style' => Style::Sidebar,
    ]))->middleware('web');

    $page = visit('/browser/navigation/total');

    expect($page->script(browserScript(<<<'SCRIPT'
        const button = document.querySelector('[data-flux-sidebar-group] > button');
        const total = button.querySelector('[data-navigation-total]');
        const steps = [await until(() => total.checkVisibility()) && total.textContent.trim()];

        button.click();
        steps.push(await until(() => button.hasAttribute('data-open') && ! total.checkVisibility()));

        button.click();
        steps.push(await until(() => ! button.hasAttribute('data-open') && total.checkVisibility()));

        return steps;
        SCRIPT)))->toBe(['5', true, true]);

    $page->assertNoJavaScriptErrors();
});

test('a top bar dropdown hides the total of its children while open without moving the bar', function (): void {
    Route::get('/browser/navigation/topbar-total', fn (): string => Blade::render(<<<'BLADE'
        <x-layouts::guest>
            <flux:navbar>
                {{ $item->render($style) }}
                <flux:navbar.item href="https://example.com/inbox">Inbox</flux:navbar.item>
            </flux:navbar>
        </x-layouts::guest>
        BLADE, [
        'item' => Item::make(label: 'Reports', children: [
            Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3),
        ]),
        'style' => Style::Topbar,
    ]))->middleware('web');

    $page = visit('/browser/navigation/topbar-total');

    expect($page->script(browserScript(<<<'SCRIPT'
        const total = document.querySelector('[data-navigation-total]');
        const trigger = total.closest('[data-flux-navbar-items]');
        const next = document.querySelector('[data-flux-navbar-items][href="https://example.com/inbox"]');
        const steps = [await until(() => getComputedStyle(total).visibility === 'visible') && total.textContent.trim()];
        const left = next.getBoundingClientRect().left;

        trigger.click();
        steps.push(await until(() => trigger.hasAttribute('data-open') && getComputedStyle(total).visibility === 'hidden'));
        steps.push(next.getBoundingClientRect().left === left);

        trigger.click();
        steps.push(await until(() => ! trigger.hasAttribute('data-open') && getComputedStyle(total).visibility === 'visible'));

        return steps;
        SCRIPT)))->toBe(['3', true, true, true]);

    $page->assertNoJavaScriptErrors();
});
