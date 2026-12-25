<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Actions\UpdateRole;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\DataTables\Internal\Role\AuditLogDataTable;
use App\Livewire\Pages\Internal\Controls\Role\AuditEntryModal;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Filters\SelectFilter;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\Enums\ExportAuditEvent;
use Tests\Fixtures\Enums\RenamingAuditEvent;

beforeEach(function (): void {
    Livewire::withoutLazyLoading();
    $this->seed(PermissionSeeder::class);
    $this->actor = User::factory()->create(['name' => 'Ada Lovelace']);
    grantPermissions($this->actor, 'internal.access', 'internal.controls.roles.view', 'internal.controls.roles.view-audit-log');
    $this->actingAs($this->actor);
    $this->role = Role::query()->create(['name' => 'editor']);
    $this->other = Role::query()->create(['name' => 'other']);
});

test('the list shows only the changes to the role, with who made them', function (): void {
    UpdateRole::make()->execute($this->actor, $this->role, 'author', ['system.access']);
    $onRole = Activity::query()->whereMorphedTo('subject', $this->role)->latest('id')->firstOrFail();
    $onOther = Activity::query()->whereMorphedTo('subject', $this->other)->firstOrFail();

    Livewire::test(AuditLogDataTable::class, ['role' => $this->role])
        ->assertCanSeeTableRecords([$onRole])
        ->assertCanNotSeeTableRecords([$onOther])
        ->assertSee('Ada Lovelace');
});

test('the audit needs view-audit-log', function (string $component): void {
    revokePermissions($this->actor, 'internal.controls.roles.view-audit-log');

    Livewire::test($component, ['role' => $this->role])->assertForbidden();
})->with([AuditLogDataTable::class, AuditEntryModal::class]);

test('a row click opens the modal with the permissions that were removed and added', function (): void {
    $this->role->givePermissionTo('system.horizon.view');
    UpdateRole::make()->execute($this->actor, $this->role, null, ['internal.access']);
    $entry = Activity::query()->whereMorphedTo('subject', $this->role)->latest('id')->firstOrFail();

    Livewire::test(AuditLogDataTable::class, ['role' => $this->role])
        ->callAction(TestAction::make('view')->table($entry))
        ->assertDispatchedTo(AuditEntryModal::class, 'show', id: $entry->id);

    Livewire::test(AuditEntryModal::class, ['role' => $this->role])
        ->call('show', $entry->id)
        ->assertSeeInOrder(['Permissions', 'system.horizon.view', 'internal.access']);
});

test('the modal refuses an audit entry on another role', function (): void {
    $entry = Activity::query()->whereMorphedTo('subject', $this->other)->firstOrFail();

    Livewire::test(AuditEntryModal::class, ['role' => $this->role])
        ->call('show', $entry->id)
        ->assertNotFound();
});

test('the list and the modal show a change by a causer type that the app removed', function (): void {
    $entry = Activity::query()->whereMorphedTo('subject', $this->role)->firstOrFail();
    $entry->update(['causer_type' => 'gone_causer', 'causer_id' => 7]);

    Livewire::test(AuditLogDataTable::class, ['role' => $this->role])
        ->assertCanSeeTableRecords([$entry])
        ->assertTableColumnStateSet('causer_name', null, $entry);

    Livewire::test(AuditEntryModal::class, ['role' => $this->role])
        ->call('show', $entry->id)
        ->assertSet('showing', true);
});

test('the event filter of a role offers the generic events with their registered names, but no registered event with a new value', function (): void {
    config()->set('system.audit.events', [ExportAuditEvent::class, RenamingAuditEvent::class]);

    Livewire::test(AuditLogDataTable::class, ['role' => $this->role])
        ->assertTableFilterExists('event', fn (SelectFilter $filter): bool => $filter->getOptions() === [
            'created' => 'Added',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            'restored' => 'Restored',
        ]);
});
