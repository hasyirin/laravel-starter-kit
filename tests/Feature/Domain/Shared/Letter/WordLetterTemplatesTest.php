<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Support\WordFile;
use App\Domain\Shared\Letter\Actions\Rendering\FillLetterTemplate;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\LetterData;
use App\Domain\Shared\Letter\Support\LetterPlaces;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\LetterTypes;
use App\Domain\Shared\Letter\Support\LetterView;
use App\Domain\Shared\Letter\Support\WordLetterType;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Word\Support\WordTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Tests\Fixtures\Support\WordNoticeLetter;
use Tests\Fixtures\Word\WordNoticeTemplate;

beforeEach(function (): void {
    $this->directory = storage_path('framework/testing/'.str()->uuid7());
    File::ensureDirectoryExists($this->directory);
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

/**
 * @param  array<string, WordLetterType>  $types
 * @return array<string, string>
 */
function wordTemplateProblems(array $types): array
{
    return collect($types)
        ->map(function (WordLetterType $type): ?string {
            try {
                LetterPlaces::check($type, WordTemplate::open($type->template())->places());
            } catch (LogicException|InvalidArgumentException $exception) {
                return $exception->getMessage();
            }

            return null;
        })
        ->filter()
        ->all();
}

function wordNoticeText(string $directory, WordFile $file): string
{
    $path = $directory.'/'.str()->uuid7().'.docx';
    File::put($path, $file->content);

    $zip = new ZipArchive;
    $zip->open($path);

    $xml = (string) $zip->getFromName('word/document.xml');
    $zip->close();

    $document = new DOMDocument;
    expect($document->loadXML($xml))->toBeTrue();

    return (string) $document->documentElement?->textContent;
}

/**
 * @return list<string>
 */
function wordNoticeMedia(string $directory, WordFile $file): array
{
    $path = $directory.'/'.str()->uuid7().'.docx';
    File::put($path, $file->content);

    $zip = new ZipArchive;
    $zip->open($path);

    $names = collect(range(0, $zip->numFiles - 1))
        ->map(fn (int $index): string => (string) $zip->getNameIndex($index))
        ->filter(fn (string $name): bool => str_starts_with($name, 'word/media/'))
        ->values()
        ->all();
    $zip->close();

    return $names;
}

test('the kit example Word template fits its letter type', function (): void {
    config()->set('system.letters.types', ['word-notice' => WordNoticeLetter::class]);

    expect(wordTemplateProblems(['word-notice' => new WordNoticeLetter]))->toBeEmpty();
});

test('the Word template of each registered Word letter type fits its letter type', function (): void {
    $types = collect(LetterTypes::all())
        ->filter(fn (LetterType $type): bool => $type instanceof WordLetterType)
        ->all();

    expect(wordTemplateProblems($types))->toBeEmpty();
});

test('the committed kit example Word template has the places that its generator writes', function (): void {
    $generated = $this->directory.'/notice.docx';
    new WordNoticeTemplate()->write($generated);

    expect(WordTemplate::open(base_path('tests/Fixtures/Word/letters/notice.docx'))->places())
        ->toBe(WordTemplate::open($generated)->places());
});

test('a fill of the kit example leaves no unfilled place and keeps only the signing block of the print', function (bool $computerSigned, string $kept, string $removed): void {
    config()->set('system.letters.types', ['word-notice' => WordNoticeLetter::class]);
    Storage::fake('local');
    Storage::disk('local')->put('livewire-tmp/stamp.png', File::get(base_path('tests/Fixtures/Files/pixel.png')));

    $type = new WordNoticeLetter;
    $date = CarbonImmutable::parse('2026-03-01');
    $organization = Organization::factory()->create(['name' => 'Acme']);
    $view = new LetterView(
        referenceNumber: 'W/7',
        date: $date,
        formattedDate: $type->letterDate($date),
        signerName: 'Aminah',
        signerPosition: 'Director',
        carbonCopies: [new CarbonCopy('Finance'), new CarbonCopy('Legal')],
        letterhead: null,
        computerSigned: $computerSigned,
    );

    $file = FillLetterTemplate::make()->execute(
        $type,
        $type->letterData($organization, $date),
        LetterData::from($type->extraFields(), ['remark' => 'Handle with care.', 'stamp' => new TemporaryUploadedFile('stamp.png', 'local')]),
        $view,
    );

    expect($file->name)->toBe('w-7.docx')
        ->and(wordNoticeText($this->directory, $file))
        ->not->toContain('${')
        ->toContain('Our reference: W/7', 'Acme', 'Notice fee', 'Contractor: Example Works', 'Remark: Handle with care.', '- Finance', '- Legal', $kept)
        ->not->toContain($removed)
        ->and(wordNoticeMedia($this->directory, $file))->toHaveCount(1);
})->with([
    'computer-signed' => [true, 'No signature is required.', 'Signature: '],
    'hand-signed' => [false, 'Signature: ', 'No signature is required.'],
]);
