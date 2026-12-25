<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Models\AuditEntry;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use Illuminate\Database\ClassMorphViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Storage::fake('media');
    $this->seed(PermissionSeeder::class);
});

test('activity()->log() makes an audit entry', function (): void {
    $entry = activity()->event('printed-manual-letter')->log('printed');

    expect($entry)->toBeInstanceOf(AuditEntry::class)
        ->and($entry->getMorphClass())->toBe('audit_entry');
});

test('an audit entry stores media', function (): void {
    $entry = activity()->event('printed-manual-letter')->log('printed');

    $media = $entry->addMedia(UploadedFile::fake()->createWithContent('logo.txt', 'logo'))->toMediaCollection();

    expect($entry->fresh()->getMedia())->toHaveCount(1)
        ->and($media->model_type)->toBe('audit_entry');
});

test('media of an audit entry needs system.logs.audits.view', function (bool $allowed, int $status): void {
    $entry = activity()->event('printed-manual-letter')->log('printed');
    $media = $entry->addMedia(UploadedFile::fake()->createWithContent('logo.txt', 'logo'))->toMediaCollection();
    $user = User::factory()->create();

    if ($allowed) {
        grantPermissions($user, 'system.logs.audits.view');
    }

    $this->actingAs($user)->get(route('media.show', $media))->assertStatus($status);
})->with([
    'a user with the permission' => [true, 200],
    'a user without the permission' => [false, 403],
]);

function goneEntry(): AuditEntry
{
    return AuditEntry::query()->create([
        'log_name' => 'default',
        'description' => 'updated',
        'event' => 'updated',
        'subject_type' => 'gone_model',
        'subject_id' => 5,
        'causer_type' => 'gone_causer',
        'causer_id' => 7,
    ]);
}

test('an audit entry of a type outside the morph map has no subject and no causer', function (): void {
    $id = goneEntry()->id;
    $entry = AuditEntry::query()->findOrFail($id);

    expect($entry->subject)->toBeNull()
        ->and($entry->causer)->toBeNull()
        ->and($entry->subject()->get())->toBeEmpty()
        ->and($entry->causer()->get())->toBeEmpty();
});

test('a lazy load of a subject or causer of a type outside the morph map runs no query', function (): void {
    $entry = AuditEntry::query()->findOrFail(goneEntry()->id);

    DB::enableQueryLog();

    expect($entry->subject)->toBeNull()
        ->and($entry->causer)->toBeNull()
        ->and(DB::getQueryLog())->toBeEmpty();
});

test('the query of a subject or causer of a type outside the morph map names a real column', function (): void {
    $entry = goneEntry();

    expect($entry->subject()->toRawSql())->not->toContain('""')
        ->and($entry->causer()->toRawSql())->not->toContain('""');
});

test('an eager load gives no subject and no causer of a type outside the morph map, and loads the known types', function (): void {
    $user = User::factory()->create();
    $gone = goneEntry();
    $known = activity()->causedBy($user)->performedOn($user)->log('updated');

    $entries = AuditEntry::query()->with(['subject', 'causer'])->get()->keyBy('id');

    expect($entries[$gone->id]->subject)->toBeNull()
        ->and($entries[$gone->id]->causer)->toBeNull()
        ->and($entries[$known->id]->subject?->is($user))->toBeTrue()
        ->and($entries[$known->id]->causer?->is($user))->toBeTrue();
});

test('an eager load with a type outside the morph map runs one query per known type', function (): void {
    $user = User::factory()->create();
    goneEntry();
    activity()->causedBy($user)->performedOn($user)->log('updated');
    activity()->causedBy($user)->performedOn($user)->log('updated');

    DB::enableQueryLog();
    AuditEntry::query()->with(['subject', 'causer'])->get();

    expect(DB::getQueryLog())->toHaveCount(3);
});

test('the morph map stays enforced outside the audit entries', function (): void {
    $id = goneEntry()->id;

    expect(fn (): mixed => Activity::query()->findOrFail($id)->subject)->toThrow(ClassMorphViolationException::class);
});
