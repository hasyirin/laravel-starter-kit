<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Support\WordFile;
use App\Domain\Shared\Letter\Actions\Rendering\FillLetterTemplate;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\Field;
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
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\Fixtures\Support\PermitTemplatesLetter;
use Tests\Fixtures\Support\PermitWordLetter;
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
                $templatePlaces = collect($type->templates())
                    ->mapWithKeys(fn (string $path): array => [$path => WordTemplate::open($path)->places()]);
            } catch (LogicException|InvalidArgumentException $exception) {
                return $exception->getMessage();
            }

            $problems = $templatePlaces
                ->map(fn (array $places, string $path): ?string => wordTemplateProblem(fn () => LetterPlaces::check($type, $places, $path)))
                ->push(wordTemplateProblem(fn () => LetterPlaces::checkCoverage($type, $templatePlaces->values()->all())))
                ->filter();

            if ($problems->isEmpty()) {
                return null;
            }

            return $problems->implode("\n");
        })
        ->filter()
        ->all();
}

function wordTemplateProblem(Closure $check): ?string
{
    try {
        $check();
    } catch (LogicException $logicException) {
        return $logicException->getMessage();
    }

    return null;
}

/**
 * @param  list<string>  $paragraphs
 */
function wordTemplateFile(string $directory, string $name, array $paragraphs): string
{
    $phpWord = new PhpWord;
    $section = $phpWord->addSection();
    collect($paragraphs)->each(fn (string $paragraph) => $section->addText($paragraph));

    $path = "{$directory}/{$name}";
    IOFactory::createWriter($phpWord, 'Word2007')->save($path);

    return $path;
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

test('each template of a type that requires every field place must hold every field place', function (int $partial): void {
    config()->set('system.letters.types', ['permit-word' => PermitWordLetter::class]);
    $paths = [
        wordTemplateFile($this->directory, 'first.docx', ['${referenceNumber}', '${date}', '${signerName}', '${title}']),
        wordTemplateFile($this->directory, 'second.docx', ['${referenceNumber}', '${date}', '${signerName}', '${title}']),
    ];
    $paths[$partial] = wordTemplateFile($this->directory, "partial-{$partial}.docx", ['${referenceNumber}', '${date}', '${signerName}']);
    $type = new PermitTemplatesLetter(templatePaths: $paths, path: $paths[0], fields: [Field::text('title')], carbonCopies: false);

    expect(wordTemplateProblems(['permit-word' => $type]))
        ->toBe(['permit-word' => "permit-word: the Word template [partial-{$partial}.docx] does not fit the letter type: the place \${title} is missing."]);
})->with(['the first template' => 0, 'the second template' => 1]);

test('the templates of an optional-place type fit when together they hold every field place', function (): void {
    config()->set('system.letters.types', ['permit-word' => PermitWordLetter::class]);
    $paths = [
        wordTemplateFile($this->directory, 'first.docx', ['${referenceNumber}', '${date}', '${signerName}', '${title}']),
        wordTemplateFile($this->directory, 'second.docx', ['${referenceNumber}', '${date}', '${signerName}', '${items}', '${items.item}', '${/items}']),
    ];
    $type = new PermitTemplatesLetter(templatePaths: $paths, everyFieldPlace: false, path: $paths[0], fields: [Field::text('title'), Field::list('items')], carbonCopies: false);

    expect(wordTemplateProblems(['permit-word' => $type]))->toBeEmpty();
});

test('a field place that no template of an optional-place type holds fails the check', function (): void {
    config()->set('system.letters.types', ['permit-word' => PermitWordLetter::class]);
    $paths = [
        wordTemplateFile($this->directory, 'first.docx', ['${referenceNumber}', '${date}', '${signerName}', '${title}']),
        wordTemplateFile($this->directory, 'second.docx', ['${referenceNumber}', '${date}', '${signerName}']),
    ];
    $type = new PermitTemplatesLetter(templatePaths: $paths, everyFieldPlace: false, path: $paths[0], fields: [Field::text('title'), Field::text('remark')], carbonCopies: false);

    expect(wordTemplateProblems(['permit-word' => $type]))
        ->toBe(['permit-word' => 'permit-word: the Word templates do not hold every field place of the letter type: the place ${remark} is in no template.']);
});

test('a type with the default reports a missing field place once', function (): void {
    config()->set('system.letters.types', ['permit-word' => PermitWordLetter::class]);
    $path = wordTemplateFile($this->directory, 'only.docx', ['${referenceNumber}', '${date}', '${signerName}']);
    $type = new PermitTemplatesLetter(path: $path, fields: [Field::text('title')], carbonCopies: false);

    expect(wordTemplateProblems(['permit-word' => $type]))
        ->toBe(['permit-word' => 'permit-word: the Word template does not fit the letter type: the place ${title} is missing.']);
});

test('a type whose templates() lists no template fails the check', function (bool $everyFieldPlace): void {
    config()->set('system.letters.types', ['permit-word' => PermitWordLetter::class]);
    $type = new PermitTemplatesLetter(templatePaths: [], everyFieldPlace: $everyFieldPlace, carbonCopies: false);

    expect(wordTemplateProblems(['permit-word' => $type]))
        ->toBe(['permit-word' => 'permit-word: templates() lists no Word template.']);
})->with(['every field place required' => true, 'optional field places' => false]);
