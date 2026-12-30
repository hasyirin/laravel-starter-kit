<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Models\AuditEntry;
use App\Domain\Shared\Common\Support\PdfFile;
use App\Domain\Shared\Letter\Actions\Letter\PrintManualLetter;
use App\Domain\Shared\Letter\Actions\Letter\SaveLetter;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Models\Letterhead;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\LetterTypes;
use App\Domain\Shared\Letter\Support\PrintDetails;
use App\Domain\Shared\Media\Enums\MediaCollection;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Organization\Models\Position;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Livewire\Components\FileUpload;
use Carbon\CarbonImmutable;
use Hasyirin\RunningNumber\Models\RunningNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Fixtures\Models\Crest;
use Tests\Fixtures\Support\CrestLetter;
use Tests\Fixtures\Support\LabelledFieldsNoticeLetter;
use Tests\Fixtures\Support\NoticeLetter;
use Tests\Fixtures\Support\NumberedPrintedLetter;
use Tests\Fixtures\Support\PrintedNoticeLetter;
use Tests\Fixtures\Support\SourceTemplateNoticeLetter;
use Tests\Fixtures\Support\TableNoticeLetter;
use Tests\Fixtures\Support\WordNoticeLetter;
use Tests\Fixtures\Word\FakeWordEngine;
use Tests\Fixtures\Word\ReservedPlacesTemplate;

beforeEach(function (): void {
    $this->directory = storage_path('framework/testing/'.str()->uuid7());
    config(['system.locale' => 'en-MY']);
    Schema::create('fixture_crests', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
        $table->softDeletes();
    });

    Relation::morphMap(['crest' => Crest::class]);
    Storage::fake('media');
    Pdf::fake();
    config(['system.letters.types' => [
        'notice' => NoticeLetter::class,
        'printed' => PrintedNoticeLetter::class,
        'numbered' => NumberedPrintedLetter::class,
        'crest' => CrestLetter::class,
        'labelled' => LabelledFieldsNoticeLetter::class,
        'word' => WordNoticeLetter::class,
        'table' => TableNoticeLetter::class,
    ]]);
    $this->organization = Organization::factory()->create(['name' => 'Acme Sdn Bhd']);
    $this->actor = User::factory()->create();
    Profile::factory()->for($this->organization)->for($this->actor)->create();
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

function manualDetails(?User $signer = null, array $copies = [], ?string $reference = 'REF-9'): PrintDetails
{
    return new PrintDetails($reference, null, CarbonImmutable::parse('2026-03-10'), $signer, $copies, false, false);
}

function noticeData(array $overrides = []): array
{
    return ['organizationName' => 'Acme', 'works' => null, 'issuedOn' => '2026-03-01', ...$overrides];
}

function printManual(string $type, array $data, array $extra = [], ?PrintDetails $details = null, bool $preview = false, ?Organization $source = null, ?Letter $letter = null): PdfFile
{
    return PrintManualLetter::make()->execute(
        type: LetterTypes::find($type),
        data: $data,
        extra: $extra,
        details: $details ?? manualDetails(),
        actor: test()->actor,
        source: $source,
        preview: $preview,
        letter: $letter,
    );
}

function manualEntries(): Builder
{
    return AuditEntry::query()->where('event', 'printed-manual-letter');
}

function stampUpload(): TemporaryUploadedFile
{
    $item = Livewire::test(FileUpload::class, ['fileRules' => ['image']])->set('uploads', UploadedFile::fake()->image('stamp.png', 100, 100))->get('items')[0];

    return TemporaryUploadedFile::unserializeFromLivewireRequest($item['upload']);
}

test('a print writes one audit entry with the values', function (): void {
    $signer = User::factory()->create(['name' => 'Siti']);
    Profile::factory()->for($this->organization)->for($signer)->for(Position::factory()->for($this->organization)->create(['name' => 'Director']))->create();

    $file = printManual('printed', noticeData(), ['remark' => 'Reminder'], manualDetails($signer, [new CarbonCopy('Finance')]), source: $this->organization);

    $entry = manualEntries()->sole();
    expect($file->name)->toBe('ref-9.pdf')
        ->and($entry->event)->toBe('printed-manual-letter')
        ->and($entry->causer?->is($this->actor))->toBeTrue()
        ->and(data_get($entry->properties, 'type'))->toBe('printed')
        ->and(data_get($entry->properties, 'data.organizationName'))->toBe('Acme')
        ->and(data_get($entry->properties, 'extra.remark'))->toBe('Reminder')
        ->and(data_get($entry->properties, 'details.referenceNumber'))->toBe('REF-9')
        ->and(data_get($entry->properties, 'details.signer.name'))->toBe('Siti')
        ->and(data_get($entry->properties, 'details.signerProfileId'))->toBe($signer->profile?->id)
        ->and(data_get($entry->properties, 'details.signerPosition'))->toBe('Director')
        ->and(data_get($entry->properties, 'details.letterhead'))->toBeNull()
        ->and(data_get($entry->properties, 'source_type'))->toBe($this->organization->getMorphClass())
        ->and(data_get($entry->properties, 'source_id'))->toBe($this->organization->id);
    Pdf::assertSee('Director');
    Pdf::assertSee('Finance');
    Pdf::assertDontSee('Draft');
});

test('a print logs the letterhead it printed', function (): void {
    $letterhead = Letterhead::factory()->for($this->organization)->create(['name' => 'Head office']);

    printManual('printed', noticeData(), ['remark' => 'Reminder'], new PrintDetails('REF-9', null, null, null, [], true, false));

    expect(data_get(manualEntries()->sole()->properties, 'details.letterhead'))->toBe(['id' => $letterhead->id, 'name' => 'Head office']);
});

test('a print writes its audit entry while activity logging is off', function (): void {
    activity()->withoutLogging(fn (): PdfFile => printManual('printed', noticeData(), ['remark' => 'Reminder']));

    expect(manualEntries()->count())->toBe(1);
});

test('a print keeps the trace id and the impersonator on its audit entry', function (): void {
    $impersonator = User::factory()->create();
    context()->add('trace_id', 'trace-abc');
    context()->add('impersonator_id', $impersonator->id);

    printManual('printed', noticeData(), ['remark' => 'Reminder']);

    $entry = manualEntries()->sole();
    expect($entry->getProperty('trace_id'))->toBe('trace-abc')
        ->and($entry->getProperty('impersonator_id'))->toBe($impersonator->id);
});

test('a print makes no letter row and does not move the sequence', function (): void {
    printManual('numbered', noticeData(), ['remark' => 'Reminder'], manualDetails(reference: null));

    expect(Letter::query()->withTrashed()->count())->toBe(0)
        ->and(RunningNumber::query()->count())->toBe(0);
});

test('a preview writes no audit entry and marks the page as a draft', function (): void {
    printManual('printed', noticeData(), ['remark' => 'Reminder'], preview: true);

    expect(manualEntries()->count())->toBe(0);
    Pdf::assertSee('Draft');
});

test('a ticked group prints its section', function (): void {
    printManual('notice', noticeData(['works' => ['contractor' => 'Builder Bhd']]));
    Pdf::assertSee('Builder Bhd');
});

test('an unticked group prints no section', function (): void {
    printManual('notice', noticeData());
    Pdf::assertDontSee('Builder Bhd');
});

test('an upload ends on the audit entry and its uuid is logged', function (): void {
    printManual('printed', noticeData(), ['remark' => 'Reminder', 'stamp' => stampUpload()]);

    $entry = manualEntries()->sole();
    $media = $entry->getMedia(MediaCollection::LetterImages)->sole();
    expect(data_get($entry->properties, 'extra.stamp'))->toBe($media->uuid)
        ->and($media->file_name)->toBe('stamp.png');
});

test('a print keeps the upload for the next print', function (): void {
    $upload = stampUpload();

    printManual('printed', noticeData(), ['remark' => 'Reminder', 'stamp' => $upload]);

    expect($upload->exists())->toBeTrue();
});

test('a preview keeps the upload out of the audit log', function (): void {
    printManual('printed', noticeData(), ['remark' => 'Reminder', 'stamp' => stampUpload()], preview: true);

    expect(manualEntries()->count())->toBe(0)->and(DB::table('media')->count())->toBe(0);
});

test('a failed audit entry leaves no stored image', function (): void {
    AuditEntry::updating(fn (): never => throw new RuntimeException('The audit entry failed.'));

    expect(fn (): PdfFile => printManual('printed', noticeData(), ['remark' => 'Reminder', 'stamp' => stampUpload()]))->toThrow(RuntimeException::class, 'The audit entry failed.');
    expect(manualEntries()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBeEmpty();
});

test('an audit entry that an outer transaction rolls back leaves no stored image', function (): void {
    expect(fn (): mixed => DB::transaction(function (): void {
        printManual('printed', noticeData(), ['remark' => 'Reminder', 'stamp' => stampUpload()]);

        throw new RuntimeException('A later step failed.');
    }))->toThrow(RuntimeException::class, 'A later step failed.');

    expect(manualEntries()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBeEmpty();
});

function manualCrestImage(): Media
{
    $crest = Crest::query()->create(['name' => 'Crest']);

    return $crest->addMedia(base_path('tests/Fixtures/Files/pixel.png'))->preservingOriginal()->toMediaCollection();
}

test('an image of the source stays on the source and its uuid is logged', function (): void {
    $media = manualCrestImage();
    $crest = Crest::query()->sole();

    PrintManualLetter::make()->execute(LetterTypes::find('crest'), ['logo' => $media->uuid], [], manualDetails(), $this->actor, $crest);

    $entry = manualEntries()->sole();
    expect($entry->getMedia(MediaCollection::LetterImages))->toBeEmpty()
        ->and(data_get($entry->properties, 'data.logo'))->toBe($media->uuid)
        ->and($crest->fresh()?->getMedia())->toHaveCount(1);
});

test('an image uuid of another owner is refused', function (): void {
    $media = manualCrestImage();

    expect(fn (): PdfFile => printManual('printed', noticeData(), ['remark' => 'x', 'stamp' => $media->uuid]))->toThrow(ValidationException::class);
    expect(manualEntries()->count())->toBe(0);
});

test('a missing required value is refused with a key for the part', function (): void {
    try {
        printManual('printed', noticeData(['organizationName' => '']), ['remark' => 'x']);
    } catch (ValidationException $validationException) {
        expect(array_keys($validationException->errors()))->toBe(['data.organizationName']);

        return;
    }

    throw new RuntimeException('The print was not refused.');
});

test('a signer without a position is refused', function (): void {
    $signer = User::factory()->create();
    Profile::factory()->for($this->organization)->for($signer)->create(['position_id' => null]);

    expect(fn (): PdfFile => printManual('printed', noticeData(), ['remark' => 'x'], manualDetails($signer)))->toThrow(ValidationException::class);
    expect(manualEntries()->count())->toBe(0);
});

test('a letter start logs the letter id', function (): void {
    $letter = Letter::factory()->ofType('printed')->create(['source_type' => $this->organization->getMorphClass(), 'source_id' => $this->organization->id]);

    printManual('printed', noticeData(), ['remark' => 'x'], source: $this->organization, letter: $letter);

    expect(data_get(manualEntries()->sole()->properties, 'letter_id'))->toBe($letter->id);
});

test('a letter of another source or type is refused', function (): void {
    $other = Organization::factory()->create();
    $foreign = Letter::factory()->ofType('printed')->create(['source_type' => $other->getMorphClass(), 'source_id' => $other->id]);
    $wrongType = Letter::factory()->ofType('notice')->create(['source_type' => $this->organization->getMorphClass(), 'source_id' => $this->organization->id]);

    expect(fn (): PdfFile => printManual('printed', noticeData(), ['remark' => 'x'], source: $this->organization, letter: $foreign))->toThrow(LogicException::class)
        ->and(fn (): PdfFile => printManual('printed', noticeData(), ['remark' => 'x'], source: $this->organization, letter: $wrongType))->toThrow(LogicException::class)
        ->and(fn (): PdfFile => printManual('printed', noticeData(), ['remark' => 'x'], letter: $foreign))->toThrow(LogicException::class);
});

function letterWithStamp(Organization $source): Letter
{
    $letter = Letter::factory()->ofType('printed')->create(['source_type' => $source->getMorphClass(), 'source_id' => $source->id]);
    $media = $letter->addMedia(base_path('tests/Fixtures/Files/pixel.png'))->preservingOriginal()->toMediaCollection(MediaCollection::LetterImages->value);
    $letter->update(['extra' => ['remark' => 'x', 'stamp' => $media->uuid]]);

    return $letter;
}

test('an image of the letter is copied onto the audit entry and stays when the letter image is replaced', function (): void {
    $letter = letterWithStamp($this->organization);

    printManual('printed', noticeData(), $letter->extra, source: $this->organization, letter: $letter);
    SaveLetter::make()->execute($letter, LetterTypes::find('printed'), $this->organization, $this->actor, manualDetails(), ['remark' => 'x', 'stamp' => stampUpload()]);

    $entry = manualEntries()->sole();
    $copy = $entry->getMedia(MediaCollection::LetterImages)->sole();
    expect(data_get($entry->properties, 'extra.stamp'))->toBe($copy->uuid)
        ->and(Storage::disk('media')->exists($copy->getPathRelativeToRoot()))->toBeTrue();
});

test('a failed audit entry leaves no copy of a letter image', function (): void {
    $letter = letterWithStamp($this->organization);
    $files = Storage::disk('media')->allFiles();
    AuditEntry::updating(fn (): never => throw new RuntimeException('The audit entry failed.'));

    expect(fn (): PdfFile => printManual('printed', noticeData(), $letter->extra, source: $this->organization, letter: $letter))->toThrow(RuntimeException::class, 'The audit entry failed.');
    expect(Storage::disk('media')->allFiles())->toBe($files);
});

function manualErrors(array $data, array $extra): array
{
    try {
        printManual('labelled', $data, $extra);
    } catch (ValidationException $validationException) {
        return $validationException->errors();
    }

    throw new RuntimeException('The print was not refused.');
}

test('a missing required value is named by its label in the message', function (): void {
    $extra = ['remark' => 'x', 'lines' => [['amount' => 5]]];

    expect(manualErrors(noticeData(['organizationName' => '']), $extra)['data.organizationName'])->toBe(['The organisation name field is required.']);

    app()->setLocale('ms');

    expect(manualErrors(noticeData(['organizationName' => '']), $extra)['data.organizationName'])->toBe(['Medan organisation name diperlukan.']);
});

test('a wrong table column value is named by the label of the column, without a row index', function (): void {
    $errors = manualErrors(noticeData(), ['remark' => 'x', 'lines' => [['amount' => 5], ['amount' => 'abc']]]);

    expect($errors['extra.lines.1.amount'])->toBe(['The unit price field must be a number.']);

    app()->setLocale('ms');

    expect(manualErrors(noticeData(), ['remark' => 'x', 'lines' => [['amount' => 'abc']]])['extra.lines.0.amount'])->toBe(['Medan unit price mesti nombor.']);
});

test('a manual Word print writes its audit entry, logs no letterhead, and has no draft mark', function (): void {
    $engine = FakeWordEngine::bind();
    Letterhead::factory()->for($this->organization)->create();
    $data = new WordNoticeLetter()->data($this->organization, CarbonImmutable::parse('2026-03-01'));

    $file = printManual('word', $data, ['remark' => 'Reminder'], new PrintDetails('REF-9', null, CarbonImmutable::parse('2026-03-10'), null, [], true, false), source: $this->organization);

    $entry = manualEntries()->sole();
    expect($file->content)->toBe($engine->output)
        ->and($engine->lastText())->toContain('Our reference: REF-9', 'Acme Sdn Bhd', 'Remark: Reminder')
        ->and(data_get($entry->properties, 'type'))->toBe('word')
        ->and(data_get($entry->properties, 'details.letterhead'))->toBeNull();
});

test('a manual Word preview writes no audit entry and has the draft mark', function (): void {
    FakeWordEngine::bind();
    $data = new WordNoticeLetter()->data($this->organization, CarbonImmutable::parse('2026-03-01'));

    $file = printManual('word', $data, ['remark' => 'Reminder'], preview: true, source: $this->organization);

    expect($file->content)->toContain('(DRAFT) Tj')
        ->and(manualEntries()->count())->toBe(0);
});

test('a failed render hides the letter data in the frame of the print', function (): void {
    view()->composer('*', fn (): never => throw new RuntimeException('The render failed.'));
    $frame = null;
    $ignoreArgs = ini_get('zend.exception_ignore_args');
    ini_set('zend.exception_ignore_args', '0');

    try {
        printManual('printed', noticeData(), ['remark' => 'Reminder']);
    } catch (RuntimeException $runtimeException) {
        $frame = collect($runtimeException->getTrace())->first(fn (array $frame): bool => ($frame['class'] ?? null) === PrintManualLetter::class && $frame['function'] === 'execute');
    } finally {
        ini_set('zend.exception_ignore_args', (string) $ignoreArgs);
    }

    expect($frame['args'][1] ?? null)->toBeInstanceOf(SensitiveParameterValue::class)
        ->and($frame['args'][2] ?? null)->toBeInstanceOf(SensitiveParameterValue::class);
});

test('a print logs the table rows in the order of the input, also in a table inside a group', function (): void {
    $extra = [
        'lines' => [['detail' => ['note' => 'First']], ['detail' => null]],
        'box' => ['rows' => [['detail' => ['note' => 'First']], ['detail' => null]]],
    ];

    printManual('table', noticeData(), $extra);

    expect(manualEntries()->sole()->properties['extra'])->toBe($extra);
});

test('an error in a table row of a print names the index of the input row', function (): void {
    $extra = ['lines' => [['detail' => ['note' => 'First']], ['detail' => ['note' => str_repeat('a', 300)]]], 'box' => null];

    expect(fn (): PdfFile => printManual('table', noticeData(), $extra))->toThrow(function (ValidationException $exception): void {
        expect(array_keys($exception->errors()))->toBe(['extra.lines.1.detail.note']);
    });
});

test('a manual Word letter uses the template of its source, and a blank one the template for no source', function (bool $withSource, string $expected): void {
    $engine = FakeWordEngine::bind();
    File::ensureDirectoryExists($this->directory);
    new ReservedPlacesTemplate()->write("{$this->directory}/source.docx", 'Source template');
    new ReservedPlacesTemplate()->write("{$this->directory}/blank.docx", 'Blank template');
    app()->instance(SourceTemplateNoticeLetter::class, new SourceTemplateNoticeLetter(['Acme Sdn Bhd' => "{$this->directory}/source.docx"], "{$this->directory}/blank.docx"));
    config(['system.letters.types' => [...config()->array('system.letters.types'), 'chosen' => SourceTemplateNoticeLetter::class]]);
    $data = new WordNoticeLetter()->data($this->organization, CarbonImmutable::parse('2026-03-01'));

    printManual('chosen', $data, ['remark' => 'Reminder'], source: $withSource ? $this->organization : null);

    expect($engine->lastText())->toContain('Our reference: REF-9', $expected);
})->with([
    'from a source' => [true, 'Source template'],
    'blank' => [false, 'Blank template'],
]);
