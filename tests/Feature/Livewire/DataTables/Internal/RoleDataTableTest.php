<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Livewire\DataTables\Internal\RoleDataTable;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

beforeEach(function (): void {
    Livewire::withoutLazyLoading();
    $this->seed(PermissionSeeder::class);
    $this->actor = User::factory()->create();
    grantPermissions($this->actor, 'internal.access', 'internal.controls.roles.view-any', 'internal.controls.roles.create', 'internal.controls.roles.delete');
    $this->actingAs($this->actor);
    $this->role = Role::query()->create(['name' => 'editor']);
});

test('the list shows the label of each role', function (): void {
    config(['system.roles.system-admin' => 'system-admin']);
    $this->seed(SystemAdminRoleSeeder::class);

    Livewire::test(RoleDataTable::class)
        ->assertCanSeeTableRecords([$this->role, Role::findByName('system-admin')])
        ->assertSee('editor')
        ->assertSee(__('user/roles.system-admin'));
});

test('the table refuses a user without view-any', function (): void {
    revokePermissions($this->actor, 'internal.controls.roles.view-any');

    Livewire::test(RoleDataTable::class)->assertForbidden();
});

test('the create action goes to the create page', function (): void {
    Livewire::test(RoleDataTable::class)
        ->callAction(TestAction::make('create')->table())
        ->assertRedirect(route('internal.controls.roles.create'));
});

test('the row click opens the role', function (): void {
    Livewire::test(RoleDataTable::class)
        ->callAction(TestAction::make('view')->table($this->role))
        ->assertRedirect(route('internal.controls.roles.show', $this->role));
});

test('the list leaves out a deleted role', function (): void {
    $deleted = Role::query()->create(['name' => 'author']);
    $deleted->delete();

    Livewire::test(RoleDataTable::class)
        ->assertCanSeeTableRecords([$this->role])
        ->assertCanNotSeeTableRecords([$deleted]);
});

test('the delete action deletes a role that no user holds', function (): void {
    Livewire::test(RoleDataTable::class)
        ->callAction(TestAction::make('delete')->table($this->role));

    expect(Role::query()->whereKey($this->role->id)->exists())->toBeFalse();
});

test('the delete action shows on a role that only an old profile has', function (): void {
    $user = User::factory()->create();
    grantRoles($user, $this->role);
    Profile::factory()->for($user)->create();

    Livewire::test(RoleDataTable::class)->assertActionVisible(TestAction::make('delete')->table($this->role));
});

test('the delete action is hidden without the delete permission', function (): void {
    revokePermissions($this->actor, 'internal.controls.roles.delete');

    Livewire::test(RoleDataTable::class)->assertActionHidden(TestAction::make('delete')->table($this->role));
});

test('the delete action is hidden on a system role and a role that a user holds, also with bypass', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, config()->string('system.permissions.bypass-authorization'));
    $granted = Role::query()->create(['name' => 'author']);
    Profile::factory()->for(User::factory())->withRoles('editor')->create();
    User::factory()->create()->assignRole($granted);

    Livewire::test(RoleDataTable::class)
        ->assertActionHidden(TestAction::make('delete')->table($this->role))
        ->assertActionHidden(TestAction::make('delete')->table($granted))
        ->assertActionHidden(TestAction::make('delete')->table(Role::findByName(config()->string('system.roles.system-admin'))));
});
