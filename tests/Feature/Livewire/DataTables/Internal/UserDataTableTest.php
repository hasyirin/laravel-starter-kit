<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\UserStatus;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use App\Livewire\DataTables\Internal\UserDataTable;
use App\Livewire\Pages\Internal\Controls\User\ImpersonateModal;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\TextColumn;
use Livewire\Livewire;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

beforeEach(function (): void {
    config([
        'system.roles.system-admin' => 'system-admin',
        'system.permissions.bypass-authorization' => 'bypass-authorization',
    ]);
    Livewire::withoutLazyLoading();
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class]);

    $this->actor = User::factory()->create();
    grantPermissions($this->actor,
        'internal.access',
        'internal.controls.users.view-any',
        'internal.controls.users.view',
        'internal.controls.users.create',
        'internal.controls.users.delete',
    );
    $this->actingAs($this->actor);
});

test('the list shows name, email, and roles', function (): void {
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.test']);
    Profile::factory()->for($user)->withRoles('system-admin')->create();

    Livewire::test(UserDataTable::class)
        ->assertCanSeeTableRecords([$user])
        ->assertSee('Ada Lovelace')
        ->assertSee('ada@example.test')
        ->assertSee('System Administrator');
});

test('a deleted user is not listed', function (): void {
    $user = User::factory()->create();
    $user->delete();

    Livewire::test(UserDataTable::class)->assertCanNotSeeTableRecords([$user]);
});

test('the delete action is hidden on your own row', function (): void {
    $other = User::factory()->create();

    Livewire::test(UserDataTable::class)
        ->assertActionVisible(TestAction::make('delete')->table($other))
        ->assertActionHidden(TestAction::make('delete')->table($this->actor));
});

test('during an impersonation the delete action is hidden on the row of the impersonator, also with bypass', function (bool $bypass): void {
    if ($bypass) {
        grantPermissions($this->actor, 'bypass-authorization');
    }

    $impersonator = User::factory()->create();
    $third = User::factory()->create();
    Impersonation::begin($impersonator, signedInPage());

    Livewire::test(UserDataTable::class)
        ->assertActionVisible(TestAction::make('delete')->table($third))
        ->assertActionHidden(TestAction::make('delete')->table($impersonator));
})->with(['without bypass' => false, 'with bypass' => true]);

test('the delete action is hidden without the delete permission', function (): void {
    $other = User::factory()->create();
    revokePermissions($this->actor, 'internal.controls.users.delete');

    Livewire::test(UserDataTable::class)
        ->assertActionHidden(TestAction::make('delete')->table($other));
});

test('the delete action soft deletes the user', function (): void {
    $other = User::factory()->create();

    Livewire::test(UserDataTable::class)
        ->callAction(TestAction::make('delete')->table($other));

    expect($other->fresh()->trashed())->toBeTrue();
});

test('the create action goes to the create page', function (): void {
    $this->skipUnlessFeature(Feature::UserCreation);

    Livewire::test(UserDataTable::class)
        ->assertActionVisible(TestAction::make('create')->table())
        ->callAction(TestAction::make('create')->table())
        ->assertRedirect(route('internal.controls.users.create'));
});

test('the create action is hidden without user creation, also with the create permission', function (): void {
    $this->disableFeature(Feature::UserCreation);

    Livewire::test(UserDataTable::class)
        ->assertActionHidden(TestAction::make('create')->table());
});

test('the row click opens the user', function (): void {
    $other = User::factory()->create();

    Livewire::test(UserDataTable::class)
        ->callAction(TestAction::make('view')->table($other))
        ->assertRedirect(route('internal.controls.users.show', $other));
});

test('the impersonate action is hidden without the impersonate permission', function (): void {
    $other = User::factory()->create();
    grantPermissions($this->actor, 'internal.controls.users.update');

    Livewire::test(UserDataTable::class)
        ->assertActionHidden(TestAction::make('impersonate')->table($other));
});

test('the impersonate action is hidden on your own row', function (): void {
    $other = User::factory()->create();
    grantPermissions($this->actor, 'internal.controls.users.update', 'internal.controls.users.impersonate');

    Livewire::test(UserDataTable::class)
        ->assertActionVisible(TestAction::make('impersonate')->table($other))
        ->assertActionHidden(TestAction::make('impersonate')->table($this->actor));
});

test('the impersonate action opens the impersonate modal', function (): void {
    $other = User::factory()->create();
    grantPermissions($this->actor, 'internal.controls.users.update', 'internal.controls.users.impersonate');

    Livewire::test(UserDataTable::class)
        ->callAction(TestAction::make('impersonate')->table($other))
        ->assertDispatchedTo(ImpersonateModal::class, 'show', id: $other->id);
});

test('the impersonate action is hidden on your own row, also with bypass', function (): void {
    grantPermissions($this->actor, 'bypass-authorization');

    Livewire::test(UserDataTable::class)
        ->assertActionHidden(TestAction::make('impersonate')->table($this->actor));
});

test('the list finds a user by phone number', function (): void {
    $user = User::factory()->create(['phone' => '+60123456789']);
    $other = User::factory()->create(['phone' => '+60198765432']);

    Livewire::test(UserDataTable::class)
        ->searchTable('+60123456789')
        ->assertCanSeeTableRecords([$user])
        ->assertCanNotSeeTableRecords([$other]);
});

test('the list shows the status as a label in the color of the status', function (): void {
    $active = User::factory()->create();
    $deactivated = User::factory()->deactivated()->create();

    Livewire::test(UserDataTable::class)
        ->assertTableColumnFormattedStateSet('status', 'Active', $active)
        ->assertTableColumnFormattedStateSet('status', 'Deactivated', $deactivated)
        ->assertTableColumnExists('status', fn (TextColumn $column): bool => $column->isBadge() && $column->getColor($column->getState()) === UserStatus::Active->getColor(), $active)
        ->assertTableColumnExists('status', fn (TextColumn $column): bool => $column->getColor($column->getState()) === UserStatus::Deactivated->getColor(), $deactivated);
});

test('the status filter keeps only the users with the chosen status', function (): void {
    $active = User::factory()->create();
    $deactivated = User::factory()->deactivated()->create();

    Livewire::test(UserDataTable::class)
        ->filterTable('status', UserStatus::Deactivated->value)
        ->assertCanSeeTableRecords([$deactivated])
        ->assertCanNotSeeTableRecords([$active, $this->actor])
        ->filterTable('status', UserStatus::Active->value)
        ->assertCanSeeTableRecords([$active, $this->actor])
        ->assertCanNotSeeTableRecords([$deactivated]);
});

test('a status filter with an unknown value matches no user', function (string $property, mixed $value): void {
    User::factory()->create();
    User::factory()->deactivated()->create();

    Livewire::test(UserDataTable::class)
        ->set($property, $value)
        ->assertOk()
        ->assertCountTableRecords(0);
})->with([
    'an unknown status' => ['tableFilters.status.value', 'suspended'],
    'a list for the value' => ['tableFilters.status.value', ['deactivated']],
    'text for the state' => ['tableFilters.status', 'x'],
]);

test('a blank status filter keeps every user', function (?string $value): void {
    $active = User::factory()->create();
    $deactivated = User::factory()->deactivated()->create();

    Livewire::test(UserDataTable::class)
        ->set('tableFilters.status.value', $value)
        ->assertOk()
        ->assertCanSeeTableRecords([$active, $deactivated, $this->actor]);
})->with(['null' => [null], 'an empty string' => ['']]);
