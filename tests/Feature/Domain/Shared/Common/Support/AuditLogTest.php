<?php

declare(strict_types=1);

use App\Domain\Shared\Api\Models\ApiClient;
use App\Domain\Shared\Common\Support\AuditLog;
use App\Domain\Shared\Letter\Enums\LetterAuditEvent;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\User\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\Enums\ExportAuditEvent;
use Tests\Fixtures\Enums\RenamingAuditEvent;
use Tests\Fixtures\Models\Badge;
use Tests\Fixtures\Models\Charge;
use Tests\Fixtures\Models\Dossier;
use Tests\Fixtures\Models\Ticket;

beforeEach(function (): void {
    Schema::create('fixture_charges', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->nullableMorphs('billable');
        $table->timestampsTz();
        $table->softDeletesTz();
    });

    Schema::create('fixture_dossiers', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->timestampsTz();
        $table->softDeletesTz();
    });

    Relation::morphMap(['charge' => Charge::class, 'dossier' => Dossier::class, 'ticket' => Ticket::class]);
});

/**
 * @param  array<string, mixed>  $old
 * @param  array<string, mixed>  $new
 */
function labelledChangeEntry(string $type, array $old, array $new): Activity
{
    return new Activity([
        'subject_type' => $type,
        'subject_id' => 1,
        'event' => 'updated',
        'attribute_changes' => ['attributes' => $new, 'old' => $old],
    ]);
}

/**
 * @param  array<string, mixed>  $new
 */
function labelledNewValue(string $type, array $new): string
{
    return AuditLog::changes(labelledChangeEntry($type, [], $new))->sole()['new'];
}

function billableChangeEntry(int $billableId): Activity
{
    return new Activity([
        'subject_type' => 'charge',
        'attribute_changes' => [
            'attributes' => ['billable_type' => 'user', 'billable_id' => $billableId],
            'old' => ['billable_type' => null, 'billable_id' => null],
        ],
    ]);
}

test('the record lookup finds records of a type by name, deleted ones too', function (): void {
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $adam = User::factory()->create(['name' => 'Adam Smith']);
    User::factory()->create(['name' => 'Grace Hopper']);
    $adam->delete();

    $records = AuditLog::records('user', 'ada');

    expect($records)->toBe([$ada->id => 'Ada Lovelace', $adam->id => 'Adam Smith']);
});

test('the record lookup names the picked records, deleted ones too', function (): void {
    $organization = Organization::factory()->create(['name' => 'Acme Holdings']);
    $closed = Organization::factory()->create(['name' => 'Closed Ltd']);
    $closed->delete();

    $names = AuditLog::recordNames('organization', [(string) $organization->id, (string) $closed->id]);

    expect($names)->toBe([$organization->id => 'Acme Holdings', $closed->id => 'Closed Ltd']);
});

test('the record lookup names only the well formed picked ids, and runs no query when none is', function (): void {
    $organization = Organization::factory()->create(['name' => 'Acme Holdings']);
    $queries = collect();
    DB::listen(fn (QueryExecuted $query) => $queries->push($query->sql));

    $none = AuditLog::recordNames('organization', ['abc', '99999999999999999999', [1]]);

    expect($none)->toBeEmpty()
        ->and($queries)->toBeEmpty()
        ->and(AuditLog::recordNames('organization', ['abc', (string) $organization->id]))->toBe([$organization->id => 'Acme Holdings']);
});

test('a Y-m-d date is read as the start of that day in the given time zone', function (): void {
    $date = AuditLog::date('2026-02-01', 'Asia/Kuala_Lumpur');

    expect($date?->toIso8601String())->toBe('2026-02-01T00:00:00+08:00');
});

test('any value that is not a real Y-m-d date is no date', function (mixed $value): void {
    expect(AuditLog::date($value))->toBeNull();
})->with([
    'a word that Carbon reads' => ['tomorrow'],
    'letters' => ['abc'],
    'a five digit year' => ['99999-01-01'],
    'a day that the month does not have' => ['2026-02-31'],
    'no leading zeros' => ['2026-2-1'],
    'the year zero' => ['0000-01-01'],
    'a time after the date' => ['2026-02-01 10:00'],
    'a line break after the date' => ["2026-02-01\n"],
    'an array' => [['2026-02-01']],
    'an empty string' => [''],
]);

test('records that a name does not pick out cannot be looked up', function (string $type): void {
    expect(AuditLog::nameColumn($type))->toBeNull()
        ->and(AuditLog::records($type, ''))->toBeEmpty();
})->with(['profile', 'action', 'an unknown type' => 'unknown']);

test('the causer types are the types that made changes, and none', function (): void {
    $this->actingAs(User::factory()->create());
    Organization::factory()->create();

    expect(AuditLog::causerTypes())->toBe(['user' => 'User', AuditLog::NO_CAUSER => 'None']);
});

test('a record is named by its first label, name, title, or email by default', function (): void {
    $organization = Organization::factory()->create(['name' => 'Acme Holdings']);
    $entry = Activity::query()->whereMorphedTo('subject', $organization)->firstOrFail();

    expect(AuditLog::subjectLabel($entry))->toBe('Organization Acme Holdings');
});

test('a record that defines its own audit label is named by it', function (): void {
    $badge = new Badge()->forceFill(['id' => 7, 'code' => 'ACME-01', 'name' => 'Acme Holdings']);

    $entry = new Activity(['subject_type' => 'badge', 'subject_id' => 7]);
    $entry->setRelation('subject', $badge);

    expect(AuditLog::subjectLabel($entry))->toBe('Badge ACME-01');
});

test('a search finds the changes that an API client made by its name', function (): void {
    activity()->causedBy(ApiClient::factory()->create(['name' => 'Billing']))->log('Synced');
    $query = Activity::query();

    AuditLog::search($query, 'billing');

    expect($query->pluck('description'))->toContain('Synced');
});

test('an API client that made a change is named as its causer', function (): void {
    activity()->causedBy(ApiClient::factory()->create(['name' => 'Billing']))->log('Synced');

    expect(AuditLog::causerName(Activity::query()->where('description', 'Synced')->sole()))->toBe('Billing');
});

test('a morph relation shows its type alias and its id after #', function (): void {
    $charge = Charge::query()->create(['name' => 'Wrong Charge']);

    $changes = AuditLog::changes(billableChangeEntry($charge->id));

    expect($changes->all())->toBe([
        ['field' => 'Billable Type', 'old' => '', 'new' => 'user'],
        ['field' => 'Billable', 'old' => '', 'new' => '#'.$charge->id],
    ]);
});

test('a morph relation shows without a query for a name', function (): void {
    $entry = billableChangeEntry(7);
    DB::enableQueryLog();

    AuditLog::changes($entry);

    expect(DB::getQueryLog())->toBeEmpty();
});

test('a changed list of rows shows one line per row with its values', function (): void {
    $apiClient = ApiClient::factory()->create(['allowed_ip_addresses' => [['address' => '203.0.113.10', 'description' => 'HQ firewall']]]);
    $apiClient->update(['allowed_ip_addresses' => [
        ['address' => '203.0.113.10', 'description' => 'HQ firewall'],
        ['address' => '198.51.100.0/24', 'description' => null],
    ]]);

    $change = AuditLog::changes(Activity::query()->whereMorphedTo('subject', $apiClient)->where('event', 'updated')->sole())->sole();

    expect($change['old'])->toBe('203.0.113.10 (HQ firewall)')
        ->and($change['new'])->toBe("203.0.113.10 (HQ firewall)\n198.51.100.0/24");
});

/**
 * @param  array<array-key, mixed>  $rows
 */
function auditedNewAllowedIpAddresses(array $rows): string
{
    $apiClient = ApiClient::factory()->create(['allowed_ip_addresses' => []]);
    $apiClient->update(['allowed_ip_addresses' => $rows]);

    return AuditLog::changes(Activity::query()->whereMorphedTo('subject', $apiClient)->where('event', 'updated')->sole())->sole()['new'];
}

test('a yes or no value in a changed row shows as Yes or No', function (): void {
    expect(auditedNewAllowedIpAddresses([['name' => 'x', 'active' => false], ['name' => 'y', 'active' => true]]))->toBe("x (No)\ny (Yes)");
});

test('a changed list of rows that are empty, plain lists, or start with no value shows as JSON', function (array $rows, string $json): void {
    expect(auditedNewAllowedIpAddresses($rows))->toBe($json);
})->with([
    'an empty row' => [[[]], '[[]]'],
    'two empty rows' => [[[], []], '[[],[]]'],
    'plain lists' => [[[1, 2], [3, 4]], '[[1,2],[3,4]]'],
    'a row that starts with no value' => [[['address' => null, 'description' => 'HQ']], '[{"address":null,"description":"HQ"}]'],
]);

test('an event is named by its model first, then by a registered event, then by the audit log, then by its description', function (string $type, ?string $event, string $label): void {
    config()->set('system.audit.events', [ExportAuditEvent::class, RenamingAuditEvent::class]);
    $entry = new Activity(['subject_type' => $type, 'event' => $event, 'description' => 'Did something']);

    expect(AuditLog::eventLabel($entry))->toBe($label);
})->with([
    'an event that the model names over a registered one' => ['dossier', 'created', 'Opened'],
    'an event that only the model names' => ['dossier', 'sealed', 'Sealed'],
    'a registered event over a generic one' => ['charge', 'created', 'Added'],
    'an event that only a registered enum names' => ['charge', 'exported', 'Exported records'],
    'a generic event' => ['dossier', 'updated', 'Updated'],
    'an event that nobody names' => ['dossier', 'stamped', 'Did something'],
    'no event' => ['dossier', null, 'Did something'],
]);

test('a registered event on a record keeps its name, and the name of the model wins for the same event', function (): void {
    config()->set('system.audit.events', [ExportAuditEvent::class, RenamingAuditEvent::class]);
    $charge = Charge::query()->create(['name' => 'Fee']);
    $dossier = Dossier::query()->create(['name' => 'Case file']);
    activity()->performedOn($charge)->event('exported')->log('exported');

    $exported = Activity::query()->where('event', 'exported')->sole();
    $created = Activity::query()->whereMorphedTo('subject', $dossier)->where('event', 'created')->sole();

    expect(AuditLog::eventLabel($exported))->toBe('Exported records')
        ->and(AuditLog::eventLabel($created))->toBe('Opened');
});

test('a registered event with the value of a generic event renames that event', function (): void {
    config()->set('system.audit.events', [RenamingAuditEvent::class]);
    $entry = new Activity(['subject_type' => 'charge', 'event' => 'created', 'description' => 'created']);

    expect(AuditLog::eventLabel($entry))->toBe('Added')
        ->and(AuditLog::registeredEvents())->toBe(['created' => 'Added']);
});

test('a registered event on a type that the app removed keeps its registered name', function (): void {
    config()->set('system.audit.events', [ExportAuditEvent::class]);
    $entry = new Activity(['subject_type' => 'gone_model', 'subject_id' => 5, 'event' => 'exported', 'description' => 'exported']);

    expect(AuditLog::eventLabel($entry))->toBe('Exported records')
        ->and($entry->relationLoaded('subject'))->toBeFalse();
});

test('the name of the printed manual letter event follows the current language', function (): void {
    config()->set('system.audit.events', [LetterAuditEvent::class]);
    $entry = new Activity(['event' => LetterAuditEvent::PrintedManualLetter->value, 'description' => 'printed-manual-letter']);

    $english = AuditLog::eventLabel($entry);
    app()->setLocale('ms');

    expect($english)->toBe('Printed manual letter')
        ->and(AuditLog::eventLabel($entry))->toBe('Surat manual dicetak');
});

test('a search by the name of a registered event finds its entries and passes the events as bindings', function (): void {
    config()->set('system.audit.events', [ExportAuditEvent::class]);
    $exported = Activity::query()->create(['event' => 'exported', 'description' => 'exported']);
    Activity::query()->create(['event' => 'imported', 'description' => 'imported']);
    $queries = collect();
    DB::listen(fn (QueryExecuted $query) => $queries->push($query));
    $query = Activity::query();

    AuditLog::search($query, 'Exported rec');
    $ids = $query->pluck('id')->all();

    $search = $queries->sole();

    expect($ids)->toBe([$exported->id])
        ->and($search->sql)->not->toContain('exported')
        ->and($search->bindings)->toContain('exported');
});

test('the generic events take the names of registered events with their values, but no registered event with a new value', function (): void {
    config()->set('system.audit.events', [ExportAuditEvent::class, RenamingAuditEvent::class]);

    expect(AuditLog::events())->toBe(['created' => 'Added', 'updated' => 'Updated', 'deleted' => 'Deleted', 'restored' => 'Restored'])
        ->and(AuditLog::events('dossier'))->toBe([
            'created' => 'Opened',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            'restored' => 'Restored',
            'sealed' => 'Sealed',
        ]);
});

test('registered events that share a value throw', function (): void {
    config()->set('system.audit.events', [ExportAuditEvent::class, ExportAuditEvent::class]);

    expect(fn (): array => AuditLog::registeredEvents())->toThrow(LogicException::class);
});

test('the config of the app registers the printed manual letter event without a clash', function (): void {
    expect(AuditLog::registeredEvents())->toMatchArray(['printed-manual-letter' => 'Printed manual letter']);
});

test('the events of a type are the generic events with the events of its model over them', function (): void {
    config()->set('system.audit.events', []);

    expect(AuditLog::events('dossier'))->toBe([
        'created' => 'Opened',
        'updated' => 'Updated',
        'deleted' => 'Deleted',
        'restored' => 'Restored',
        'sealed' => 'Sealed',
    ])
        ->and(AuditLog::events())->toBe(['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted', 'restored' => 'Restored']);
});

test('an event that the model names keeps its name after the record is gone', function (): void {
    $dossier = Dossier::query()->create(['name' => 'Case file']);
    activity()->performedOn($dossier)->event('sealed')->log('sealed');
    $dossier->forceDelete();

    $entry = Activity::query()->where('event', 'sealed')->sole();

    expect(AuditLog::eventLabel($entry))->toBe('Sealed');
});

test('an entry of a type that is not in the morph map gets the default labels', function (): void {
    config()->set('system.audit.events', []);
    $entry = new Activity([
        'subject_type' => 'removed_type',
        'subject_id' => 1,
        'event' => 'created',
        'attribute_changes' => ['attributes' => ['code' => 'A-1', 'serial_no' => 'X'], 'old' => []],
    ]);

    expect(AuditLog::eventLabel($entry))->toBe('Created')
        ->and(AuditLog::fieldLabels($entry)->all())->toBe(['Code', 'Serial No'])
        ->and(AuditLog::changes($entry)->all())->toBe([
            ['field' => 'Code', 'old' => '', 'new' => 'A-1'],
            ['field' => 'Serial No', 'old' => '', 'new' => 'X'],
        ])
        ->and($entry->relationLoaded('subject'))->toBeFalse();
});

test('a field is named by its model as given first, then by the language files, then by its column', function (): void {
    expect(AuditLog::fieldLabel('code', new Dossier))->toBe('reference')
        ->and(AuditLog::fieldLabel('name', new Dossier))->toBe('Name')
        ->and(AuditLog::fieldLabel('serial_no', new Dossier))->toBe('Serial No')
        ->and(AuditLog::fieldLabel('code'))->toBe('Code');
});

test('the changed fields of an entry are named by its model', function (): void {
    $entry = labelledChangeEntry('dossier', ['code' => 'B-2'], ['code' => 'A-1']);

    expect(AuditLog::fieldLabels($entry)->all())->toBe(['reference'])
        ->and(AuditLog::changes($entry)->sole()['field'])->toBe('reference');
});

test('a value is named by its model first, then by its enum, then shows as stored', function (): void {
    $changes = AuditLog::changes(labelledChangeEntry('dossier', ['code' => null, 'status' => 'published'], ['code' => 'A-1', 'status' => 'draft']));

    expect($changes->all())->toBe([
        ['field' => 'reference', 'old' => '', 'new' => 'Alpha one'],
        ['field' => 'Status', 'old' => 'Published', 'new' => 'Not yet sent'],
    ])
        ->and(labelledNewValue('dossier', ['code' => 'B-2']))->toBe('B-2');
});

test('a field cast to an enum shows the label of its case', function (string $field, int|string $value, string $label): void {
    expect(labelledNewValue('dossier', [$field => $value]))->toBe($label);
})->with([
    'a string case' => ['status', 'in_review', 'In Review'],
    'an int case' => ['urgency', 2, 'Urgent'],
    'an int case stored as a string' => ['urgency', '2', 'Urgent'],
    'an HTML label' => ['plan', 'team', 'Team plan'],
    'an HTML label with an entity' => ['result', 'refused', 'Refused & logged'],
    'a value that no case has' => ['status', 'archived', 'archived'],
    'an enum without labels' => ['folder', 'photos', 'photos'],
]);

test('a field cast to a state shows the label of the stored state', function (string $value, string $label): void {
    expect(labelledNewValue('ticket', ['state' => $value]))->toBe($label);
})->with([
    'a state with the default label' => ['in_review', 'In Review'],
    'a state with its own label' => ['rejected', 'Turned Down'],
    'a name that no state has' => ['lost', 'lost'],
]);

test('a search finds the entries of a model by the name that the model gives an event', function (): void {
    $sealed = Activity::query()->create(['subject_type' => 'dossier', 'subject_id' => 1, 'event' => 'sealed', 'description' => 'dossier sealed']);
    $opened = Activity::query()->create(['subject_type' => 'dossier', 'subject_id' => 1, 'event' => 'created', 'description' => 'dossier created']);
    Activity::query()->create(['subject_type' => 'charge', 'subject_id' => 1, 'event' => 'sealed', 'description' => 'charge sealed']);
    Activity::query()->create(['subject_type' => 'charge', 'subject_id' => 1, 'event' => 'created', 'description' => 'charge created']);

    $sealedQuery = Activity::query();
    AuditLog::search($sealedQuery, 'Seal');
    $openedQuery = Activity::query();
    AuditLog::search($openedQuery, 'opened');

    expect($sealedQuery->pluck('id')->all())->toBe([$sealed->id])
        ->and($openedQuery->pluck('id')->all())->toBe([$opened->id]);
});

test('a search by the event name of a model passes the term, the type and the events as bindings', function (): void {
    $queries = collect();
    DB::listen(fn (QueryExecuted $query) => $queries->push($query));
    $query = Activity::query();

    AuditLog::search($query, 'seal');
    $query->get();

    $search = $queries->sole();

    expect($search->sql)->not->toContain('seal')
        ->and($search->sql)->not->toContain('dossier')
        ->and($search->bindings)->toContain('%seal%', 'dossier', 'sealed');
});
