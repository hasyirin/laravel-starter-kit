<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Http\Enums\Area;
use App\Livewire\Layouts\App\Navigation;
use Dom\HTMLDocument;
use Livewire\Livewire;

test('the navigation shows the system link below a spacer to users with system access', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);

    $component = Livewire::test(Navigation::class);

    $component->assertSeeInOrder([route(Area::App->homeRoute()), 'data-flux-sidebar-spacer', route(Area::System->homeRoute())], false);
});

test('the navigation shows the internal link below a spacer to users with internal access', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'internal.access');
    $this->actingAs($user);

    $component = Livewire::test(Navigation::class);

    $component->assertSeeInOrder([route(Area::App->homeRoute()), 'data-flux-sidebar-spacer', route(Area::Internal->homeRoute())], false)
        ->assertDontSee(route(Area::System->homeRoute()));
});

test('the navigation hides the internal and system links and their spacer from users without access', function (): void {
    $this->seed(PermissionSeeder::class);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(Navigation::class);

    $component->assertSee(route(Area::App->homeRoute()))
        ->assertDontSee(route(Area::Internal->homeRoute()))
        ->assertDontSee(route(Area::System->homeRoute()))
        ->assertDontSeeHtml('data-flux-sidebar-spacer');
});

test('the navigation marks the item of the current page', function (): void {
    $this->actingAs(User::factory()->create());

    $response = $this->get(signedInPage());

    $response->assertOk();

    $document = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    expect($document->querySelector('a[data-flux-sidebar-item][data-current][href="'.route(Area::App->homeRoute()).'"]'))->not->toBeNull();
});

test('the navigation links to the docs only in the local environment', function (string $environment, bool $shown): void {
    app()->detectEnvironment(fn (): string => $environment);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(Navigation::class);

    expect(str_contains($component->html(), 'href="'.route('docs.components').'"'))->toBe($shown);
})->with([
    'local' => ['local', true],
    'production' => ['production', false],
]);
