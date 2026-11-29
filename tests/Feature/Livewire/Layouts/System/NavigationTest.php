<?php

declare(strict_types=1);

use App\Domain\Shared\Api\Models\ApiClient;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Http\Enums\Area;
use App\Livewire\Layouts\System\Navigation;
use Dom\HTMLDocument;
use Livewire\Livewire;

test('the system sidebar links back to the app home page below a spacer', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);

    $component = Livewire::test(Navigation::class);

    $component->assertSeeInOrder([route(Area::System->homeRoute()), 'data-flux-sidebar-spacer', route(Area::App->homeRoute())], false)
        ->assertDontSee(route(Area::Internal->homeRoute()));
});

test('the system sidebar shows the internal link to users with internal access', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'internal.access', 'system.access');
    $this->actingAs($user);

    $component = Livewire::test(Navigation::class);

    $component->assertSee(route(Area::Internal->homeRoute()));
});

test('the system sidebar shows the horizon link only to users who can view horizon', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);

    Livewire::test(Navigation::class)->assertDontSee(route('horizon.index'));

    grantPermissions($user, 'system.horizon.view');

    Livewire::test(Navigation::class)->assertSeeInOrder([route(Area::System->homeRoute()), route('horizon.index'), 'data-flux-sidebar-spacer'], false);
});

test('the horizon link loads the whole page, without wire:navigate', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access', 'system.horizon.view');
    $this->actingAs($user);

    $document = HTMLDocument::createFromString(Livewire::test(Navigation::class)->html(), LIBXML_NOERROR);
    $link = $document->querySelector('a[href="'.route('horizon.index').'"]');

    expect($link)->not->toBeNull()
        ->and($link?->hasAttribute('wire:navigate'))->toBeFalse();
});

test('the navigation links to the docs only in the local environment', function (string $environment, bool $shown): void {
    $this->seed(PermissionSeeder::class);
    app()->detectEnvironment(fn (): string => $environment);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(Navigation::class);

    expect(str_contains($component->html(), 'href="'.route('docs.components').'"'))->toBe($shown);
})->with([
    'local' => ['local', true],
    'production' => ['production', false],
]);

test('the system sidebar shows the audit log link only to users who can view the audit log', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);

    Livewire::test(Navigation::class)->assertDontSee(route('system.logs.audits'));

    grantPermissions($user, 'system.logs.audits.view');

    Livewire::test(Navigation::class)->assertSeeInOrder([route(Area::System->homeRoute()), route('system.logs.audits'), 'data-flux-sidebar-spacer'], false);
});

test('the system sidebar shows the message log link only to users who can view the message log', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);

    Livewire::test(Navigation::class)->assertDontSee(route('system.logs.messages'));

    grantPermissions($user, 'system.logs.messages.view');

    Livewire::test(Navigation::class)->assertSeeInOrder([route(Area::System->homeRoute()), route('system.logs.messages'), 'data-flux-sidebar-spacer'], false);
});

test('the system sidebar shows the API log link only to users who can view the API log', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);

    Livewire::test(Navigation::class)->assertDontSee(route('system.logs.api'));

    grantPermissions($user, 'system.logs.api.view');

    Livewire::test(Navigation::class)->assertSeeInOrder([route(Area::System->homeRoute()), route('system.logs.api'), 'data-flux-sidebar-spacer'], false);
});

test('the system sidebar shows the sign-in log link only to users who can view the sign-in log', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);

    Livewire::test(Navigation::class)->assertDontSee(route('system.logs.sign-ins'));

    grantPermissions($user, 'system.logs.sign-ins.view');

    Livewire::test(Navigation::class)->assertSeeInOrder([route(Area::System->homeRoute()), route('system.logs.sign-ins'), 'data-flux-sidebar-spacer'], false);
});

test('the API clients link stays current on the create page and on the page and tabs of an API client', function (Closure $url): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access', 'system.api-clients.view-any', 'system.api-clients.view', 'system.api-clients.create', 'system.api-clients.view-audit-log');
    $this->actingAs($user);

    $document = HTMLDocument::createFromString($this->get($url())->assertOk()->getContent(), LIBXML_NOERROR);

    expect($document->querySelector('a[href="'.route('system.api-clients.index').'"]')?->hasAttribute('data-current'))->toBeTrue();
})->with([
    'the list' => [fn (): string => route('system.api-clients.index')],
    'the create page' => [fn (): string => route('system.api-clients.create')],
    'the page of an API client' => [fn (): string => route('system.api-clients.show', ApiClient::factory()->create())],
    'a tab of an API client' => [fn (): string => route('system.api-clients.show', ['apiClient' => ApiClient::factory()->create(), 'tab' => 'audit'])],
]);
