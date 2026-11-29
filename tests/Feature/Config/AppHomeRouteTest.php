<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\Components\Navigation\Style;
use App\Livewire\Layouts\App\Navigation as AppNavigation;
use App\Livewire\Layouts\Internal\Navigation as InternalNavigation;
use App\Livewire\Layouts\Local\Navigation as LocalNavigation;
use App\Livewire\Layouts\System\Navigation as SystemNavigation;
use Dom\Element;
use Dom\HTMLDocument;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['system.app_home_route' => 'settings']);
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'internal.access', 'system.access');
    $this->actingAs($user);
});

test('the app navigation item links to the home page of the app area', function (string $navigation): void {
    Livewire::test($navigation)->assertSeeHtml('href="'.route('settings').'"');
})->with([
    'the app navigation' => AppNavigation::class,
    'the internal navigation' => InternalNavigation::class,
    'the system navigation' => SystemNavigation::class,
    'the local navigation' => LocalNavigation::class,
]);

test('the logo links to the home page of the app area', function (Style $style): void {
    config(['system.navigation.app' => $style]);

    $document = HTMLDocument::createFromString((string) $this->get(route('settings'))->getContent(), LIBXML_NOERROR);
    $logoLinks = collect($document->querySelectorAll('a[href]'))
        ->filter(fn (Element $link): bool => str_contains((string) $link->textContent, config()->string('app.name')))
        ->map(fn (Element $link): ?string => $link->getAttribute('href'));

    expect($logoLinks)->not->toBeEmpty()
        ->and($logoLinks->unique()->all())->toBe([route('settings')]);
})->with(Style::cases());

test('the signed-in page is the home page of the app area', function (): void {
    expect(signedInPage())->toBe(route('settings'));
});
