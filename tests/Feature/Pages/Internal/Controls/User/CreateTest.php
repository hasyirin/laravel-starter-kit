<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Organization\Models\Department;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Organization\Models\Position;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\Components\Option;
use App\Livewire\Pages\Internal\Controls\User\Create;
use Livewire\Livewire;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

beforeEach(function (): void {
    $this->skipUnlessFeature(Feature::UserCreation);

    $this->seed(PermissionSeeder::class);
    $this->actor = User::factory()->create();
    grantPermissions($this->actor, 'internal.access');
    $this->actingAs($this->actor);
});

test('creating a user needs create', function (): void {
    $this->get(route('internal.controls.users.create'))->assertForbidden();

    grantPermissions($this->actor, 'internal.controls.users.create');

    $this->get(route('internal.controls.users.create'))->assertOk()->assertSeeLivewire(Create::class);
});

test('a new user opens on their page', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create');
    $organization = Organization::factory()->create();
    $department = Department::factory()->create(['organization_id' => $organization->id]);
    $position = Position::factory()->forDepartment($department)->create();

    Livewire::test(Create::class)
        ->set('form.name', 'New Person')
        ->set('form.email', 'new.person@example.com')
        ->set('form.phone', '+60123456781')
        ->set('form.password', 'Str0ng-Passw0rd!')
        ->set('form.password_confirmation', 'Str0ng-Passw0rd!')
        ->set('form.organization_id', $organization->id)
        ->set('form.department_id', $department->id)
        ->set('form.position_id', $position->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'User created.')
        ->assertRedirect(route('internal.controls.users.show', User::query()->where('email', 'new.person@example.com')->firstOrFail()));

    $profile = User::query()->where('email', 'new.person@example.com')->firstOrFail()->profile;
    expect($profile->organization_id)->toBe($organization->id)
        ->and($profile->department_id)->toBe($department->id)
        ->and($profile->position_id)->toBe($position->id);
});

test('a new user gets the ticked roles and permissions', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create', 'internal.controls.users.update-roles', 'internal.controls.users.update-permissions');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);

    Livewire::test(Create::class)
        ->set('form.name', 'New Person')
        ->set('form.email', 'new.person@example.com')
        ->set('form.phone', '+60123456782')
        ->set('form.password', 'Str0ng-Passw0rd!')
        ->set('form.password_confirmation', 'Str0ng-Passw0rd!')
        ->set('form.roles', ['editor'])
        ->set('form.permissions', ['internal.access'])
        ->call('save')
        ->assertHasNoErrors();

    $profile = User::query()->where('email', 'new.person@example.com')->firstOrFail()->profile;
    expect($profile->getRoleNames()->all())->toBe(['editor'])
        ->and($profile->getPermissionNames()->all())->toBe(['internal.access']);
});

test('roles and permissions are left out without update-roles and update-permissions', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);

    $component = Livewire::test(Create::class);

    expect(collect($component->instance()->roleOptions)->every(fn (Option $option): bool => $option->isDisabled()))->toBeTrue()
        ->and($component->instance()->editable('permissions'))->toBeFalse();

    $component
        ->set('form.name', 'New Person')
        ->set('form.email', 'new.person@example.com')
        ->set('form.phone', '+60123456783')
        ->set('form.password', 'Str0ng-Passw0rd!')
        ->set('form.password_confirmation', 'Str0ng-Passw0rd!')
        ->set('form.roles', ['editor'])
        ->set('form.permissions', ['internal.access'])
        ->call('save')
        ->assertHasNoErrors();

    $profile = User::query()->where('email', 'new.person@example.com')->firstOrFail()->profile;
    expect($profile->getRoleNames()->all())->toBe([])
        ->and($profile->getPermissionNames()->all())->toBe([]);
});

test('a position without a department can be picked without a department', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create');
    $position = Position::factory()->create();

    $component = Livewire::test(Create::class)->set('form.organization_id', $position->organization_id);

    expect($component->instance()->positions->all())->toBe([$position->id => $position->name]);

    $component
        ->set('form.name', 'New Person')
        ->set('form.email', 'new.person@example.com')
        ->set('form.phone', '+60123456784')
        ->set('form.password', 'Str0ng-Passw0rd!')
        ->set('form.password_confirmation', 'Str0ng-Passw0rd!')
        ->set('form.position_id', $position->id)
        ->call('save')
        ->assertHasNoErrors();

    $profile = User::query()->where('email', 'new.person@example.com')->firstOrFail()->profile;
    expect($profile->position_id)->toBe($position->id)
        ->and($profile->department_id)->toBeNull();
});

test('a department of another organization is refused', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create');
    $organization = Organization::factory()->create();
    $foreignDepartment = Department::factory()->create();

    Livewire::test(Create::class)
        ->set('form.name', 'New Person')
        ->set('form.email', 'new.person@example.com')
        ->set('form.phone', '+60123456785')
        ->set('form.password', 'Str0ng-Passw0rd!')
        ->set('form.password_confirmation', 'Str0ng-Passw0rd!')
        ->set('form.organization_id', $organization->id)
        ->set('form.department_id', $foreignDepartment->id)
        ->call('save')
        ->assertHasErrors('form.department_id');

    expect(User::query()->where('email', 'new.person@example.com')->exists())->toBeFalse();
});

test('changing the organization clears the placement that no longer fits', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create');
    $department = Department::factory()->create();
    $position = Position::factory()->forDepartment($department)->create();
    $other = Organization::factory()->create();

    Livewire::test(Create::class)
        ->set('form.organization_id', $department->organization_id)
        ->set('form.department_id', $department->id)
        ->set('form.position_id', $position->id)
        ->set('form.organization_id', $other->id)
        ->assertSet('form.department_id', null)
        ->assertSet('form.position_id', null);
});

test('clearing the organization empties the placement', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create');
    $department = Department::factory()->create();

    Livewire::test(Create::class)
        ->set('form.organization_id', $department->organization_id)
        ->set('form.department_id', $department->id)
        ->set('form.organization_id', '')
        ->assertSet('form.organization_id', null)
        ->assertSet('form.department_id', null);
});

test('the password is required on create', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create');

    Livewire::test(Create::class)
        ->set('form.name', 'New Person')
        ->set('form.email', 'new.person@example.com')
        ->set('form.phone', '+60123456786')
        ->call('save')
        ->assertHasErrors('form.password');
});

test('a new user needs a phone number', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.create');

    Livewire::test(Create::class)
        ->set('form.name', 'New Person')
        ->set('form.email', 'new.person@example.com')
        ->set('form.password', 'Str0ng-Passw0rd!')
        ->set('form.password_confirmation', 'Str0ng-Passw0rd!')
        ->call('save')
        ->assertHasErrors(['form.phone' => 'required']);
});

test('a new user who gets bypass may have no phone number', function (string $property, string $key): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, config()->string('system.permissions.bypass-authorization'));

    Livewire::test(Create::class)
        ->set('form.name', 'New Admin')
        ->set('form.email', 'new.admin@example.com')
        ->set('form.password', 'Str0ng-Passw0rd!')
        ->set('form.password_confirmation', 'Str0ng-Passw0rd!')
        ->set($property, [config()->string($key)])
        ->call('save')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'new.admin@example.com')->value('phone'))->toBeNull();
})->with([
    'through the system-admin role' => ['form.roles', 'system.roles.system-admin'],
    'through the bypass permission' => ['form.permissions', 'system.permissions.bypass-authorization'],
]);
