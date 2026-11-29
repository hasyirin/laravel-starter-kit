<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Http\Enums\Area;
use App\Livewire\Layouts\Internal\Navigation;
use Livewire\Livewire;

test('the internal sidebar links back to the app home page below a spacer', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'internal.access');
    $this->actingAs($user);

    $component = Livewire::test(Navigation::class);

    $component->assertSeeInOrder([route(Area::Internal->homeRoute()), 'data-flux-sidebar-spacer', route(Area::App->homeRoute())], false)
        ->assertDontSee(route(Area::System->homeRoute()));
});

test('the internal sidebar shows the system link to users with system access', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'internal.access', 'system.access');
    $this->actingAs($user);

    $component = Livewire::test(Navigation::class);

    $component->assertSee(route(Area::System->homeRoute()));
});

test('the users item sits under controls', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'internal.access', 'internal.controls.users.view-any');
    $this->actingAs($user);

    $component = Livewire::test(Navigation::class);

    $component->assertSeeInOrder([__('navigation.controls'), route('internal.controls.users.index')], false);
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
