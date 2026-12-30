<?php

declare(strict_types=1);

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Common\Models\AuditEntry;
use App\Domain\Shared\Letter\Actions\Letter\PrintManualLetter;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Media\Enums\MediaCollection;
use App\Domain\Shared\Organization\Models\Department;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Organization\Models\Position;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Livewire\Components\FileUpload;
use App\Livewire\Pages\System\Letters\Compose;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\LaravelPdf\Facades\Pdf;
use Tests\Fixtures\Models\Parcel;
use Tests\Fixtures\Models\Permit;
use Tests\Fixtures\Policies\PermitPolicy;
use Tests\Fixtures\Support\ParcelLetter;
use Tests\Fixtures\Support\PermitHolderLetter;
use Tests\Fixtures\Support\PermitLabelledLetter;
use Tests\Fixtures\Support\PermitLetter;
use Tests\Fixtures\Support\PermitManualLetter;
use Tests\Fixtures\Support\PermitManualSignedLetter;
use Tests\Fixtures\Support\PermitNoCopiesLetter;
use Tests\Fixtures\Support\PermitSignedLetter;
use Tests\Fixtures\Support\PermitTableManualLetter;

beforeEach(function (): void {
    config(['system.locale' => 'en-MY']);
    Storage::fake('media');
    Pdf::fake();
    $this->seed(PermissionSeeder::class);
    Schema::create('fixture_permits', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->boolean('hidden')->default(false);
        $table->boolean('locked')->default(false);
        $table->timestampsTz();
        $table->softDeletesTz();
    });
    Schema::create('fixture_parcels', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('label');
        $table->timestamps();
    });
    Relation::morphMap(['permit' => Permit::class, 'parcel' => Parcel::class]);
    Gate::policy(Permit::class, PermitPolicy::class);
    config(['system.letters.types' => ['manual' => PermitManualLetter::class, 'plain' => PermitLetter::class, 'nocopies' => PermitNoCopiesLetter::class, 'signed' => PermitSignedLetter::class, 'manual_signed' => PermitManualSignedLetter::class]]);

    $this->organization = Organization::factory()->create();
    $this->actor = User::factory()->create();
    Profile::factory()->for($this->organization)->for($this->actor)->create();
    grantPermissions($this->actor, 'system.access', 'system.letters.compose');
    $this->actingAs($this->actor);
    $this->permit = Permit::query()->create(['name' => 'Open']);
});

function compose(string $type = 'manual'): Testable
{
    return Livewire::test(Compose::class)->set('form.type', $type);
}

function manualEntry(): AuditEntry
{
    return AuditEntry::query()->where('event', 'printed-manual-letter')->sole();
}

test('users without system.letters.compose cannot open the page', function (): void {
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');

    $this->actingAs($user)->get(route('system.letters.compose'))->assertForbidden();
});

test('users with system.letters.compose can open the page', function (): void {
    $this->get(route('system.letters.compose'))->assertOk()->assertSeeLivewire(Compose::class);
});

test('a user without the permission cannot run an action', function (): void {
    $component = compose();
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');

    $this->actingAs($user);

    $component->call('print')->assertForbidden();
});

test('the type list shows the label of each letter type', function (): void {
    config(['system.letters.types' => ['plain' => PermitLetter::class, 'labelled' => PermitLabelledLetter::class]]);

    expect(Livewire::test(Compose::class)->instance()->types())->toBe(['plain' => 'Plain', 'labelled' => 'Permit Approval']);
});

test('a blank start gives empty fields', function (): void {
    compose()->assertSet('start', 'blank')
        ->assertSet('form.data.title', null)
        ->assertSet('form.extra.remark', null)
        ->assertSet('form.reference_number', '');
});

test('a source start fills the mapping', function (): void {
    compose()->set('start', 'source')->set('sourceId', (string) $this->permit->id)
        ->assertSet('form.data.title', 'Open');
});

test('a source start without the view ability of the source is refused', function (): void {
    $hidden = Permit::query()->create(['name' => 'Secret', 'hidden' => true]);

    compose()->set('start', 'source')->set('sourceId', (string) $hidden->id)->assertForbidden();
});

test('the source picker lists only sources the system administrator can view, found by id or name', function (): void {
    Permit::query()->create(['name' => 'Secret', 'hidden' => true]);
    $other = Permit::query()->create(['name' => 'Harbour']);

    $component = compose()->set('start', 'source');

    expect(array_values($component->instance()->sources()))->toBe(["Open (#{$this->permit->id})", "Harbour (#{$other->id})"]);

    expect(array_values($component->set('sourceSearch', 'harb')->instance()->sources()))->toBe(["Harbour (#{$other->id})"])
        ->and(array_keys($component->set('sourceSearch', (string) $this->permit->id)->instance()->sources()))->toBe([$this->permit->id]);
});

test('a source id or a search that does not fit the key type is not sent as a key', function (): void {
    $component = compose()->set('start', 'source');
    $queries = collect();
    DB::listen(fn (QueryExecuted $query) => $queries->push($query->toRawSql()));

    $component->set('sourceSearch', '99999999999999999999')->instance()->sources();
    $component->set('sourceId', 'abc')->assertNotFound();

    expect($queries->join("\n"))->not->toContain((string) PHP_INT_MAX)
        ->not->toContain("'abc'");
});

test('a search that is a valid uuid is not sent as a key, because a letter source has an integer key', function (): void {
    Gate::before(fn (): bool => true);
    config(['system.letters.types' => ['parcel' => ParcelLetter::class]]);
    $uuid = '0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';
    $component = compose('parcel')->set('start', 'source');
    $queries = collect();
    DB::listen(fn (QueryExecuted $query) => $queries->push($query->toRawSql()));

    $component->set('sourceSearch', $uuid)->instance()->sources();

    $sql = $queries->join("\n");

    expect($sql)->toContain('"fixture_parcels"')
        ->and($sql)->not->toContain($uuid);
});

test('a letter start fills the print details and the extra values of the letter', function (): void {
    $signer = User::factory()->create(['name' => 'Siti']);
    Profile::factory()->for($this->organization)->for($signer)->for(Position::factory()->for($this->organization)->create())->create();
    $letter = $this->permit->letters()->create(['type' => 'manual', 'date' => '2026-03-04', 'reference_number' => 'REF-1', 'extra' => ['remark' => 'Reminder']]);

    compose()->set('start', 'letter')->set('sourceId', (string) $this->permit->id)->set('letterId', (string) $letter->id)
        ->assertSet('form.reference_number', 'REF-1')
        ->assertSet('form.date', CarbonImmutable::parse('2026-03-04'))
        ->assertSet('form.extra.remark', 'Reminder')
        ->assertSet('form.data.title', 'Open');
});

test('a letter start keeps the group columns of a table, from the source data and from the letter', function (): void {
    config(['system.letters.types' => ['table_manual' => PermitTableManualLetter::class]]);
    $lines = [['item' => 'Pen', 'detail' => ['note' => 'Blue']], ['item' => 'Ink', 'detail' => null]];
    $letter = $this->permit->letters()->create([
        'type' => 'table_manual',
        'date' => '2026-03-04',
        'reference_number' => 'REF-1',
        'extra' => ['remark' => 'Reminder', 'guarantor' => null, 'stamp' => null, 'lines' => $lines],
    ]);

    compose('table_manual')->set('start', 'letter')->set('sourceId', (string) $this->permit->id)->set('letterId', (string) $letter->id)
        ->assertSet('form.data.rows.0._groups.detail', true)
        ->assertSet('form.data.rows.1._groups.detail', false)
        ->assertSet('form.extra.lines.0._groups.detail', true)
        ->assertSet('form.extra.lines.1._groups.detail', false)
        ->call('print')
        ->assertHasNoErrors();

    expect(data_get(manualEntry()->properties, 'data.rows'))->toBe([['item' => 'Pen', 'detail' => ['note' => 'Open']], ['item' => 'Ink', 'detail' => null]])
        ->and(data_get(manualEntry()->properties, 'extra.lines'))->toBe($lines);
});

test('a print downloads the letter and writes one audit entry, no letter row, no mark', function (): void {
    compose()->set('form.reference_number', 'REF-9')
        ->set('form.data.title', 'Permit title')
        ->set('form.extra.remark', 'Reminder')
        ->call('print')
        ->assertHasNoErrors()
        ->assertFileDownloaded('ref-9.pdf');

    expect(data_get(manualEntry()->properties, 'data.title'))->toBe('Permit title')
        ->and(data_get(manualEntry()->properties, 'extra.remark'))->toBe('Reminder')
        ->and(Letter::query()->withTrashed()->count())->toBe(0);
    Pdf::assertDontSee('Draft');
});

test('an unreadable letter is an error on the type', function (): void {
    $this->mock(PrintManualLetter::class)->expects('execute')->andThrow(ValidationException::withMessages(['letter' => 'The letter cannot be read.']));

    compose()->set('form.data.title', 'Permit title')
        ->set('form.extra.remark', 'Reminder')
        ->call('print')
        ->assertHasErrors(['form.type' => 'The letter cannot be read.']);
});

test('a preview downloads a draft and writes no audit entry', function (): void {
    compose()->set('form.data.title', 'Permit title')->set('form.extra.remark', 'Reminder')->call('preview')->assertHasNoErrors();

    expect(AuditEntry::query()->where('event', 'printed-manual-letter')->count())->toBe(0);
    Pdf::assertSee('Draft');
});

test('a ticked group prints its section and an unticked one does not', function (): void {
    compose()->set('form.data.title', 'T')->set('form.extra.remark', 'R')
        ->set('form.extra._groups.guarantor', true)
        ->set('form.extra.guarantor.name', 'Ali')
        ->set('form.extra.guarantor.phone', '012')
        ->call('print')->assertHasNoErrors();
    Pdf::assertSee('Ali');

    compose()->set('form.data.title', 'T')->set('form.extra.remark', 'R')
        ->set('form.extra.guarantor.name', 'Budi')
        ->call('print')->assertHasNoErrors();
    Pdf::assertDontSee('Budi');
});

test('a group that is on with no filled child is refused', function (): void {
    compose()->set('form.data.title', 'T')->set('form.extra.remark', 'R')
        ->set('form.extra._groups.guarantor', true)
        ->call('print')
        ->assertHasErrors(['form.extra.guarantor']);

    expect(AuditEntry::query()->where('event', 'printed-manual-letter')->count())->toBe(0);
});

test('a missing required value shows an error on its field', function (): void {
    compose()->set('form.extra.remark', 'R')->call('print')->assertHasErrors(['form.data.title']);
});

test('an upload ends on the audit entry', function (): void {
    $item = Livewire::test(FileUpload::class, ['fileRules' => ['image']])->set('uploads', UploadedFile::fake()->image('stamp.png', 40, 40))->get('items')[0];

    compose()->set('form.data.title', 'T')->set('form.extra.remark', 'R')->set('form.extra.stamp', [$item])->call('print')->assertHasNoErrors();

    $entry = manualEntry();
    expect($entry->getMedia(MediaCollection::LetterImages)->sole()->uuid)->toBe(data_get($entry->properties, 'extra.stamp'));
});

test('the same upload prints again after a fix', function (): void {
    $item = Livewire::test(FileUpload::class, ['fileRules' => ['image']])->set('uploads', UploadedFile::fake()->image('stamp.png', 40, 40))->get('items')[0];

    compose()->set('form.data.title', 'Typo')->set('form.extra.remark', 'R')->set('form.extra.stamp', [$item])
        ->call('print')->assertHasNoErrors()
        ->set('form.data.title', 'Fixed')
        ->call('print')->assertHasNoErrors();

    $entries = AuditEntry::query()->where('event', 'printed-manual-letter')->get();

    expect($entries)->toHaveCount(2)
        ->and($entries->map(fn (AuditEntry $entry): int => (int) $entry->getMedia(MediaCollection::LetterImages)->sole()->size)->min())->toBeGreaterThan(0);
});

test('a signer must have a position and be in the list', function (): void {
    $withPosition = User::factory()->create(['name' => 'Siti']);
    Profile::factory()->for($this->organization)->for($withPosition)->for(Position::factory()->for($this->organization)->create())->create();
    $without = User::factory()->create();
    Profile::factory()->for($this->organization)->for($without)->create(['position_id' => null]);

    $component = compose('plain');

    expect(array_keys($component->instance()->signers()))->toBe([$withPosition->id]);
    $component->set('form.signer_id', $without->id)->call('print')->assertHasErrors(['form.signer_id']);
});

function composeSigner(string $name): User
{
    $user = User::factory()->create(['name' => $name]);
    Profile::factory()->for(test()->organization)->for($user)->for(Position::factory()->for(test()->organization)->create())->create();

    return $user;
}

test('a blank start lists the signer that the source leaves out, and a source or a letter start does not', function (): void {
    config(['system.letters.types' => ['holder' => PermitHolderLetter::class]]);
    composeSigner('Open Holder');
    composeSigner('Kept');
    $letter = $this->permit->letters()->create(['type' => 'holder']);

    compose('holder')->assertSee('Open Holder');
    compose('holder')->set('start', 'source')->set('sourceId', (string) $this->permit->id)
        ->assertDontSee('Open Holder')
        ->assertSee('Kept');
    compose('holder')->set('start', 'letter')->set('sourceId', (string) $this->permit->id)->set('letterId', (string) $letter->id)
        ->assertDontSee('Open Holder')
        ->assertSee('Kept');
});

test('a change of the source builds the signer list again and refuses a signer that it leaves out', function (): void {
    config(['system.letters.types' => ['holder' => PermitHolderLetter::class]]);
    $holder = composeSigner('Open Holder');
    composeSigner('Harbour Holder');
    $harbour = Permit::query()->create(['name' => 'Harbour']);

    $component = compose('holder')->set('start', 'source')->set('sourceId', (string) $harbour->id)
        ->assertSee('Open Holder')
        ->assertDontSee('Harbour Holder')
        ->set('sourceId', (string) $this->permit->id)
        ->assertSee('Harbour Holder')
        ->assertDontSee('Open Holder');

    $component->set('form.extra.remark', 'R')->set('form.signer_id', $holder->id)->call('preview')->assertHasErrors(['form.signer_id']);
    $component->call('print')->assertHasErrors(['form.signer_id']);
});

test('a required signer is checked', function (): void {
    compose('signed')->call('print')->assertHasErrors(['form.signer_id']);
});

function otherOrganizationStaff(string $name = 'Outsider'): User
{
    $organization = Organization::factory()->create();
    $user = User::factory()->create(['name' => $name]);
    Profile::factory()->for($organization)->for($user)->for(Position::factory()->for($organization)->create())->create();

    return $user;
}

test('a system administrator without an organization can pick a signer and print a type that needs one', function (): void {
    $actor = User::factory()->create();
    Profile::factory()->for($actor)->create(['organization_id' => null]);
    grantPermissions($actor, 'system.access', 'system.letters.compose');
    $signer = otherOrganizationStaff();
    $this->actingAs($actor);

    compose('manual_signed')->set('form.data.title', 'T')->set('form.extra.remark', 'R')->set('form.signer_id', $signer->id)->call('print')->assertHasNoErrors()->assertFileDownloaded();
});

test('a system administrator can pick staff and departments of another organization', function (): void {
    $signer = otherOrganizationStaff('Outsider');
    $department = Department::factory()->for(Organization::factory()->create(['name' => 'Beta']))->create(['name' => 'Ops']);

    $component = compose('manual')->set('form.data.title', 'T')->set('form.extra.remark', 'R');

    expect($component->instance()->signers())->toHaveKey($signer->id)
        ->and($component->instance()->departments())->toHaveKey($department->id)
        ->and($component->instance()->departments()[$department->id])->toBe('Beta: Ops');
    $component->set('form.signer_id', $signer->id)
        ->set('form.carbon_copies', [['kind' => 'department', 'target' => $department->id, 'text' => '']])
        ->call('print')->assertHasNoErrors();
});

test('a type that offers no carbon copies hides the fields and prints none', function (): void {
    compose('manual')->assertSee(__('letters/letters.copies'));

    compose('nocopies')
        ->assertDontSee(__('letters/letters.copies'))
        ->set('form.data.title', 'T')
        ->set('form.extra.remark', 'R')
        ->set('form.carbon_copies', [['kind' => 'text', 'target' => null, 'text' => 'The Registrar']])
        ->call('print')
        ->assertHasNoErrors()
        ->assertFileDownloaded();

    expect(data_get(manualEntry()->properties, 'details.carbonCopies'))->toBe([]);
});

test('a letter start keeps a saved signer from another organization', function (): void {
    $signer = otherOrganizationStaff();
    $letter = $this->permit->letters()->create(['type' => 'manual', 'extra' => ['remark' => 'R']]);
    $letter->act(Act::Sign, $signer);

    compose()->set('start', 'letter')->set('sourceId', (string) $this->permit->id)->set('letterId', (string) $letter->id)
        ->assertSet('form.signer_id', $signer->id);
});

test('a source that stops being viewable after the start cannot be printed', function (): void {
    $component = compose()->set('start', 'source')->set('sourceId', (string) $this->permit->id)
        ->set('form.extra.remark', 'R');
    $this->permit->update(['hidden' => true]);

    $component->call('print')->assertForbidden();
});

test('a letter id of another source is not found', function (): void {
    $other = Permit::query()->create(['name' => 'Other']);
    $foreign = $other->letters()->create(['type' => 'manual']);

    compose()->set('start', 'letter')->set('sourceId', (string) $this->permit->id)->set('letterId', (string) $foreign->id)->assertNotFound();
});

test('an empty letter id is ignored', function (): void {
    compose()->set('start', 'letter')->set('sourceId', (string) $this->permit->id)->set('letterId', '')->assertOk();
});

test('the source cannot be set from the browser', function (): void {
    expect(fn () => compose()->set('form.source', $this->permit))->toThrow(CannotUpdateLockedPropertyException::class);
});

test('the source picker skips sources that cannot be viewed until it finds enough', function (): void {
    Permit::query()->whereKey($this->permit->id)->update(['hidden' => true]);
    foreach (range(1, 25) as $number) {
        Permit::query()->create(['name' => "Hidden $number", 'hidden' => true]);
    }

    $visible = Permit::query()->create(['name' => 'Visible']);

    expect(array_keys(compose()->set('start', 'source')->instance()->sources()))->toBe([$visible->id]);
});

test('the browser does not block a submit that the server rules decide', function (): void {
    compose()->assertSeeHtml('novalidate');
});
