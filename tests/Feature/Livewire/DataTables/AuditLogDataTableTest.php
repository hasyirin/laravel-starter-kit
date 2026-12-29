<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\DataTables\AuditLogDataTable as BaseAuditLogDataTable;
use App\Livewire\DataTables\System\AuditLogDataTable;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\Livewire\DataTables\DossierAuditLogDataTable;
use Tests\Fixtures\Livewire\DataTables\ValuesAuditLogDataTable;
use Tests\Fixtures\Models\Dossier;
use Tests\Fixtures\Models\Note;
use Tests\Fixtures\Models\Notebook;

beforeEach(function (): void {
    Livewire::withoutLazyLoading();
    Schema::create('fixture_dossiers', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->timestampsTz();
        $table->softDeletesTz();
    });
    Relation::morphMap(['dossier' => Dossier::class]);
    config()->set('system.audit.events', []);
    $this->actingAs(User::factory()->create());
});

test('the event filter of the system audit log offers only the generic events when the app registers none', function (): void {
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

/**
 * @param  array<string, mixed>  $old
 * @param  array<string, mixed>  $new
 */
function dossierChangeEntry(string $event, array $old, array $new): Activity
{
    $dossier = Dossier::query()->create(['name' => 'Case file']);

    return activity()
        ->performedOn($dossier)
        ->event($event)
        ->withChanges(['old' => $old, 'attributes' => $new])
        ->log($event);
}

/**
 * @param  class-string<BaseAuditLogDataTable>  $table
 */
function auditChangesCell(string $table, Activity $entry): string
{
    $html = Livewire::test($table)
        ->instance()
        ->getTable()
        ->getColumn('changes')
        ->record($entry)
        ->toEmbeddedHtml();

    return str($html)->squish()->value();
}

test('the changes column shows only the changed field names by default, cut at 60 characters', function (): void {
    $entry = dossierChangeEntry('updated', ['name' => 'Old secret', 'code' => 'A-1'], [
        'name' => 'New secret',
        'code' => 'B-2',
        'first_very_long_field_name' => 'x',
        'second_very_long_field_name' => 'y',
    ]);

    $cell = auditChangesCell(DossierAuditLogDataTable::class, $entry);

    expect($cell)
        ->toContain('Name, reference, First Very Long Field Name, Second Very Lon...')
        ->not->toContain('secret')
        ->not->toContain('<del')
        ->not->toContain('<ins')
        ->not->toContain('fi-wrapped');
});

test('the changes column runs no query by default for a changed field that points to another record', function (): void {
    Schema::create('fixture_notebooks', function (Blueprint $table): void {
        $table->id();
        $table->timestamps();
        $table->softDeletes();
    });
    Relation::morphMap(['note' => Note::class]);
    $notebook = Notebook::query()->create();
    $entry = new Activity([
        'subject_type' => 'note',
        'subject_id' => 1,
        'event' => 'updated',
        'attribute_changes' => ['old' => ['notebook_id' => null], 'attributes' => ['notebook_id' => $notebook->id]],
    ]);
    $column = Livewire::test(DossierAuditLogDataTable::class)
        ->instance()
        ->getTable()
        ->getColumn('changes')
        ->record($entry);
    DB::enableQueryLog();

    $cell = $column->toEmbeddedHtml();

    expect(DB::getQueryLog())->toBeEmpty()
        ->and($cell)->toContain('Notebook');
});

test('the changes column can show the old and the new value of a changed field, labelled for screen readers', function (): void {
    $entry = dossierChangeEntry('updated', ['code' => 'A-1'], ['code' => 'B-2']);

    $cell = auditChangesCell(ValuesAuditLogDataTable::class, $entry);

    expect($cell)
        ->toContain('<span>reference:</span>')
        ->toContain('<del class="inline-block text-zinc-500 line-through dark:text-zinc-400"> <span class="sr-only">Old value:&nbsp;</span> Alpha one </del>')
        ->toContain('<ins class="inline-block font-bold no-underline"> <span class="sr-only">New value:&nbsp;</span> B-2 </ins>')
        ->toContain('fi-wrapped');
});

test('the values of a created entry show only the new value, and of a deleted entry only the old value', function (string $event, array $old, array $new, string $shown, string $hidden): void {
    $entry = dossierChangeEntry($event, $old, $new);

    $cell = auditChangesCell(ValuesAuditLogDataTable::class, $entry);

    expect($cell)
        ->toContain('Case file')
        ->toContain($shown)
        ->not->toContain($hidden);
})->with([
    'created' => ['created', [], ['name' => 'Case file'], '<ins', '<del'],
    'deleted' => ['deleted', ['name' => 'Case file'], [], '<del', '<ins'],
]);

test('the values show at most 3 changes, then how many more there are', function (string $locale, string $more): void {
    $entry = dossierChangeEntry('updated', [], ['first' => '1', 'second' => '2', 'third' => '3', 'fourth' => '4', 'fifth' => '5']);
    app()->setLocale($locale);

    $cell = auditChangesCell(ValuesAuditLogDataTable::class, $entry);

    expect($cell)
        ->toContain('Third:')
        ->not->toContain('Fourth:')
        ->not->toContain('Fifth:')
        ->toContain($more);
})->with([
    'English' => ['en', 'and 2 more'],
    'Malay' => ['ms', 'dan 2 lagi'],
]);

test('a long value is cut at 40 characters in the row', function (): void {
    $entry = dossierChangeEntry('updated', [], ['name' => str_repeat('a', 39).'bcd']);

    $cell = auditChangesCell(ValuesAuditLogDataTable::class, $entry);

    expect($cell)
        ->toContain(str_repeat('a', 39).'b... </ins>')
        ->not->toContain('bc');
});

test('the values and field labels of a change never render as HTML, and are cut before they are escaped', function (array $others, int $listItems): void {
    trans()->addLines(['validation.attributes.remark' => '<b onclick="alert(1)">Remark</b>'], 'en');
    $entry = dossierChangeEntry('updated', ['remark' => '<img src=x onerror=alert(1)>'], ['remark' => str_repeat('a', 39).'<b>', ...$others]);

    $cell = auditChangesCell(ValuesAuditLogDataTable::class, $entry);

    expect($cell)
        ->toContain('&lt;b onclick=&quot;alert(1)&quot;&gt;Remark&lt;/b&gt;:')
        ->toContain('&lt;img src=x onerror=alert(1)&gt; </del>')
        ->toContain(str_repeat('a', 39).'&lt;... </ins>')
        ->not->toContain('<img')
        ->not->toContain('<b')
        ->and(substr_count($cell, '<li'))->toBe($listItems);
})->with([
    'one change' => [[], 0],
    'two changes' => [['name' => 'Case file'], 2],
]);

test('an entry without changes shows an empty changes cell when the values are on', function (): void {
    $entry = dossierChangeEntry('sealed', [], []);

    $cell = auditChangesCell(ValuesAuditLogDataTable::class, $entry);

    expect(trim(strip_tags($cell)))->toBeEmpty()
        ->and($cell)->not->toContain('<li');
});

test('the subject wraps only when the row shows the values', function (string $table, bool $wraps): void {
    $column = Livewire::test($table)->instance()->getTable()->getColumn('subject_label');

    expect($column->canWrap())->toBe($wraps)
        ->and($column->hasWrap())->toBe($wraps)
        ->and($column->hasExtraAttributes())->toBe($wraps);
})->with([
    'names only' => [DossierAuditLogDataTable::class, false],
    'values' => [ValuesAuditLogDataTable::class, true],
]);
