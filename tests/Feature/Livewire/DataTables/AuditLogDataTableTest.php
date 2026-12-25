<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\DataTables\System\AuditLogDataTable;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\Livewire\DataTables\DossierAuditLogDataTable;
use Tests\Fixtures\Models\Dossier;

beforeEach(function (): void {
    Livewire::withoutLazyLoading();
    Schema::create('dossiers', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->timestampsTz();
        $table->softDeletesTz();
    });
    Relation::morphMap(['dossier' => Dossier::class]);
    $this->actingAs(User::factory()->create());
});

test('the event filter of an audit table offers only the generic events by default', function (): void {
    $this->seed(PermissionSeeder::class);
    grantPermissions(auth()->user(), 'system.access', 'system.logs.audits.view');

    Livewire::test(AuditLogDataTable::class)
        ->assertTableFilterExists('event', fn (SelectFilter $filter): bool => $filter->getOptions() === [
            'created' => 'Created',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            'restored' => 'Restored',
        ]);
});

test('an audit table for the records of one model can offer the events that the model names', function (): void {
    Livewire::test(DossierAuditLogDataTable::class)
        ->assertTableFilterExists('event', fn (SelectFilter $filter): bool => $filter->getOptions() === [
            'created' => 'Opened',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            'restored' => 'Restored',
            'sealed' => 'Sealed',
        ]);
});

test('the event filter keeps only the entries with a named event', function (): void {
    $dossier = Dossier::query()->create(['name' => 'Case file']);
    $sealed = activity()->performedOn($dossier)->event('sealed')->log('sealed');
    $updated = activity()->performedOn($dossier)->event('updated')->log('updated');

    Livewire::test(DossierAuditLogDataTable::class)
        ->filterTable('event', ['sealed'])
        ->assertCanSeeTableRecords([$sealed])
        ->assertCanNotSeeTableRecords([$updated]);
});

test('an entry shows the event that the model names, also when the model of its causer is gone', function (): void {
    $dossier = Dossier::query()->create(['name' => 'Case file']);
    $sealed = activity()->performedOn($dossier)->event('sealed')->log('sealed');
    Activity::query()->whereKey($sealed->getKey())->update(['causer_type' => 'gone_causer', 'causer_id' => 5]);

    Livewire::test(DossierAuditLogDataTable::class)
        ->assertTableColumnStateSet('event', 'Sealed', $sealed)
        ->assertTableColumnStateSet('causer_name', null, $sealed);
});
