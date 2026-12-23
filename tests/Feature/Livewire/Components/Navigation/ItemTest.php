<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\Components\Navigation\Item;
use App\Livewire\Components\Navigation\Style;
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
