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

function tooltipsNavigationPage(Style $style): string
{
    return Blade::render(<<<'BLADE'
        <x-layouts::guest>
            @if($style === App\Livewire\Components\Navigation\Style::Sidebar)
                <flux:sidebar collapsible>
                    <flux:sidebar.header>
                        <flux:sidebar.collapse />
                    </flux:sidebar.header>

                    @foreach($items as $item)
                        {{ $item->render($style) }}
                    @endforeach
                </flux:sidebar>
            @else
                <flux:navbar>
                    @foreach($items as $item)
                        {{ $item->render($style) }}
                    @endforeach
                </flux:navbar>
            @endif
        </x-layouts::guest>
        BLADE, [
        'items' => [
            Item::make(label: 'Inbox', icon: 'inbox', href: 'https://example.com/inbox'),
            Item::make(label: 'PS-01', icon: 'document', href: 'https://example.com/ps-01', tooltip: 'Permohonan Permit Binaan Sementara'),
            Item::make(label: 'PS-02', icon: 'archive-box', href: 'https://example.com/ps-02', disabled: true, tooltip: 'Permohonan Permit Yang Dibatalkan'),
            Item::make(label: 'PS-03', icon: 'folder', children: [
                Item::make(label: 'PS-04', icon: 'inbox', href: 'https://example.com/ps-04', tooltip: 'Permohonan Lesen Premis Perniagaan'),
                Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3),
                Item::make(label: 'PS-06', children: [Item::make(label: 'Payroll', href: 'https://example.com/payroll')], tooltip: 'Permohonan Gaji Kakitangan'),
            ], tooltip: 'Permohonan Permit Kekal'),
            Item::make(label: 'PS-05', children: [Item::make(label: 'Leave', href: 'https://example.com/leave')], tooltip: 'Permohonan Tanpa Ikon'),
            Item::make(label: 'Applications for the renewal of business premises licences', href: 'https://example.com/long', tooltip: 'Pembaharuan Lesen'),
        ],
        'style' => $style,
    ]);
}

function navigationTooltipScript(string $trigger): string
{
    return browserScript(<<<SCRIPT
        const tooltip = document.querySelector('{$trigger}').closest('ui-tooltip').querySelector(':scope > [data-flux-tooltip-content]');

        if (! await until(() => tooltip.matches(':popover-open') && tooltip.style.left !== '')) {
            return 'closed';
        }

        return tooltip.checkVisibility() ? tooltip.textContent.trim() : 'hidden';
        SCRIPT);
}

function navigationTooltipApartScript(string $trigger, string $menu): string
{
    return browserScript(<<<SCRIPT
        const tooltip = document.querySelector('{$trigger}').closest('ui-tooltip').querySelector(':scope > [data-flux-tooltip-content]');
        const menu = document.querySelector('{$menu}');

        await until(() => tooltip.matches(':popover-open') && tooltip.style.left !== '' && menu.matches(':popover-open') && menu.style.left !== '');
        await tick();

        const a = tooltip.getBoundingClientRect();
        const b = menu.getBoundingClientRect();

        return tooltip.checkVisibility() && (a.right <= b.left || b.right <= a.left || a.bottom <= b.top || b.bottom <= a.top);
        SCRIPT);
}

test('an item with a tooltip shows its tooltip on hover in the open sidebar', function (bool $wrap, string $label, string $shown): void {
    config(['system.navigation.wrap_labels' => $wrap]);
    Route::get('/browser/navigation/tooltips', fn (): string => tooltipsNavigationPage(Style::Sidebar))->middleware('web');

    $page = visit('/browser/navigation/tooltips');

    $page->hover(navigationLabelSelector($label));

    expect($page->script(navigationLabelTooltipScript($label)))->toBe($shown);

    $page->assertNoJavaScriptErrors();
})->with([
    'cut labels' => false,
    'wrapped labels' => true,
])->with([
    'a leaf' => ['PS-01', 'Permohonan Permit Binaan Sementara'],
    'a disabled leaf' => ['PS-02', 'Permohonan Permit Yang Dibatalkan'],
    'a heading with an icon' => ['PS-03', 'Permohonan Permit Kekal'],
    'a heading without an icon' => ['PS-05', 'Permohonan Tanpa Ikon'],
    'a long label' => ['Applications for the renewal of business premises licences', 'Pembaharuan Lesen'],
]);

test('the tooltip of an item hides when the pointer moves to another item in the open sidebar', function (): void {
    Route::get('/browser/navigation/tooltips', fn (): string => tooltipsNavigationPage(Style::Sidebar))->middleware('web');

    $page = visit('/browser/navigation/tooltips');

    $page->hover(navigationLabelSelector('PS-01'));

    expect($page->script(navigationLabelTooltipScript('PS-01')))->toBe('Permohonan Permit Binaan Sementara');

    $page->hover(navigationLabelSelector('Inbox'));

    expect($page->script(browserScript(<<<'SCRIPT'
        const tooltip = document.querySelector('a[href="https://example.com/ps-01"]').closest('ui-tooltip').querySelector(':scope > [data-flux-tooltip-content]');

        return await until(() => ! tooltip.matches(':popover-open')) && ! tooltip.checkVisibility();
        SCRIPT)))->toBeTrue();
});

test('keyboard focus on a parent heading with a tooltip shows its tooltip in the open sidebar', function (): void {
    Route::get('/browser/navigation/tooltips', fn (): string => tooltipsNavigationPage(Style::Sidebar))->middleware('web');

    $page = visit('/browser/navigation/tooltips');

    $page->keys('a[href="https://example.com/ps-01"]', 'Tab');

    expect($page->script('() => document.activeElement.textContent.trim().split(/\s+/)[0]'))->toBe('PS-03')
        ->and($page->script(navigationLabelTooltipScript('PS-03')))->toBe('Permohonan Permit Kekal');
});

test('keyboard focus on an item with a tooltip shows its tooltip in the open sidebar', function (): void {
    Route::get('/browser/navigation/tooltips', fn (): string => tooltipsNavigationPage(Style::Sidebar))->middleware('web');

    $page = visit('/browser/navigation/tooltips');

    $page->keys('a[href="https://example.com/inbox"]', 'Tab');

    expect($page->script('() => document.activeElement.getAttribute("href")'))->toBe('https://example.com/ps-01')
        ->and($page->script(navigationLabelTooltipScript('PS-01')))->toBe('Permohonan Permit Binaan Sementara');
});

test('the collapsed sidebar shows the tooltip of a leaf, and the flyout of a parent shows it in its heading', function (): void {
    Route::get('/browser/navigation/tooltips', fn (): string => tooltipsNavigationPage(Style::Sidebar))->middleware('web');

    $page = visit('/browser/navigation/tooltips');

    expect($page->script(browserScript(<<<'SCRIPT'
        document.querySelector('[data-flux-sidebar-collapse] button').click();

        return await until(() => document.querySelector('[data-flux-sidebar]').hasAttribute('data-flux-sidebar-collapsed-desktop'));
        SCRIPT)))->toBeTrue();

    $page->hover('a[data-flux-sidebar-item][href="https://example.com/ps-01"]');

    expect($page->script(navigationTooltipScript('a[data-flux-sidebar-item][href="https://example.com/ps-01"]')))->toBe('Permohonan Permit Binaan Sementara');

    $page->hover('[data-flux-sidebar-group-dropdown] > button[aria-label="PS-03"]');

    expect($page->script(browserScript(<<<'SCRIPT'
        const dropdown = document.querySelector('[data-flux-sidebar-group-dropdown]');
        const menu = dropdown.querySelector(':scope > [data-flux-menu]');

        return await until(() => menu.matches(':popover-open') && menu.checkVisibility())
            && menu.querySelector('[data-flux-menu-heading]').textContent.trim();
        SCRIPT)))->toBe('Permohonan Permit Kekal');

    $page->hover('[data-flux-sidebar-group-dropdown] a[href="https://example.com/ps-04"]');

    expect($page->script(navigationTooltipScript('[data-flux-sidebar-group-dropdown] a[href="https://example.com/ps-04"]')))->toBe('Permohonan Lesen Premis Perniagaan');

    $page->assertNoJavaScriptErrors();
});

test('a top bar item shows its tooltip on hover and hides it when the pointer leaves', function (): void {
    Route::get('/browser/navigation/tooltips/topbar', fn (): string => tooltipsNavigationPage(Style::Topbar))->middleware('web');

    $page = visit('/browser/navigation/tooltips/topbar');

    $page->hover('[data-flux-navbar-items][href="https://example.com/ps-01"]');

    expect($page->script(navigationTooltipScript('[data-flux-navbar-items][href="https://example.com/ps-01"]')))->toBe('Permohonan Permit Binaan Sementara');

    $page->hover('[data-flux-navbar-items][href="https://example.com/inbox"]');

    expect($page->script(browserScript(<<<'SCRIPT'
        const tooltip = document.querySelector('[data-flux-navbar-items][href="https://example.com/ps-01"]').closest('ui-tooltip').querySelector(':scope > [data-flux-tooltip-content]');

        return await until(() => ! tooltip.matches(':popover-open')) && ! tooltip.checkVisibility();
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a top bar dropdown shows its tooltip on hover, still opens, hides its total, and keeps the bar in place', function (): void {
    Route::get('/browser/navigation/tooltips/topbar', fn (): string => tooltipsNavigationPage(Style::Topbar))->middleware('web');

    $page = visit('/browser/navigation/tooltips/topbar');
    $trigger = '[data-flux-dropdown] > ui-tooltip > [data-flux-navbar-items]:has([data-navigation-total])';

    $page->hover($trigger);

    expect($page->script(navigationTooltipScript($trigger)))->toBe('Permohonan Permit Kekal')
        ->and($page->script(browserScript(<<<'SCRIPT'
            const trigger = document.querySelector('[data-flux-dropdown] > ui-tooltip > [data-flux-navbar-items]');
            const total = trigger.querySelector('[data-navigation-total]');
            const menu = trigger.closest('[data-flux-dropdown]').querySelector(':scope > [data-flux-menu]');
            const tooltip = trigger.closest('ui-tooltip').querySelector(':scope > [data-flux-tooltip-content]');
            const next = document.querySelector('[data-flux-navbar-items][href="https://example.com/long"]');
            const left = next.getBoundingClientRect().left;
            const steps = [getComputedStyle(total).visibility];

            trigger.click();
            steps.push(await until(() => trigger.hasAttribute('data-open') && menu.matches(':popover-open') && getComputedStyle(total).visibility === 'hidden'));
            steps.push(next.getBoundingClientRect().left === left);
            steps.push(await until(() => ! tooltip.matches(':popover-open')) && ! tooltip.checkVisibility());

            return steps;
            SCRIPT)))->toBe(['visible', true, true, true]);

    $page->assertNoJavaScriptErrors();
});

test('a menu item in the top bar shows its tooltip beside the menu, and arrow keys still move through the menu', function (): void {
    Route::get('/browser/navigation/tooltips/topbar', fn (): string => tooltipsNavigationPage(Style::Topbar))->middleware('web');

    $page = visit('/browser/navigation/tooltips/topbar');
    $trigger = '[data-flux-dropdown] > ui-tooltip > [data-flux-navbar-items]:has([data-navigation-total])';

    $page->keys($trigger, 'ArrowDown');

    expect($page->script(browserScript(<<<'SCRIPT'
        await until(() => document.activeElement?.matches('[data-flux-menu-item]'));

        return document.activeElement.textContent.trim();
        SCRIPT)))->toBe('PS-04');

    $page->keys('[data-flux-menu-item][href="https://example.com/ps-04"]', 'ArrowDown');

    expect($page->script('() => document.activeElement.textContent.trim().split(/\s+/)[0]'))->toBe('Sales');

    $page->keys('[data-flux-menu-item][href="https://example.com/sales"]', 'ArrowUp');

    expect($page->script('() => document.activeElement.getAttribute("href")'))->toBe('https://example.com/ps-04');

    $page->hover('[data-flux-menu-item][href="https://example.com/ps-04"]');

    expect($page->script(navigationTooltipScript('[data-flux-menu-item][href="https://example.com/ps-04"]')))->toBe('Permohonan Lesen Premis Perniagaan')
        ->and($page->script(navigationTooltipApartScript('[data-flux-menu-item][href="https://example.com/ps-04"]', '[data-flux-dropdown] > [data-flux-menu]')))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a submenu heading in the top bar shows its tooltip on hover, and its submenu still opens', function (): void {
    Route::get('/browser/navigation/tooltips/topbar', fn (): string => tooltipsNavigationPage(Style::Topbar))->middleware('web');

    $page = visit('/browser/navigation/tooltips/topbar');

    $page->click('[data-flux-dropdown] > ui-tooltip > [data-flux-navbar-items]:has([data-navigation-total])');
    $page->hover('ui-submenu > [data-flux-menu-item] ui-tooltip > span');

    expect($page->script(navigationTooltipScript('ui-submenu > [data-flux-menu-item] ui-tooltip > span')))->toBe('Permohonan Gaji Kakitangan')
        ->and($page->script(navigationTooltipApartScript('ui-submenu > [data-flux-menu-item] ui-tooltip > span', 'ui-submenu > [data-flux-menu]')))->toBeTrue()
        ->and($page->script(browserScript(<<<'SCRIPT'
            const submenu = document.querySelector('ui-submenu > [data-flux-menu]');

            return await until(() => submenu.matches(':popover-open') && submenu.querySelector('a[href="https://example.com/payroll"]').checkVisibility());
            SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('keyboard focus shows the tooltip of a top bar item, a dropdown parent, and a menu item', function (): void {
    Route::get('/browser/navigation/tooltips/topbar', fn (): string => tooltipsNavigationPage(Style::Topbar))->middleware('web');

    $page = visit('/browser/navigation/tooltips/topbar');
    $trigger = '[data-flux-dropdown] > ui-tooltip > [data-flux-navbar-items]:has([data-navigation-total])';

    $page->keys('[data-flux-navbar-items][href="https://example.com/ps-01"]', 'Tab');

    expect($page->script('() => document.activeElement.textContent.trim().split(/\s+/)[0]'))->toBe('PS-03')
        ->and($page->script(navigationTooltipScript($trigger)))->toBe('Permohonan Permit Kekal');

    $page->keys($trigger, 'ArrowDown');

    expect($page->script(browserScript(<<<'SCRIPT'
        const menu = document.querySelector('[data-flux-dropdown] > [data-flux-menu]');

        await until(() => document.activeElement?.getAttribute('href') === 'https://example.com/ps-04');
        await tick();
        await tick();

        return menu.matches(':popover-open') && document.activeElement?.getAttribute('href');
        SCRIPT)))->toBe('https://example.com/ps-04')
        ->and($page->script(navigationTooltipScript('[data-flux-menu-item][href="https://example.com/ps-04"]')))->toBe('Permohonan Lesen Premis Perniagaan');

    $page = visit('/browser/navigation/tooltips/topbar');

    $page->keys('[data-flux-navbar-items][href="https://example.com/inbox"]', 'Tab');

    expect($page->script('() => document.activeElement.getAttribute("href")'))->toBe('https://example.com/ps-01')
        ->and($page->script(navigationTooltipScript('[data-flux-navbar-items][href="https://example.com/ps-01"]')))->toBe('Permohonan Permit Binaan Sementara');
});
