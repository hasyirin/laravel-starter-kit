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
        const button = document.querySelector('[data-flux-sidebar-group] > ui-tooltip > button');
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

function longLabelsNavigationPage(string $marker = ''): string
{
    return Blade::render(<<<'BLADE'
        <x-layouts::guest>
            <flux:sidebar collapsible>
                <flux:sidebar.header>
                    <flux:sidebar.collapse />
                </flux:sidebar.header>

                @foreach($items as $item)
                    {{ $item->render($style) }}
                @endforeach

                <a href="/browser/navigation/labels/second" wire:navigate data-test="next">Next</a>
            </flux:sidebar>

            <div data-page="{{ $marker }}"></div>
        </x-layouts::guest>
        BLADE, [
        'items' => [
            Item::make(label: 'Inbox', icon: 'inbox', href: 'https://example.com/inbox'),
            Item::make(label: 'Applications for the renewal of business premises licences', icon: 'document', href: 'https://example.com/long', badge: 3),
            Item::make(label: 'Reports', children: [
                Item::make(label: 'Reports of the annual audit for every department and branch', href: 'https://example.com/long-child'),
            ]),
            Item::make(label: 'Approved and rejected applications of the last financial year', children: [
                Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 2),
            ]),
            Item::make(label: 'Archived applications of businesses that closed before the last review', icon: 'archive-box', href: 'https://example.com/archive', disabled: true),
        ],
        'marker' => $marker,
        'style' => Style::Sidebar,
    ]);
}

function navigationLabelSelector(string $label): string
{
    return sprintf('[data-navigation-label]:text-is("%s")', $label);
}

function navigationLabelTooltipScript(string $label): string
{
    return browserScript(<<<SCRIPT
        const label = [...document.querySelectorAll('[data-navigation-label]')].find((element) => element.textContent.trim() === '{$label}');
        const tooltip = label.closest('ui-tooltip').querySelector(':scope > [data-flux-tooltip-content]');

        if (! await until(() => tooltip.matches(':popover-open'))) {
            return 'closed';
        }

        return tooltip.checkVisibility() ? tooltip.textContent.trim() : 'hidden';
        SCRIPT);
}

beforeEach(function (): void {
    config(['system.navigation.wrap_labels' => false]);
    Route::get('/browser/navigation/labels', fn (): string => longLabelsNavigationPage())->middleware('web');
    Route::get('/browser/navigation/labels/second', fn (): string => longLabelsNavigationPage('second'))->middleware('web');
});

test('a cut label shows its full label in a tooltip, and a label that fits shows none', function (string $label, string $shown): void {
    $page = visit('/browser/navigation/labels');

    $page->hover(navigationLabelSelector($label));

    expect($page->script(navigationLabelTooltipScript($label)))->toBe($shown);

    $page->assertNoJavaScriptErrors();
})->with([
    'a cut leaf' => ['Applications for the renewal of business premises licences', 'Applications for the renewal of business premises licences'],
    'a leaf that fits' => ['Inbox', 'hidden'],
    'a cut heading' => ['Approved and rejected applications of the last financial year', 'Approved and rejected applications of the last financial year'],
    'a heading that fits' => ['Reports', 'hidden'],
    'a cut disabled leaf' => ['Archived applications of businesses that closed before the last review', 'Archived applications of businesses that closed before the last review'],
]);

test('the tooltip of a cut label hides when the pointer leaves', function (): void {
    $page = visit('/browser/navigation/labels');

    $page->hover(navigationLabelSelector('Applications for the renewal of business premises licences'));

    expect($page->script(navigationLabelTooltipScript('Applications for the renewal of business premises licences')))->toBe('Applications for the renewal of business premises licences');

    $page->hover(navigationLabelSelector('Inbox'));

    expect($page->script(browserScript(<<<'SCRIPT'
        const tooltip = document.querySelector('a[href="https://example.com/long"]').closest('ui-tooltip').querySelector(':scope > [data-flux-tooltip-content]');

        return await until(() => ! tooltip.matches(':popover-open')) && tooltip.closest('ui-tooltip').hasAttribute('data-label-cut') && ! tooltip.checkVisibility();
        SCRIPT)))->toBeTrue();
});

test('keyboard focus on a cut label shows its tooltip', function (): void {
    $page = visit('/browser/navigation/labels');

    $page->keys('a[href="https://example.com/inbox"]', 'Tab');

    expect($page->script('() => document.activeElement.getAttribute("href")'))->toBe('https://example.com/long')
        ->and($page->script(navigationLabelTooltipScript('Applications for the renewal of business premises licences')))->toBe('Applications for the renewal of business premises licences');
});

test('a cut child label shows its tooltip after its parent opens', function (): void {
    $page = visit('/browser/navigation/labels');

    $page->click(navigationLabelSelector('Reports'));
    $page->hover(navigationLabelSelector('Reports of the annual audit for every department and branch'));

    expect($page->script(navigationLabelTooltipScript('Reports of the annual audit for every department and branch')))->toBe('Reports of the annual audit for every department and branch');
});

test('a cut label still shows its tooltip after a wire:navigate visit', function (): void {
    $page = visit('/browser/navigation/labels');

    expect($page->script(browserScript(<<<'SCRIPT'
        window.beforeVisit = true;
        document.querySelector('[data-test="next"]').click();

        return await until(() => document.querySelector('[data-page="second"]') !== null) && window.beforeVisit === true;
        SCRIPT)))->toBeTrue();

    $page->hover(navigationLabelSelector('Applications for the renewal of business premises licences'));

    expect($page->script(navigationLabelTooltipScript('Applications for the renewal of business premises licences')))->toBe('Applications for the renewal of business premises licences');
});

test('a long label wraps and shows no tooltip when the app turns on wrapping', function (string $label): void {
    config(['system.navigation.wrap_labels' => true]);

    $page = visit('/browser/navigation/labels');

    expect($page->script(browserScript(<<<SCRIPT
        const label = [...document.querySelectorAll('[data-navigation-label]')].find((element) => element.textContent.trim() === '{$label}');
        const row = label.closest('a, button');
        const middle = (element) => element.getBoundingClientRect().top + element.getBoundingClientRect().height / 2;
        const parts = [...row.querySelectorAll('svg, [data-flux-navlist-badge]')].filter((element) => element.checkVisibility());

        await until(() => label.getBoundingClientRect().height > 0);

        return {
            wraps: label.getBoundingClientRect().height > parseFloat(getComputedStyle(label).lineHeight) * 1.5,
            fits: label.scrollWidth <= label.clientWidth,
            starts: ['start', 'left'].includes(getComputedStyle(label).textAlign),
            grows: row.getBoundingClientRect().height > 32,
            centered: parts.length > 0 && parts.every((part) => Math.abs(middle(part) - middle(row)) <= 1),
        };
        SCRIPT)))->toBe(['wraps' => true, 'fits' => true, 'starts' => true, 'grows' => true, 'centered' => true]);

    $page->hover(navigationLabelSelector($label));

    expect($page->script(navigationLabelTooltipScript($label)))->toBe('hidden');
})->with([
    'a leaf' => 'Applications for the renewal of business premises licences',
    'a heading' => 'Approved and rejected applications of the last financial year',
]);

test('a row of one line keeps its height in the open, the collapsed, and the mobile sidebar when the app turns on wrapping', function (bool $wrap): void {
    config(['system.navigation.wrap_labels' => $wrap]);

    $page = visit('/browser/navigation/labels');

    expect($page->script(browserScript(<<<'SCRIPT'
        const leaf = () => document.querySelector('a[href="https://example.com/inbox"]');
        const heading = () => [...document.querySelectorAll('[data-flux-sidebar-group] button')].find((button) => button.textContent.trim() === 'Reports');
        const heights = [leaf().getBoundingClientRect().height, heading().getBoundingClientRect().height];

        document.querySelector('[data-flux-sidebar-collapse] button').click();
        await until(() => document.querySelector('[data-flux-sidebar]').hasAttribute('data-flux-sidebar-collapsed-desktop'));
        heights.push(leaf().getBoundingClientRect().height, leaf().getBoundingClientRect().width);

        return heights;
        SCRIPT)))->toBe([32, 32, 32, 40]);

    $page->resize(360, 720);

    expect($page->script(browserScript(<<<'SCRIPT'
        await until(() => document.querySelector('[data-flux-sidebar]').hasAttribute('data-flux-sidebar-on-mobile'));

        return document.querySelector('a[href="https://example.com/inbox"]').getBoundingClientRect().height;
        SCRIPT)))->toBe(40);
})->with([
    'without wrapping' => false,
    'with wrapping' => true,
]);
