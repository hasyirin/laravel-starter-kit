<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\Pages\Internal\Controls\Role\Create;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(PermissionSeeder::class);
    $this->actor = User::factory()->create();
    grantPermissions($this->actor, 'internal.access');
    $this->actingAs($this->actor);
});

test('creating a role needs create', function (): void {
    $this->get(route('internal.controls.roles.create'))->assertForbidden();

    grantPermissions($this->actor, 'internal.controls.roles.create');

    $this->get(route('internal.controls.roles.create'))->assertOk()->assertSeeLivewire(Create::class);
});

test('a new role opens on its page with the ticked permissions', function (): void {
    grantPermissions($this->actor, 'internal.controls.roles.create', 'internal.controls.roles.update-permissions');

    Livewire::test(Create::class)
        ->set('form.name', 'editor')
        ->set('form.permissions', ['system.access'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'Role created.')
        ->assertRedirect(route('internal.controls.roles.show', Role::findByName('editor')));

    expect(Role::findByName('editor')->getPermissionNames()->all())->toBe(['system.access']);
});

test('the permissions are left out without update-permissions', function (): void {
    grantPermissions($this->actor, 'internal.controls.roles.create');

    Livewire::test(Create::class)
        ->set('form.name', 'editor')
        ->set('form.permissions', ['system.access'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Role::findByName('editor')->permissions)->toBeEmpty();
});

test('the name is required and unique', function (): void {
    grantPermissions($this->actor, 'internal.controls.roles.create');
    Role::query()->create(['name' => 'editor']);

    Livewire::test(Create::class)
        ->call('save')
        ->assertHasErrors(['form.name' => 'required'])
        ->set('form.name', 'editor')
        ->call('save')
        ->assertHasErrors(['form.name' => 'unique']);
});

test('a new role can take the name of a deleted role', function (): void {
    grantPermissions($this->actor, 'internal.controls.roles.create');
    Role::query()->create(['name' => 'editor'])->delete();

    Livewire::test(Create::class)
        ->set('form.name', 'editor')
        ->call('save')
        ->assertHasNoErrors();

    expect(Role::query()->where('name', 'editor')->count())->toBe(1)
        ->and(Role::withTrashed()->where('name', 'editor')->count())->toBe(2);
});

test('bypass-authorization is refused without bypass', function (): void {
    grantPermissions($this->actor, 'internal.controls.roles.create', 'internal.controls.roles.update-permissions');

    Livewire::test(Create::class)
        ->set('form.name', 'owner')
        ->set('form.permissions', [config()->string('system.permissions.bypass-authorization')])
        ->call('save')
        ->assertHasErrors(['form.permissions.0']);

    expect(Role::query()->where('name', 'owner')->exists())->toBeFalse();
});

test('the name of a new role is editable', function (): void {
    grantPermissions($this->actor, 'internal.controls.roles.create');

    expect(Livewire::test(Create::class)->instance()->editable('name'))->toBeTrue();
});
