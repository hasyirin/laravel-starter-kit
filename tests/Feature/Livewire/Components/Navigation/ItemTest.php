<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\Components\Navigation\Item;
use App\Livewire\Components\Navigation\Style;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

test('an item with a permission is accessible to a user who has it', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);

    $item = Item::make(label: 'System', accessible: 'system.access');

    expect($item->accessible)->toBeTrue();
});

test('an item with a permission is hidden from a user without it', function (): void {
    $this->seed(PermissionSeeder::class);
    $this->actingAs(User::factory()->create());

    $item = Item::make(label: 'System', accessible: 'system.access');

    expect($item->accessible)->toBeFalse();
});

test('an item passes the arguments of an array ability to the gate', function (string $argument, bool $accessible): void {
    Gate::define('open-report', fn (User $user, string $report): bool => $report === 'sales');
    $this->actingAs(User::factory()->create());

    $item = Item::make(label: 'Report', accessible: ['open-report', $argument]);

    expect($item->accessible)->toBe($accessible);
})->with([
    'allowed argument' => ['sales', true],
    'refused argument' => ['payroll', false],
]);

test('an item is accessible as its flag says', function (bool $flag): void {
    $item = Item::make(label: 'Report', accessible: $flag);

    expect($item->accessible)->toBe($flag);
})->with(['shown' => true, 'hidden' => false]);

test('an item is accessible as its closure returns', function (bool $result): void {
    $item = Item::make(label: 'Report', accessible: fn (): bool => $result);

    expect($item->accessible)->toBe($result);
})->with(['shown' => true, 'hidden' => false]);

test('an item with children is accessible when any child is', function (): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Payroll', accessible: false),
        Item::make(label: 'Sales'),
    ]);

    expect($item->accessible)->toBeTrue();
});

test('an item with children is hidden when no child is accessible', function (): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Payroll', accessible: false),
    ]);

    expect($item->accessible)->toBeFalse();
});

test('an item with children is hidden when the item itself is not accessible', function (): void {
    $item = Item::make(label: 'Reports', accessible: false, children: [
        Item::make(label: 'Sales'),
    ]);

    expect($item->accessible)->toBeFalse();
});

test('an item keeps only the children the user may see', function (): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Payroll', accessible: false),
        Item::make(label: 'Sales'),
    ]);

    expect($item->children->pluck('label')->all())->toBe(['Sales']);
});

test('an item rejects children that are not items', function (): void {
    expect(fn (): Item => Item::make(label: 'Reports', children: ['Sales']))->toThrow(UnexpectedValueException::class);
});

test('an item keeps a badge only when it is not empty', function (string|int $badge, string|int|null $kept): void {
    $item = Item::make(label: 'Inbox', badge: $badge);

    expect($item->badge)->toBe($kept);
})->with([
    'zero' => [0, null],
    'empty text' => ['', null],
    'count' => [3, 3],
    'text' => ['New', 'New'],
]);

test('an item is active only on its own route', function (string $current, bool $active): void {
    request()->setRouteResolver(fn () => resolve(Router::class)->getRoutes()->getByName($current));

    $item = Item::make(label: 'Dashboard', route: 'settings');

    expect($item->active())->toBe($active);
})->with([
    'on its route' => ['settings', true],
    'on another route' => ['home', false],
]);

test('an item is active on every route that its active pattern matches', function (): void {
    request()->setRouteResolver(fn () => resolve(Router::class)->getRoutes()->getByName('appearance.edit'));

    $item = Item::make(label: 'Settings', route: 'user-information.edit', active: '*.edit');

    expect($item->active())->toBeTrue();
});

test('an item with children is active only when one of its children is', function (string $current, bool $active): void {
    request()->setRouteResolver(fn () => resolve(Router::class)->getRoutes()->getByName($current));

    $item = Item::make(label: 'Settings', children: [
        Item::make(label: 'User information', route: 'user-information.edit'),
        Item::make(label: 'Appearance', route: 'appearance.edit'),
    ]);

    expect($item->active())->toBe($active);
})->with([
    'on a child route' => ['appearance.edit', true],
    'on another route' => ['settings', false],
]);

test('an item links to its route', function (): void {
    $item = Item::make(label: 'Dashboard', route: 'settings');

    expect($item->href())->toBe(url('settings'));
});

test('an item without a route links to its href', function (): void {
    $item = Item::make(label: 'Docs', href: 'https://laravel.com/docs');

    expect($item->href())->toBe('https://laravel.com/docs');
});

test('an item with an unknown route fails instead of linking nowhere', function (): void {
    $item = Item::make(label: 'Reports', route: 'reports.index');

    expect(fn (): ?string => $item->href())->toThrow(RouteNotFoundException::class);
});

test('an item uses Livewire navigation only for a route', function (Style $style, Item $item, bool $navigates): void {
    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]);

    expect(str_contains((string) $view, 'wire:navigate'))->toBe($navigates);
})->with([
    'in the sidebar' => Style::Sidebar,
    'in the top bar' => Style::Topbar,
])->with([
    'route' => [fn (): Item => Item::make(label: 'Dashboard', route: 'settings'), true],
    'href' => [fn (): Item => Item::make(label: 'Docs', href: 'https://laravel.com/docs'), false],
]);

test('an item with children renders them inside its group', function (): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Sales', href: 'https://example.com/sales'),
    ]);

    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]);

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    expect($document->querySelector('[data-flux-sidebar-group] [data-flux-sidebar-item][href="https://example.com/sales"]'))->not->toBeNull();
});

test('an item with children opens them in a dropdown in the top bar', function (): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Sales', route: 'settings'),
    ]);

    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]);

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    expect($document->querySelector('[data-flux-dropdown] [data-flux-menu] [data-flux-menu-item][href="'.route('settings').'"][wire\:navigate]'))->not->toBeNull();
});

test('a child with its own children opens a submenu in the top bar', function (): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Finance', children: [
            Item::make(label: 'Payroll', href: 'https://example.com/payroll'),
        ]),
    ]);

    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]);

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    expect($document->querySelector('[data-flux-dropdown] [data-flux-menu-submenu] [data-flux-menu-item][href="https://example.com/payroll"]'))->not->toBeNull();
});

test('an item with a permission is hidden from a guest', function (): void {
    $item = Item::make(label: 'System', accessible: 'system.access');

    expect($item->accessible)->toBeFalse();
});

test('an item links to its route with its parameters', function (): void {
    $item = Item::make(label: 'Input', route: 'docs.components', parameters: ['page' => 'input']);

    expect($item->href())->toBe(route('docs.components', 'input'));
});

test('an item with parameters is active only when the current route has the same values', function (?string $current, ?string $page, bool $active): void {
    $route = resolve(Router::class)->getRoutes()->getByName('docs.components');
    $route->bind(request()->create(route('docs.components', ['page' => $current])));

    request()->setRouteResolver(fn () => $route);

    $item = Item::make(label: 'Page', route: 'docs.components', parameters: ['page' => $page]);

    expect($item->active())->toBe($active);
})->with([
    'the same page' => ['input', 'input', true],
    'another page' => ['card', 'input', false],
    'the overview on a page' => ['input', null, false],
    'the overview on the overview' => [null, null, true],
]);

test('an item is disabled as its flag says', function (bool $flag): void {
    $item = Item::make(label: 'Report', disabled: $flag);

    expect($item->disabled)->toBe($flag);
})->with(['disabled' => true, 'enabled' => false]);

test('an item is disabled as its closure returns', function (bool $result): void {
    $item = Item::make(label: 'Report', disabled: fn (): bool => $result);

    expect($item->disabled)->toBe($result);
})->with(['disabled' => true, 'enabled' => false]);

test('an item is enabled when the argument is left out', function (): void {
    expect(Item::make(label: 'Report')->disabled)->toBeFalse();
});

test('an item that is not accessible is not disabled and never runs its disabled closure', function (): void {
    $item = Item::make(label: 'Report', accessible: false, disabled: function (): bool {
        throw new LogicException('The disabled closure ran.');
    });

    expect($item->disabled)->toBeFalse();
});

test('a disabled item is never active', function (): void {
    request()->setRouteResolver(fn () => resolve(Router::class)->getRoutes()->getByName('settings'));

    $item = Item::make(label: 'Dashboard', route: 'settings', disabled: true);

    expect($item->active())->toBeFalse();
});

test('an item with children is disabled when it is disabled itself or all its visible children are', function (bool $disabled, array $children, bool $expected): void {
    $item = Item::make(label: 'Reports', children: $children, disabled: $disabled);

    expect($item->disabled)->toBe($expected);
})->with([
    'disabled itself' => [true, fn (): array => [Item::make(label: 'Sales')], true],
    'all children disabled' => [false, fn (): array => [Item::make(label: 'Sales', disabled: true), Item::make(label: 'Payroll', disabled: true)], true],
    'a hidden child is enabled' => [false, fn (): array => [Item::make(label: 'Sales', disabled: true), Item::make(label: 'Payroll', accessible: false)], true],
    'one child enabled' => [false, fn (): array => [Item::make(label: 'Sales', disabled: true), Item::make(label: 'Payroll')], false],
]);

test('a disabled item renders as a disabled button that does not link or navigate', function (Style $style, string $selector): void {
    request()->setRouteResolver(fn () => resolve(Router::class)->getRoutes()->getByName('settings'));
    $item = Item::make(label: 'Dashboard', route: 'settings', disabled: true);

    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]);

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    $element = $document->querySelector($selector);
    expect($element?->localName)->toBe('button')
        ->and($element->hasAttribute('disabled'))->toBeTrue()
        ->and($element->hasAttribute('href'))->toBeFalse()
        ->and($element->hasAttribute('wire:navigate'))->toBeFalse()
        ->and($element->hasAttribute('data-current'))->toBeFalse();
})->with([
    'in the sidebar' => [Style::Sidebar, '[data-flux-sidebar-item]'],
    'in the top bar' => [Style::Topbar, '[data-flux-navbar-items]'],
]);

test('a disabled child renders as a disabled menu item in the top bar', function (): void {
    request()->setRouteResolver(fn () => resolve(Router::class)->getRoutes()->getByName('settings'));
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Sales', route: 'settings', disabled: true),
        Item::make(label: 'Payroll', href: 'https://example.com/payroll'),
    ]);

    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]);

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    $element = $document->querySelector('[data-flux-dropdown] [data-flux-menu] button[data-flux-menu-item][disabled]');
    expect($element)->not->toBeNull()
        ->and($element->hasAttribute('href'))->toBeFalse()
        ->and($element->hasAttribute('wire:navigate'))->toBeFalse()
        ->and($element->hasAttribute('data-current'))->toBeFalse()
        ->and($document->querySelector('[data-flux-menu-item][href="https://example.com/payroll"]'))->not->toBeNull();
});

test('a disabled item with children renders as one disabled item without its children', function (Style $style, string $selector): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Sales', href: 'https://example.com/sales', disabled: true),
    ]);

    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]);

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    expect($document->querySelector($selector))->not->toBeNull()
        ->and($document->querySelector('[data-flux-sidebar-group], [data-flux-dropdown], [data-flux-menu]'))->toBeNull()
        ->and((string) $view)->not->toContain('https://example.com/sales');
})->with([
    'in the sidebar' => [Style::Sidebar, 'button[data-flux-sidebar-item][disabled]'],
    'in the top bar' => [Style::Topbar, 'button[data-flux-navbar-items][disabled]'],
]);

test('a disabled child with children renders as one disabled menu item without a submenu in the top bar', function (): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Finance', children: [
            Item::make(label: 'Payroll', href: 'https://example.com/payroll', disabled: true),
        ]),
        Item::make(label: 'Sales', href: 'https://example.com/sales'),
    ]);

    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]);

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    expect($document->querySelector('[data-flux-dropdown] [data-flux-menu] button[data-flux-menu-item][disabled]'))->not->toBeNull()
        ->and($document->querySelector('[data-flux-menu-submenu]'))->toBeNull()
        ->and((string) $view)->not->toContain('https://example.com/payroll');
});

test('an item with one enabled child renders its children', function (Style $style, string $selector): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Payroll', href: 'https://example.com/payroll', disabled: true),
        Item::make(label: 'Sales', href: 'https://example.com/sales'),
    ]);

    $view = $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]);

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    expect($document->querySelector($selector))->not->toBeNull();
})->with([
    'in the sidebar' => [Style::Sidebar, '[data-flux-sidebar-group] [data-flux-sidebar-item][href="https://example.com/sales"]'],
    'in the top bar' => [Style::Topbar, '[data-flux-dropdown] [data-flux-menu-item][href="https://example.com/sales"]'],
]);

test('an item totals the whole-number badges of its visible children', function (array $children, ?int $total): void {
    $item = Item::make(label: 'Reports', children: $children);

    expect($item->total())->toBe($total);
})->with([
    'numbers' => [fn (): array => [Item::make(label: 'Sales', badge: 3), Item::make(label: 'Payroll', badge: 2)], 5],
    'digit text' => [fn (): array => [Item::make(label: 'Sales', badge: '4'), Item::make(label: 'Payroll', badge: 5)], 9],
    'nine digits' => [fn (): array => [Item::make(label: 'Sales', badge: '999999999'), Item::make(label: 'Payroll', badge: 1)], 1000000000],
    'ten or more digits add nothing' => [fn (): array => [Item::make(label: 'Sales', badge: '1000000000'), Item::make(label: 'Leave', badge: 1000000000), Item::make(label: 'Claims', badge: str_repeat('9', 20)), Item::make(label: 'Payroll', badge: 2)], 2],
    'other text adds nothing' => [fn (): array => [Item::make(label: 'Sales', badge: 'New'), Item::make(label: 'Payroll', badge: '1.5'), Item::make(label: 'Leave', badge: 2)], 2],
    'a negative number adds nothing' => [fn (): array => [Item::make(label: 'Sales', badge: -3), Item::make(label: 'Payroll', badge: 2)], 2],
    'a hidden child adds nothing' => [fn (): array => [Item::make(label: 'Sales', accessible: false, badge: 7), Item::make(label: 'Payroll', badge: 2)], 2],
    'a disabled child adds its badge' => [fn (): array => [Item::make(label: 'Sales', badge: 3, disabled: true), Item::make(label: 'Payroll', badge: 1)], 4],
    'no badges' => [fn (): array => [Item::make(label: 'Sales'), Item::make(label: 'Payroll')], null],
    'only text' => [fn (): array => [Item::make(label: 'Sales', badge: 'New')], null],
    'a zero sum' => [fn (): array => [Item::make(label: 'Sales', badge: '00')], null],
    'a nested own badge replaces its total' => [fn (): array => [
        Item::make(label: 'Finance', badge: 4, children: [Item::make(label: 'Payroll', badge: 10)]),
        Item::make(label: 'Sales', badge: 1),
    ], 5],
    'a nested total' => [fn (): array => [
        Item::make(label: 'Finance', children: [Item::make(label: 'Payroll', badge: 3), Item::make(label: 'Leave', badge: 2)]),
        Item::make(label: 'Sales', badge: 1),
    ], 6],
    'a nested text badge hides its total' => [fn (): array => [
        Item::make(label: 'Finance', badge: 'New', children: [Item::make(label: 'Payroll', badge: 3)]),
        Item::make(label: 'Sales', badge: 2),
    ], 2],
]);

test('an item total takes the color that all counted children share', function (array $children, ?string $color): void {
    $item = Item::make(label: 'Reports', children: $children);

    expect($item->totalColor())->toBe($color);
})->with([
    'the same color' => [fn (): array => [Item::make(label: 'Sales', badge: 3, badgeColor: 'red'), Item::make(label: 'Payroll', badge: '2', badgeColor: 'red')], 'red'],
    'mixed colors' => [fn (): array => [Item::make(label: 'Sales', badge: 3, badgeColor: 'red'), Item::make(label: 'Payroll', badge: 2, badgeColor: 'blue')], null],
    'a color and none' => [fn (): array => [Item::make(label: 'Sales', badge: 3, badgeColor: 'red'), Item::make(label: 'Payroll', badge: 2)], null],
    'no colors' => [fn (): array => [Item::make(label: 'Sales', badge: 3), Item::make(label: 'Payroll', badge: 2)], null],
    'a text badge does not take part' => [fn (): array => [Item::make(label: 'Sales', badge: 3, badgeColor: 'red'), Item::make(label: 'Payroll', badge: 'New', badgeColor: 'blue')], 'red'],
    'a zero badge does not take part' => [fn (): array => [Item::make(label: 'Sales', badge: 3, badgeColor: 'red'), Item::make(label: 'Payroll', badge: '00', badgeColor: 'blue')], 'red'],
    'nothing counts' => [fn (): array => [Item::make(label: 'Sales', badge: 'New', badgeColor: 'red')], null],
    'a nested total of the same color' => [fn (): array => [
        Item::make(label: 'Finance', children: [Item::make(label: 'Payroll', badge: 3, badgeColor: 'red')]),
        Item::make(label: 'Sales', badge: 1, badgeColor: 'red'),
    ], 'red'],
    'a nested total of mixed colors' => [fn (): array => [
        Item::make(label: 'Finance', children: [Item::make(label: 'Payroll', badge: 3, badgeColor: 'red'), Item::make(label: 'Leave', badge: 2, badgeColor: 'blue')]),
        Item::make(label: 'Sales', badge: 1, badgeColor: 'red'),
    ], null],
    'a nested own badge uses its own color' => [fn (): array => [
        Item::make(label: 'Finance', badge: 4, children: [Item::make(label: 'Payroll', badge: 3, badgeColor: 'red')], badgeColor: 'blue'),
        Item::make(label: 'Sales', badge: 1, badgeColor: 'blue'),
    ], 'blue'],
]);

test('a badge has its color', function (Style $style, string $selector): void {
    $item = Item::make(label: 'Inbox', href: 'https://example.com/inbox', badge: 3, badgeColor: 'red');

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]), LIBXML_NOERROR);

    expect($document->querySelector($selector)?->classList->contains('text-red-700'))->toBeTrue();
})->with([
    'in the sidebar' => [Style::Sidebar, '[data-flux-sidebar-item] [data-flux-navlist-badge]'],
    'in the top bar' => [Style::Topbar, '[data-flux-navbar-items] > span'],
]);

test('an icon has its color everywhere it shows', function (Style $style, Item $item, string $selector, string $size): void {
    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]), LIBXML_NOERROR);

    $icon = $document->querySelector($selector);
    expect($icon?->localName)->toBe('svg')
        ->and($icon->classList->contains('text-red-500'))->toBeTrue()
        ->and($icon->classList->contains($size))->toBeTrue()
        ->and($icon->hasAttribute('data-flux-menu-item-icon'))->toBeFalse();
})->with([
    'a sidebar item' => [Style::Sidebar, fn (): Item => Item::make(label: 'Inbox', icon: 'inbox', href: 'https://example.com/inbox', iconColor: 'red'), '[data-flux-sidebar-item] svg', 'size-4'],
    'a sidebar heading' => [Style::Sidebar, fn (): Item => Item::make(label: 'Reports', icon: 'chart-bar', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')], iconColor: 'red'), '[data-flux-sidebar-group] > ui-tooltip > button > div > svg', 'size-4'],
    'a sidebar flyout button' => [Style::Sidebar, fn (): Item => Item::make(label: 'Reports', icon: 'chart-bar', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')], iconColor: 'red'), '[data-flux-sidebar-group-dropdown] > button > div > svg', 'size-4'],
    'a top bar item' => [Style::Topbar, fn (): Item => Item::make(label: 'Inbox', icon: 'inbox', href: 'https://example.com/inbox', iconColor: 'red'), '[data-flux-navbar-items] svg', 'size-5'],
    'a top bar menu item' => [Style::Topbar, fn (): Item => Item::make(label: 'Reports', children: [Item::make(label: 'Sales', icon: 'inbox', href: 'https://example.com/sales', iconColor: 'red')]), '[data-flux-menu-item] svg', 'me-2'],
    'a top bar submenu' => [Style::Topbar, fn (): Item => Item::make(label: 'Reports', children: [Item::make(label: 'Finance', icon: 'inbox', children: [Item::make(label: 'Payroll', href: 'https://example.com/payroll')], iconColor: 'red')]), '[data-flux-menu-submenu] > [data-flux-menu-item] svg', 'me-2'],
]);

test('an icon without a color keeps the look of Flux', function (Style $style, Item $item, string $selector, string $flux): void {
    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]), LIBXML_NOERROR);

    expect($document->querySelector($selector)?->getAttribute('class'))->toContain($flux);
})->with([
    'a sidebar item' => [Style::Sidebar, fn (): Item => Item::make(label: 'Inbox', icon: 'inbox', href: 'https://example.com/inbox'), '[data-flux-sidebar-item] svg', '[[data-flux-sidebar-item]:hover_&]:text-current!'],
    'a top bar menu item' => [Style::Topbar, fn (): Item => Item::make(label: 'Reports', children: [Item::make(label: 'Sales', icon: 'inbox', href: 'https://example.com/sales')]), '[data-flux-menu-item] svg[data-flux-menu-item-icon]', 'me-2'],
]);

test('a parent without a badge renders the same markup as a Flux group', function (?string $icon): void {
    config(['system.navigation.wrap_labels' => false]);
    $children = [Item::make(label: 'Sales', href: 'https://example.com/sales'), Item::make(label: 'Payroll', href: 'https://example.com/payroll')];
    $item = Item::make(label: 'Reports', icon: $icon, children: $children);
    $normalize = fn (string $html): string => trim((string) preg_replace_callback(
        '/class="([^"]*)"/',
        fn (array $match): string => 'class="'.collect(preg_split('/\s+/', trim($match[1])))->sort()->implode(' ').'"',
        (string) preg_replace(['/>\s+/', '/\s+</', '/\s+>/', '/\s+/'], ['>', '<', '>', ' '], $html),
    ));

    $kit = HTMLDocument::createFromString(str_replace(' aria-label="Reports"', '', (string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar])), LIBXML_NOERROR);
    $tooltip = $kit->querySelector('[data-flux-sidebar-group] > ui-tooltip');
    $heading = $tooltip?->firstElementChild;
    $heading?->querySelector('[data-navigation-label]')?->removeAttribute('data-navigation-label');
    $tooltip?->replaceWith($heading);
    $flux = (string) $this->blade(<<<'BLADE'
        <flux:sidebar.group expandable :expanded="false" :icon="$icon" heading="Reports">
            @foreach($children as $child)
                {{ $child->render($style) }}
            @endforeach
        </flux:sidebar.group>
        BLADE, ['icon' => $icon, 'children' => $children, 'style' => Style::Sidebar]);

    expect($heading)->not->toBeNull()
        ->and($normalize($kit->body->innerHTML))->toBe($normalize(HTMLDocument::createFromString($flux, LIBXML_NOERROR)->body->innerHTML));
})->with([
    'with an icon' => 'chart-bar',
    'without an icon' => null,
]);

test('a parent with its own badge shows it and no total', function (Style $style, string $selector): void {
    $item = Item::make(label: 'Reports', icon: 'chart-bar', badge: 9, children: [Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3)], badgeColor: 'blue');

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]), LIBXML_NOERROR);

    $badge = $document->querySelector($selector);
    expect($badge?->textContent)->toBe('9')
        ->and($badge->classList->contains('text-blue-800'))->toBeTrue()
        ->and($document->querySelector('[data-navigation-total]'))->toBeNull();
})->with([
    'in the sidebar heading' => [Style::Sidebar, '[data-flux-sidebar-group] > ui-tooltip > button [data-flux-navlist-badge]'],
    'in the sidebar flyout heading' => [Style::Sidebar, '[data-flux-sidebar-group-dropdown] [data-flux-menu-heading] [data-flux-navlist-badge]'],
    'in the top bar' => [Style::Topbar, '[data-flux-navbar-items] > span'],
]);

test('a parent without its own badge shows the total of its children only while closed', function (Style $style, string $selector, string $hidden): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3, badgeColor: 'red'),
        Item::make(label: 'Payroll', href: 'https://example.com/payroll', badge: '2', badgeColor: 'red'),
    ]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]), LIBXML_NOERROR);

    $total = $document->querySelector($selector);
    expect($total?->textContent)->toBe('5')
        ->and($total->hasAttribute('data-navigation-total'))->toBeTrue()
        ->and($total->classList->contains('text-red-700'))->toBeTrue()
        ->and($total->classList->contains($hidden))->toBeTrue();
})->with([
    'in the sidebar heading' => [Style::Sidebar, '[data-flux-sidebar-group] > ui-tooltip > button [data-flux-navlist-badge]', 'group-data-open/disclosure-button:hidden'],
    'in the top bar' => [Style::Topbar, '[data-flux-navbar-items] > span', 'in-data-open:invisible'],
]);

test('the flyout of a parent shows its badge only inside a menu, and never the total in its heading', function (): void {
    $item = Item::make(label: 'Reports', icon: 'chart-bar', children: [Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3)]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]), LIBXML_NOERROR);

    $badge = $document->querySelector('[data-flux-sidebar-group-dropdown] > button [data-flux-navlist-badge]');
    expect($badge?->textContent)->toBe('3')
        ->and($badge->classList->contains('hidden'))->toBeTrue()
        ->and($badge->classList->contains('in-data-flux-menu:block'))->toBeTrue()
        ->and($badge->classList->contains('group-data-open/disclosure-button:hidden'))->toBeTrue()
        ->and(trim($document->querySelector('[data-flux-sidebar-group-dropdown] [data-flux-menu-heading]')?->textContent ?? ''))->toBe('Reports');
});

test('an active parent is open before the script runs', function (): void {
    request()->setRouteResolver(fn () => resolve(Router::class)->getRoutes()->getByName('settings'));
    $item = Item::make(label: 'Reports', children: [Item::make(label: 'Sales', route: 'settings')]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]), LIBXML_NOERROR);

    expect($document->querySelector('ui-disclosure[open][data-flux-sidebar-group] > ui-tooltip > button[data-open]'))->not->toBeNull()
        ->and($document->querySelector('[data-flux-sidebar-group] > ui-tooltip + div[data-open]'))->not->toBeNull();
});

test('a parent escapes its label in the heading, its tooltip, and the flyout heading', function (?string $icon): void {
    $item = Item::make(label: '<b>Reports</b>', icon: $icon, children: [Item::make(label: 'Sales', href: 'https://example.com/sales')]);

    $html = (string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]);

    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    expect($html)->not->toContain('<b>Reports</b>')
        ->and($document->querySelector('b'))->toBeNull()
        ->and($document->querySelector('[data-flux-sidebar-group] > ui-tooltip > button')?->textContent)->toContain('<b>Reports</b>')
        ->and(trim($document->querySelector('[data-flux-sidebar-group] > ui-tooltip > [data-flux-tooltip-content]')?->textContent ?? ''))->toBe('<b>Reports</b>');
})->with([
    'with an icon' => 'chart-bar',
    'without an icon' => null,
]);

test('a disabled parent shows its own badge or else the total', function (Style $style, string $selector, ?int $badge, string $shown): void {
    $item = Item::make(label: 'Reports', badge: $badge, children: [
        Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3, disabled: true),
    ]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]), LIBXML_NOERROR);

    expect($document->querySelector($selector)?->textContent)->toBe($shown);
})->with([
    'in the sidebar' => [Style::Sidebar, '[data-flux-sidebar-item][disabled] [data-flux-navlist-badge]'],
    'in the top bar' => [Style::Topbar, '[data-flux-navbar-items][disabled] > span'],
])->with([
    'own badge' => [9, '9'],
    'total' => [null, '3'],
]);

test('a menu item shows its badge as small text in its color', function (?string $color, string $class): void {
    $item = Item::make(label: 'Reports', children: [Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3, badgeColor: $color)]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]), LIBXML_NOERROR);

    $badge = $document->querySelector('[data-flux-menu-item] > span.ms-auto');
    expect(trim($badge?->textContent ?? ''))->toBe('3')
        ->and($badge->classList->contains('text-xs'))->toBeTrue()
        ->and($badge->classList->contains($class))->toBeTrue();
})->with([
    'with a color' => ['red', 'text-red-700'],
    'without a color' => [null, 'text-zinc-400'],
]);

test('a submenu shows its own badge or else the total before its chevron', function (?int $badge, string $shown): void {
    $item = Item::make(label: 'Reports', children: [
        Item::make(label: '<b>Finance</b>', badge: $badge, children: [Item::make(label: 'Payroll', href: 'https://example.com/payroll', badge: 3)]),
    ]);

    $html = (string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]);

    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $heading = $document->querySelector('[data-flux-menu-submenu] > [data-flux-menu-item] > span.flex-1');
    expect($heading?->textContent ?? '')->toContain('<b>Finance</b>')
        ->and(trim($heading->querySelector('span.ms-auto')?->textContent ?? ''))->toBe($shown)
        ->and($heading->nextElementSibling?->localName)->toBe('svg')
        ->and($html)->not->toContain('<b>Finance</b>');
})->with([
    'own badge' => [9, '9'],
    'total' => [null, '3'],
]);

test('an icon with a color drops the hover color of Flux in the sidebar', function (): void {
    $item = Item::make(label: 'Inbox', icon: 'inbox', href: 'https://example.com/inbox', iconColor: 'red');

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-sidebar-item] svg')?->getAttribute('class'))->not->toContain('[[data-flux-sidebar-item]:hover_&]:text-current!');
});

test('an unknown color name renders the same markup as no color', function (Style $style, Closure $make, string $color): void {
    $render = fn (?string $name): string => (string) $this->blade('{{ $item->render($style) }}', ['item' => $make($name), 'style' => $style]);

    expect($render($color))->toBe($render(null));
})->with([
    'sidebar icons' => [Style::Sidebar, fn (?string $color): Item => Item::make(label: 'Reports', icon: 'chart-bar', children: [
        Item::make(label: 'Sales', icon: 'inbox', href: 'https://example.com/sales', iconColor: $color),
    ], iconColor: $color)],
    'top bar icons' => [Style::Topbar, fn (?string $color): Item => Item::make(label: 'Reports', icon: 'chart-bar', children: [
        Item::make(label: 'Sales', icon: 'inbox', href: 'https://example.com/sales', iconColor: $color),
        Item::make(label: 'Finance', icon: 'banknotes', children: [Item::make(label: 'Payroll', href: 'https://example.com/payroll')], iconColor: $color),
    ], iconColor: $color)],
    'a top bar item icon' => [Style::Topbar, fn (?string $color): Item => Item::make(label: 'Inbox', icon: 'inbox', href: 'https://example.com/inbox', iconColor: $color)],
    'sidebar badges' => [Style::Sidebar, fn (?string $color): Item => Item::make(label: 'Reports', icon: 'chart-bar', badge: 9, children: [
        Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3, badgeColor: $color),
    ], badgeColor: $color)],
    'a sidebar total' => [Style::Sidebar, fn (?string $color): Item => Item::make(label: 'Reports', icon: 'chart-bar', children: [
        Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3, badgeColor: $color),
    ])],
    'top bar badges' => [Style::Topbar, fn (?string $color): Item => Item::make(label: 'Reports', children: [
        Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3, badgeColor: $color),
        Item::make(label: 'Finance', badge: 4, children: [Item::make(label: 'Payroll', href: 'https://example.com/payroll')], badgeColor: $color),
    ])],
    'a top bar item badge' => [Style::Topbar, fn (?string $color): Item => Item::make(label: 'Inbox', href: 'https://example.com/inbox', badge: 3, badgeColor: $color)],
])->with(['gray', 'zinc', 'danger', 'banana']);

test('a badge with HTML is escaped', function (Style $style, Item $item): void {
    $html = (string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => $style]);

    expect($html)->not->toContain('<i>x</i>')
        ->and(substr_count($html, '&lt;i&gt;x&lt;/i&gt;'))->toBeGreaterThan(0);
})->with([
    'in the sidebar heading and flyout' => [Style::Sidebar, fn (): Item => Item::make(label: 'Reports', icon: 'chart-bar', badge: '<i>x</i>', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')])],
    'in a top bar item' => [Style::Topbar, fn (): Item => Item::make(label: 'Inbox', href: 'https://example.com/inbox', badge: '<i>x</i>')],
    'in a top bar menu item' => [Style::Topbar, fn (): Item => Item::make(label: 'Reports', children: [Item::make(label: 'Sales', href: 'https://example.com/sales', badge: '<i>x</i>')])],
    'in a top bar submenu' => [Style::Topbar, fn (): Item => Item::make(label: 'Reports', children: [Item::make(label: 'Finance', badge: '<i>x</i>', children: [Item::make(label: 'Payroll', href: 'https://example.com/payroll')])])],
]);

test('the flyout button of a parent has its label as its name', function (): void {
    $item = Item::make(label: '<b>Reports</b>', icon: 'chart-bar', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')]);

    $html = (string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]);

    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    expect($document->querySelector('[data-flux-sidebar-group-dropdown] > button')?->getAttribute('aria-label'))->toBe('<b>Reports</b>')
        ->and($html)->toContain('aria-label="&lt;b&gt;Reports&lt;/b&gt;"');
});

test('a top bar parent without a total puts no total attributes on its trigger', function (Item $item): void {
    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]), LIBXML_NOERROR);

    $trigger = $document->querySelector('[data-flux-navbar-items]');
    expect($trigger?->hasAttribute('badge:class'))->toBeFalse()
        ->and($trigger->hasAttribute('badge:data-navigation-total'))->toBeFalse()
        ->and($trigger->hasAttribute('data-navigation-total'))->toBeFalse();
})->with([
    'no badge' => fn (): Item => Item::make(label: 'Reports', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')]),
    'own badge' => fn (): Item => Item::make(label: 'Reports', badge: 9, children: [Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3)]),
]);

test('an item keeps only Flux color names', function (string $color, ?string $kept): void {
    $item = Item::make(label: 'Inbox', badgeColor: $color, iconColor: $color);

    expect($item->badgeColor)->toBe($kept)
        ->and($item->iconColor)->toBe($kept);
})->with([
    'a Flux name' => ['amber', 'amber'],
    'gray' => ['gray', null],
    'zinc' => ['zinc', null],
    'a Filament name' => ['danger', null],
    'an unknown name' => ['banana', null],
]);

test('a label sits in a marked span that truncates by default', function (string $selector): void {
    config(['system.navigation.wrap_labels' => false]);
    $item = Item::make(label: 'Reports', icon: 'chart-bar', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]), LIBXML_NOERROR);

    $label = $document->querySelector($selector);
    expect(trim($label?->textContent ?? ''))->not->toBeEmpty()
        ->and($label->classList->contains('truncate'))->toBeTrue()
        ->and($label->classList->contains('whitespace-normal'))->toBeFalse()
        ->and($label->closest('button, a')?->classList->contains('h-auto!'))->toBeFalse();
})->with([
    'a leaf' => '[data-flux-sidebar-item] [data-navigation-label]',
    'a heading' => '[data-flux-sidebar-group] > ui-tooltip > button [data-navigation-label]',
]);

test('a parent heading has a hidden tooltip with its label', function (?string $icon): void {
    $item = Item::make(label: 'Reports', icon: $icon, children: [Item::make(label: 'Sales', href: 'https://example.com/sales')]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]), LIBXML_NOERROR);

    $tooltip = $document->querySelector('ui-disclosure[data-flux-sidebar-group] > ui-tooltip');
    $content = $tooltip?->lastElementChild;
    expect($tooltip?->firstElementChild?->localName)->toBe('button')
        ->and($document->querySelector('ui-disclosure[data-flux-sidebar-group] button'))->toBe($tooltip->firstElementChild)
        ->and($document->querySelector('ui-disclosure[data-flux-sidebar-group]')?->lastElementChild?->querySelector('[data-flux-sidebar-item]'))->not->toBeNull()
        ->and($content?->hasAttribute('data-flux-tooltip-content'))->toBeTrue()
        ->and($content->classList->contains('hidden'))->toBeTrue()
        ->and(trim($content->textContent))->toBe('Reports');
})->with([
    'with an icon' => 'chart-bar',
    'without an icon' => null,
]);

test('a label wraps and its row grows when the app turns on wrapping', function (string $selector): void {
    config(['system.navigation.wrap_labels' => true]);
    $item = Item::make(label: 'Reports', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]), LIBXML_NOERROR);

    $label = $document->querySelector($selector);
    $row = $label?->closest('button, a');
    expect($label?->classList->contains('truncate'))->toBeFalse()
        ->and($label->classList->contains('whitespace-normal'))->toBeTrue()
        ->and($label->classList->contains('wrap-break-word'))->toBeTrue()
        ->and($label->classList->contains('text-start'))->toBeTrue()
        ->and(collect(['h-auto!', 'min-h-8', 'py-1!', 'in-data-flux-sidebar-on-mobile:min-h-10'])->every(fn (string $class): bool => $row?->classList->contains($class) ?? false))->toBeTrue();
})->with([
    'a leaf' => '[data-flux-sidebar-item] [data-navigation-label]',
    'a heading' => '[data-flux-sidebar-group] > ui-tooltip > button [data-navigation-label]',
]);

test('labels truncate when the app config has no wrapping key', function (): void {
    config(['system.navigation' => ['app' => Style::Sidebar]]);
    $item = Item::make(label: 'Sales', href: 'https://example.com/sales');

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]), LIBXML_NOERROR);

    expect($document->querySelector('[data-navigation-label]')?->classList->contains('truncate'))->toBeTrue();
});

test('a leaf escapes its label in its tooltip', function (): void {
    $item = Item::make(label: '<b>Sales</b>', href: 'https://example.com/sales');

    $html = (string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]);

    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    expect($html)->not->toContain('<b>Sales</b>')
        ->and($document->querySelector('b'))->toBeNull()
        ->and(trim($document->querySelector('[data-flux-sidebar-item] + [data-flux-tooltip-content]')?->textContent ?? ''))->toBe('<b>Sales</b>');
});

test('an item keeps a tooltip only when it is not empty', function (?string $tooltip, ?string $kept): void {
    $item = Item::make(label: 'PS-01', tooltip: $tooltip);

    expect($item->tooltip)->toBe($kept);
})->with([
    'text' => ['Permohonan Permit Binaan Sementara', 'Permohonan Permit Binaan Sementara'],
    'empty text' => ['', null],
    'only spaces' => ['   ', null],
    'left out' => [null, null],
]);

dataset('tooltip places', [
    'a sidebar leaf' => [Style::Sidebar, fn (?string $tooltip): Item => Item::make(label: 'PS-01', href: 'https://example.com/ps-01', tooltip: $tooltip), 'a[data-flux-sidebar-item][data-navigation-tooltip] + [data-flux-tooltip-content]'],
    'a disabled sidebar leaf' => [Style::Sidebar, fn (?string $tooltip): Item => Item::make(label: 'PS-01', href: 'https://example.com/ps-01', disabled: true, tooltip: $tooltip), 'button[data-flux-sidebar-item][disabled][data-navigation-tooltip] + [data-flux-tooltip-content]'],
    'a sidebar heading with an icon' => [Style::Sidebar, fn (?string $tooltip): Item => Item::make(label: 'PS-01', icon: 'chart-bar', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')], tooltip: $tooltip), '[data-flux-sidebar-group] > ui-tooltip > button[data-navigation-tooltip] + [data-flux-tooltip-content].hidden'],
    'a sidebar heading without an icon' => [Style::Sidebar, fn (?string $tooltip): Item => Item::make(label: 'PS-01', children: [Item::make(label: 'Sales', href: 'https://example.com/sales')], tooltip: $tooltip), '[data-flux-sidebar-group] > ui-tooltip > button[data-navigation-tooltip] + [data-flux-tooltip-content].hidden'],
    'a leaf in a sidebar flyout' => [Style::Sidebar, fn (?string $tooltip): Item => Item::make(label: 'Reports', icon: 'chart-bar', children: [Item::make(label: 'PS-01', href: 'https://example.com/ps-01', tooltip: $tooltip)]), '[data-flux-sidebar-group-dropdown] [data-flux-sidebar-item][data-navigation-tooltip] + [data-flux-tooltip-content]'],
    'a top bar item' => [Style::Topbar, fn (?string $tooltip): Item => Item::make(label: 'PS-01', href: 'https://example.com/ps-01', tooltip: $tooltip), 'ui-tooltip.contents[position="bottom center"] > a[data-flux-navbar-items] + [data-flux-tooltip-content]'],
    'a disabled top bar item' => [Style::Topbar, fn (?string $tooltip): Item => Item::make(label: 'PS-01', href: 'https://example.com/ps-01', disabled: true, tooltip: $tooltip), 'ui-tooltip.contents[position="bottom center"] > button[data-flux-navbar-items][disabled] + [data-flux-tooltip-content]'],
    'a top bar dropdown parent' => [Style::Topbar, fn (?string $tooltip): Item => Item::make(label: 'PS-01', children: [Item::make(label: 'Sales', href: 'https://example.com/sales', badge: 3)], tooltip: $tooltip), '[data-flux-dropdown] > ui-tooltip.contents[position="bottom center"]:first-child > [data-flux-navbar-items] + [data-flux-tooltip-content]'],
    'a top bar menu item' => [Style::Topbar, fn (?string $tooltip): Item => Item::make(label: 'Reports', children: [Item::make(label: 'PS-01', icon: 'inbox', href: 'https://example.com/ps-01', tooltip: $tooltip)]), '[data-flux-menu] > ui-tooltip.contents[position="right center"][data-flux-menu-item-has-icon] > [data-flux-menu-item] + [data-flux-tooltip-content]'],
    'a top bar submenu heading' => [Style::Topbar, fn (?string $tooltip): Item => Item::make(label: 'Reports', children: [Item::make(label: 'PS-01', children: [Item::make(label: 'Payroll', href: 'https://example.com/payroll')], tooltip: $tooltip)]), 'ui-submenu > [data-flux-menu-item] > ui-tooltip.contents[position="top center"] > span.flex-1 + [data-flux-tooltip-content]'],
]);

test('a tooltip shows its own text in each place', function (Style $style, Closure $make, string $selector): void {
    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $make('Permohonan Permit Binaan Sementara'), 'style' => $style]), LIBXML_NOERROR);

    expect(trim($document->querySelector($selector)?->textContent ?? ''))->toBe('Permohonan Permit Binaan Sementara')
        ->and(collect($document->querySelectorAll('[data-navigation-label], [data-flux-navbar-items], [data-flux-menu-item]'))->contains(fn (Element $element): bool => str_contains($element->textContent, 'PS-01')))->toBeTrue();
})->with('tooltip places');

test('a tooltip is escaped in each place', function (Style $style, Closure $make, string $selector): void {
    $html = (string) $this->blade('{{ $item->render($style) }}', ['item' => $make('<b>Permohonan</b>'), 'style' => $style]);

    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    expect($html)->not->toContain('<b>Permohonan</b>')
        ->and($document->querySelector('b'))->toBeNull()
        ->and(trim($document->querySelector($selector)?->textContent ?? ''))->toBe('<b>Permohonan</b>');
})->with('tooltip places');

test('an item without a tooltip renders no tooltip of its own, and an empty tooltip renders the same', function (Style $style, Closure $make, string $selector): void {
    $render = fn (?string $tooltip): string => (string) $this->blade('{{ $item->render($style) }}', ['item' => $make($tooltip), 'style' => $style]);

    $html = $render(null);

    expect(HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector($selector))->toBeNull()
        ->and($html)->not->toContain('data-navigation-tooltip')
        ->and($render(''))->toBe($html);
})->with('tooltip places');

test('a top bar without tooltips has no tooltips', function (): void {
    $item = Item::make(label: 'Reports', icon: 'chart-bar', children: [
        Item::make(label: 'Sales', icon: 'inbox', href: 'https://example.com/sales', badge: 3),
        Item::make(label: 'Finance', children: [Item::make(label: 'Payroll', href: 'https://example.com/payroll')]),
    ]);

    $html = (string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]);

    expect($html)->not->toContain('ui-tooltip')
        ->and($html)->not->toContain('data-flux-tooltip');
});

test('the flyout of a parent shows the tooltip in its heading and keeps the label as the name of its button', function (): void {
    $item = Item::make(label: 'PS-01', icon: 'chart-bar', badge: 2, children: [Item::make(label: 'Sales', href: 'https://example.com/sales')], tooltip: '<b>Permohonan</b>');

    $html = (string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Sidebar]);

    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $heading = $document->querySelector('[data-flux-sidebar-group-dropdown] [data-flux-menu-heading]');
    expect($heading?->textContent)->toContain('<b>Permohonan</b>')
        ->and($heading->textContent)->not->toContain('PS-01')
        ->and(trim($heading->querySelector('[data-flux-navlist-badge]')?->textContent ?? ''))->toBe('2')
        ->and($document->querySelector('[data-flux-sidebar-group-dropdown] > button')?->getAttribute('aria-label'))->toBe('PS-01')
        ->and($html)->not->toContain('<b>Permohonan</b>');
});

test('the tooltip of a menu item without an icon does not align the menu for an icon', function (): void {
    $item = Item::make(label: 'Reports', children: [Item::make(label: 'PS-01', href: 'https://example.com/ps-01', tooltip: 'Permohonan Permit Binaan Sementara')]);

    $document = HTMLDocument::createFromString((string) $this->blade('{{ $item->render($style) }}', ['item' => $item, 'style' => Style::Topbar]), LIBXML_NOERROR);

    $tooltip = $document->querySelector('[data-flux-menu] > ui-tooltip');
    expect($tooltip)->not->toBeNull()
        ->and($tooltip->hasAttribute('data-flux-menu-item-has-icon'))->toBeFalse()
        ->and($document->querySelector('[data-flux-menu-item-has-icon]'))->toBeNull();
});
