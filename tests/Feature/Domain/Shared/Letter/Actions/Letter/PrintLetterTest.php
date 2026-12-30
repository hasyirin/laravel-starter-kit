<?php

declare(strict_types=1);

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Common\Support\PdfFile;
use App\Domain\Shared\Letter\Actions\Letter\AssignReferenceNumber;
use App\Domain\Shared\Letter\Actions\Letter\PrintLetter;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Models\Letterhead;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Media\Enums\MediaCollection;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Organization\Models\Position;
use App\Domain\Shared\Word\Contracts\WordEngine;
use App\Domain\Shared\Word\Exceptions\WordConversionFailed;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPdf\Facades\Pdf;
use Tests\Fixtures\Models\Crest;
use Tests\Fixtures\Support\BrokenMappingLetter;
use Tests\Fixtures\Support\CrestLetter;
use Tests\Fixtures\Support\ExtraNoticeLetter;
use Tests\Fixtures\Support\MalayNoticeLetter;
use Tests\Fixtures\Support\NumberedPrintedLetter;
use Tests\Fixtures\Support\PrintedNoticeLetter;
use Tests\Fixtures\Support\SourceTemplateNoticeLetter;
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
    config(['system.letters.types' => [
        'printed' => PrintedNoticeLetter::class,
        'malay' => MalayNoticeLetter::class,
        'numbered' => NumberedPrintedLetter::class,
        'plain' => ExtraNoticeLetter::class,
        'word' => WordNoticeLetter::class,
    ]]);
    $this->organization = Organization::factory()->create(['name' => 'Acme Sdn Bhd']);
    $this->printer = User::factory()->create();
    Profile::factory()->for($this->organization)->for($this->printer)->create();
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

function printable(string $type, array $attributes = []): Letter
{
    return Letter::factory()->ofType($type)->create([
        'source_type' => (new Organization)->getMorphClass(),
        'source_id' => test()->organization->id,
        'extra' => ['remark' => 'Reminder'],
        ...$attributes,
    ]);
}

function printLetter(Letter $letter, bool $preview = false): PdfFile
{
    return PrintLetter::make()->execute($letter, test()->printer, $preview);
}

test('a preview assigns no number and keeps nothing', function (): void {
    Pdf::fake();
    $letter = printable('numbered');

    $file = printLetter($letter, preview: true);

    expect($file)->toBeInstanceOf(PdfFile::class)
        ->and($letter->fresh()?->reference_number)->toBeNull()
        ->and($letter->fresh()?->date)->toBeNull()
        ->and($letter->getMedia(MediaCollection::Prints))->toBeEmpty();
    Pdf::assertSee('Draft');
});

test('a preview of a dated letter uses its date', function (): void {
    Pdf::fake();
    $letter = printable('malay', ['date' => '2026-03-10']);

    printLetter($letter, preview: true);

    Pdf::assertSee('10 Mac 2026');
});

test('a preview of an undated letter uses today', function (): void {
    Pdf::fake();
    $this->travelTo(CarbonImmutable::parse('2026-07-04 10:00', config()->string('system.timezone')));

    printLetter(printable('malay'), preview: true);

    Pdf::assertSee('4 Julai 2026');
});

test('a print assigns a number and does not mark a draft', function (): void {
    Pdf::fake();
    $letter = printable('numbered');

    printLetter($letter);

    expect($letter->fresh()?->reference_number)->toBe('N/1')
        ->and($letter->fresh()?->date)->not->toBeNull();
    Pdf::assertSee('N/1');
    Pdf::assertDontSee('Draft');
});

test('a print keeps the number of a reprint', function (): void {
    Pdf::fake();
    $letter = printable('numbered');

    printLetter($letter);
    printLetter($letter);

    expect($letter->fresh()?->reference_number)->toBe('N/1');
});

test('extra fields reach the view', function (): void {
    Pdf::fake();

    printLetter(printable('printed', ['extra' => ['remark' => 'Final reminder']]), preview: true);

    Pdf::assertSee('Final reminder');
});

test('the date prints in the format and locale of the type', function (string $type, string $month): void {
    Pdf::fake();

    printLetter(printable($type, ['date' => '2026-03-10']), preview: true);

    Pdf::assertSee("10 {$month} 2026");
})->with([
    'ms-MY' => ['malay', 'Mac'],
    'default locale' => ['printed', 'March'],
]);

test('the signer name and position come from the signature profile, also after the position is deleted', function (): void {
    Pdf::fake();
    $position = Position::factory()->for($this->organization)->create(['name' => 'Director']);
    $signer = User::factory()->create(['name' => 'Aminah Binti Ali']);
    Profile::factory()->for($this->organization)->for($signer)->create(['position_id' => $position->id]);
    $letter = printable('printed');
    $letter->act(Act::Sign, $signer);

    $position->delete();

    printLetter($letter->fresh(), preview: true);

    Pdf::assertSee(['Aminah Binti Ali', 'Director']);
});

test('the carbon copies print', function (): void {
    Pdf::fake();
    $letter = printable('printed');
    $letter->carbon_copies = [new CarbonCopy('Finance Unit')];
    $letter->save();

    printLetter($letter, preview: true);

    Pdf::assertSee('Finance Unit');
});

test('a letter with a letterhead prints its images', function (): void {
    Pdf::fake();
    Letterhead::factory()->withImages()->create(['organization_id' => $this->organization->id]);

    printLetter(printable('printed', ['with_letterhead' => true]), preview: true);

    Pdf::assertSee("url('data:image/png;base64,");
});

test('a letter without a letterhead prints with none when none is found', function (): void {
    Pdf::fake();

    printLetter(printable('printed', ['with_letterhead' => true]), preview: true);

    Pdf::assertDontSee('data:image');
});

test('a letter without the letterhead option prints with none', function (): void {
    Pdf::fake();
    Letterhead::factory()->withImages()->create(['organization_id' => $this->organization->id]);

    printLetter(printable('printed', ['with_letterhead' => false]), preview: true);

    Pdf::assertDontSee('data:image');
});

test('a deleted image in the letter data refuses the print', function (): void {
    Pdf::fake();
    $letter = printable('printed', ['extra' => ['remark' => 'x', 'stamp' => (string) str()->uuid()]]);

    expect(fn (): PdfFile => printLetter($letter))->toThrow(ValidationException::class);
});

test('a refused print assigns no number and no date and leaves the sequence', function (): void {
    Pdf::fake();
    $refused = printable('numbered', ['extra' => ['remark' => 'x', 'stamp' => (string) str()->uuid()]]);

    expect(fn (): PdfFile => printLetter($refused))->toThrow(ValidationException::class);

    expect($refused->fresh()?->reference_number)->toBeNull()
        ->and($refused->fresh()?->date)->toBeNull()
        ->and($refused->fresh()?->sequence_number)->toBeNull();

    printLetter(printable('numbered'));
    expect(Letter::query()->whereNotNull('reference_number')->value('reference_number'))->toBe('N/1');
});

test('a deleted image in the mapped data refuses the print and assigns no number', function (): void {
    Pdf::fake();
    config(['system.letters.types' => ['crest' => CrestLetter::class]]);
    $crest = Crest::query()->create(['name' => 'Crest']);
    $media = $crest->addMedia(base_path('tests/Fixtures/Files/pixel.png'))->preservingOriginal()->toMediaCollection();
    config(['test.crest_logo' => $media->uuid]);
    $media->delete();
    $letter = Letter::factory()->ofType('crest')->create(['source_type' => 'crest', 'source_id' => $crest->id]);

    expect(fn (): PdfFile => printLetter($letter))->toThrow(ValidationException::class);

    expect($letter->fresh()?->reference_number)->toBeNull()->and($letter->fresh()?->date)->toBeNull();
});

test('the stored date is the date the data was built with', function (): void {
    Pdf::fake();
    $letter = printable('numbered');

    AssignReferenceNumber::make()->execute($letter, $this->printer, CarbonImmutable::parse('2026-01-02'));

    expect($letter->fresh()?->date?->toDateString())->toBe('2026-01-02');
});

test('a print stores the date it rendered', function (): void {
    Pdf::fake();
    $this->travelTo(CarbonImmutable::parse('2026-07-04 23:59:59', config()->string('system.timezone')));
    $letter = printable('numbered');

    printLetter($letter);

    expect($letter->fresh()?->date?->toDateString())->toBe('2026-07-04');
});

test('a letter type mapping error is not reported as a deleted file', function (): void {
    Pdf::fake();
    config(['system.letters.types' => ['broken' => BrokenMappingLetter::class]]);

    expect(fn (): PdfFile => printLetter(printable('broken')))->toThrow(InvalidArgumentException::class);
});

test('a printer without a profile prints a letter with the letterhead option', function (): void {
    Pdf::fake();
    $printer = User::factory()->create();

    PrintLetter::make()->execute(printable('printed', ['with_letterhead' => true]), $printer, preview: true);

    Pdf::assertSee('Reminder');
});

test('a kept print stores the bytes with the printer and time', function (): void {
    Pdf::fake();
    $this->travelTo(CarbonImmutable::parse('2026-07-04 10:00:00'));
    $letter = printable('printed', ['reference_number' => 'REF/1']);

    $file = printLetter($letter);
    $media = $letter->fresh()->getMedia(MediaCollection::Prints);

    expect($media)->toHaveCount(1)
        ->and($media[0]->getCustomProperty('user_id'))->toBe($this->printer->id)
        ->and($media[0]->getCustomProperty('printed_at'))->toBe(now()->toIso8601String())
        ->and(Storage::disk('media')->get($media[0]->getPathRelativeToRoot()))->toBe($file->content);
});

test('a type without kept prints stores nothing', function (): void {
    Pdf::fake();
    $letter = printable('malay', ['reference_number' => 'REF/1']);

    printLetter($letter);

    expect($letter->fresh()->getMedia(MediaCollection::Prints))->toBeEmpty();
});

test('a preview of a type with kept prints stores nothing', function (): void {
    Pdf::fake();
    $letter = printable('printed');

    printLetter($letter, preview: true);

    expect($letter->fresh()->getMedia(MediaCollection::Prints))->toBeEmpty();
});

test('the file downloads and shows inline as a pdf', function (): void {
    Pdf::fake();
    $file = printLetter(printable('printed'), preview: true);

    $inline = $file->inline();
    $download = $file->download();

    expect($inline->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($inline->headers->get('Content-Disposition'))->toContain('inline')
        ->and($inline->getContent())->toBe($file->content)
        ->and($download->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($download->headers->get('Content-Disposition'))->toContain($file->name);
});

test('a Word preview has the draft mark, no reference number, and keeps no print', function (): void {
    $engine = FakeWordEngine::bind();
    $letter = printable('word');

    $file = printLetter($letter, preview: true);

    expect($file->content)->toContain('(DRAFT) Tj')
        ->and($engine->lastText())->toContain('Our reference: Date:')
        ->and($letter->fresh()?->reference_number)->toBeNull()
        ->and($letter->fresh()->getMedia(MediaCollection::Prints))->toBeEmpty();
});

test('a Word print has no draft mark and its document holds the new number', function (): void {
    $engine = FakeWordEngine::bind();
    $letter = printable('word');

    $file = printLetter($letter);

    expect($file->content)->toBe($engine->output)
        ->and($file->name)->toBe('w-1.pdf')
        ->and($letter->fresh()?->reference_number)->toBe('W/1')
        ->and($engine->lastText())->toContain('Our reference: W/1', 'Remark: Reminder');
});

test('a Word reprint keeps its number', function (): void {
    $engine = FakeWordEngine::bind();
    $letter = printable('word');

    printLetter($letter);
    printLetter($letter->fresh());

    expect($letter->fresh()?->reference_number)->toBe('W/1')
        ->and($engine->documents)->toHaveCount(2)
        ->and($engine->lastText())->toContain('Our reference: W/1');
});

test('a kept Word print stores the bytes it returns', function (): void {
    FakeWordEngine::bind();
    $letter = printable('word');

    $file = printLetter($letter);
    $media = $letter->fresh()->getMedia(MediaCollection::Prints);

    expect($media)->toHaveCount(1)
        ->and(Storage::disk('media')->get($media[0]->getPathRelativeToRoot()))->toBe($file->content);
});

test('the signer, the carbon copies, and the signing block of the letter reach the Word document', function (bool $computerSigned, string $kept, string $removed): void {
    $engine = FakeWordEngine::bind();
    $position = Position::factory()->for($this->organization)->create(['name' => 'Director']);
    $signer = User::factory()->create(['name' => 'Aminah Binti Ali']);
    Profile::factory()->for($this->organization)->for($signer)->create(['position_id' => $position->id]);
    $letter = printable('word', ['computer_signed' => $computerSigned]);
    $letter->carbon_copies = [new CarbonCopy('Finance Unit')];
    $letter->save();
    $letter->act(Act::Sign, $signer);

    printLetter($letter->fresh(), preview: true);

    expect($engine->lastText())->toContain('Aminah Binti Ali', 'Director', '- Finance Unit', $kept)->not->toContain($removed);
})->with([
    'computer-signed' => [true, 'No signature is required.', 'Signature: '],
    'hand-signed' => [false, 'Signature: ', 'No signature is required.'],
]);

test('a failed Word conversion throws, keeps the number, and the retry uses it', function (): void {
    $failing = Mockery::mock(WordEngine::class);
    $failing->shouldReceive('pdf')->andThrow(WordConversionFailed::make('fake', 'it failed.'));
    app()->instance(WordEngine::class, $failing);
    $letter = printable('word');

    expect(fn (): PdfFile => printLetter($letter))->toThrow(WordConversionFailed::class)
        ->and($letter->fresh()?->reference_number)->toBe('W/1')
        ->and($letter->fresh()->getMedia(MediaCollection::Prints))->toBeEmpty();

    $engine = FakeWordEngine::bind();
    printLetter($letter->fresh());

    expect($letter->fresh()?->reference_number)->toBe('W/1')
        ->and($engine->lastText())->toContain('Our reference: W/1')
        ->and($letter->fresh()->getMedia(MediaCollection::Prints))->toHaveCount(1);
});

test('a real print keeps the downloaded bytes', function (): void {
    $letter = printable('printed', ['reference_number' => 'REF/1']);

    $file = printLetter($letter);
    $media = $letter->fresh()->getMedia(MediaCollection::Prints);

    expect($file->content)->toStartWith('%PDF')
        ->and($media)->toHaveCount(1)
        ->and(Storage::disk('media')->get($media[0]->getPathRelativeToRoot()))->toBe($file->content);
})->group('chrome');

test('a real print numbers the items', function (): void {
    expect(shell_exec('command -v pdftotext'))->not->toBeEmpty('pdftotext (poppler-utils) is required for this test.');

    $path = storage_path('framework/testing/'.str()->uuid7().'.pdf');
    file_put_contents($path, printLetter(printable('printed'), preview: true)->content);

    $text = (string) shell_exec('pdftotext '.escapeshellarg($path).' -');
    File::delete($path);

    expect(strtolower($text))->toContain('reminder')->and($text)->toContain('1.')->toContain('2.');
})->group('chrome');

test('the print of a Word letter uses the template of its source', function (string $sourceName, string $expected): void {
    $engine = FakeWordEngine::bind();
    File::ensureDirectoryExists($this->directory);
    new ReservedPlacesTemplate()->write("{$this->directory}/branch.docx", 'Branch template');
    app()->instance(SourceTemplateNoticeLetter::class, new SourceTemplateNoticeLetter(['Branch Sdn Bhd' => "{$this->directory}/branch.docx"]));
    config(['system.letters.types' => [...config()->array('system.letters.types'), 'chosen' => SourceTemplateNoticeLetter::class]]);
    $this->organization->update(['name' => $sourceName]);

    printLetter(printable('chosen'));

    expect($engine->lastText())->toContain('Our reference: W/1', $expected);
})->with([
    'a source with its own template' => ['Branch Sdn Bhd', 'Branch template'],
    'a source with the default template' => ['Acme Sdn Bhd', 'Contractor: Example Works'],
]);
