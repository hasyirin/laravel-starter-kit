<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Support\WordFile;
use App\Domain\Shared\Letter\Actions\Rendering\FillLetterTemplate;
use App\Domain\Shared\Letter\Enums\SignerRequirement;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\Shared\Letter\Support\LetterData;
use App\Domain\Shared\Letter\Support\LetterView;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\Fixtures\Support\PermitTemplatesLetter;
use Tests\Fixtures\Support\PermitWordLetter;

beforeEach(function (): void {
    config()->set('system.letters.types', ['permit-word' => PermitWordLetter::class]);
    Storage::fake('local');

    $this->directory = storage_path('framework/testing/'.str()->uuid7());
    File::ensureDirectoryExists($this->directory);
});

afterEach(function (): void {
    Str::createUuidsNormally();
    File::deleteDirectory($this->directory);
});

/**
 * @param  list<string|list<list<string>>>  $content
 */
function makeLetterWordTemplate(string $directory, array $content): string
{
    $phpWord = new PhpWord;
    $section = $phpWord->addSection();

    foreach ($content as $item) {
        if (is_string($item)) {
            $section->addText($item);

            continue;
        }

        $table = $section->addTable();

        foreach ($item as $cells) {
            $table->addRow();
            collect($cells)->each(fn (string $cell) => $table->addCell()->addText($cell));
        }
    }

    $path = $directory.'/'.str()->uuid7().'.docx';
    IOFactory::createWriter($phpWord, 'Word2007')->save($path);

    return $path;
}

/**
 * @param  list<string|list<list<string>>>  $content
 * @return list<string|list<list<string>>>
 */
function letterWordContent(array $content = []): array
{
    return ['Ref ${referenceNumber}', 'Date ${date}', 'Signer ${signerName}', ...$content];
}

/**
 * @param  list<CarbonCopy>  $carbonCopies
 */
function letterWordView(?string $referenceNumber = 'REF/1', array $carbonCopies = [], bool $computerSigned = false, ?string $signerName = 'Aminah', ?string $signerPosition = 'Director'): LetterView
{
    return new LetterView(
        referenceNumber: $referenceNumber,
        date: CarbonImmutable::parse('2026-03-01'),
        formattedDate: '1 March 2026',
        signerName: $signerName,
        signerPosition: $signerPosition,
        carbonCopies: $carbonCopies,
        letterhead: null,
        computerSigned: $computerSigned,
    );
}

/**
 * @param  array<string, mixed>  $values
 * @param  array<string, mixed>  $extra
 */
function fillLetterWord(PermitWordLetter $type, array $values = [], array $extra = [], ?LetterView $view = null): WordFile
{
    return FillLetterTemplate::make()->execute(
        $type,
        LetterData::from($type->fields(), $values),
        LetterData::from($type->extraFields(), $extra),
        $view ?? letterWordView(),
    );
}

function letterWordXml(string $directory, WordFile $file): string
{
    $path = $directory.'/'.str()->uuid7().'.docx';
    File::put($path, $file->content);

    $zip = new ZipArchive;
    $zip->open($path);

    $xml = (string) $zip->getFromName('word/document.xml');
    $zip->close();

    return $xml;
}

/**
 * @return list<string>
 */
function letterWordParagraphs(string $directory, WordFile $file): array
{
    $document = new DOMDocument;
    expect($document->loadXML(letterWordXml($directory, $file)))->toBeTrue();

    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

    $paragraphs = [];

    foreach ($xpath->query('//w:p') ?: [] as $paragraph) {
        $paragraphs[] = (string) $paragraph->textContent;
    }

    return $paragraphs;
}

function letterWordUpload(string $name, string $contents): TemporaryUploadedFile
{
    Storage::disk('local')->put('livewire-tmp/'.$name, $contents);

    return new TemporaryUploadedFile($name, 'local');
}

function letterWordWebp(): string
{
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagewebp($image);

    return (string) ob_get_clean();
}

test('the reserved places fill with the reference number, date, signer name, and signer position', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['Position ${signerPosition}'])), carbonCopies: false);

    expect(letterWordParagraphs($this->directory, fillLetterWord($type)))
        ->toBe(['Ref REF/1', 'Date 1 March 2026', 'Signer Aminah', 'Position Director']);
});

test('a letter without a reference number, a signer, or a position fills them empty', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['Position ${signerPosition}'])), carbonCopies: false);

    $file = fillLetterWord($type, view: letterWordView(referenceNumber: null, signerName: null, signerPosition: null));

    expect(letterWordParagraphs($this->directory, $file))->toBe(['Ref ', 'Date 1 March 2026', 'Signer ', 'Position ']);
});

test('the file takes the reference number as its name, or the type key without one', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent()), carbonCopies: false);

    expect(fillLetterWord($type)->name)->toBe('ref-1.docx')
        ->and(fillLetterWord($type, view: letterWordView(referenceNumber: null))->name)->toBe('permit-word.docx');
});

test('the signer name place can be left out when the signer is hidden', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, ['${referenceNumber}', '${date}']), signer: SignerRequirement::Hidden, carbonCopies: false);

    expect(letterWordParagraphs($this->directory, fillLetterWord($type)))->toBe(['REF/1', '1 March 2026']);
});

test('the carbon copies block is kept once and the carbon copy block repeats for each carbon copy', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent([
        '${carbonCopies}', 's.k.', '${carbonCopy}', '- ${carbonCopy.name}', '${/carbonCopy}', '${/carbonCopies}', 'End',
    ])));

    $file = fillLetterWord($type, view: letterWordView(carbonCopies: [new CarbonCopy('Finance'), new CarbonCopy('Legal')]));

    expect(array_slice(letterWordParagraphs($this->directory, $file), 3))->toBe(['s.k.', '- Finance', '- Legal', 'End']);
});

test('the carbon copies block is removed when there are no carbon copies', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent([
        '${carbonCopies}', 's.k.', '${carbonCopy}', '- ${carbonCopy.name}', '${/carbonCopy}', '${/carbonCopies}', 'End',
    ])));

    expect(array_slice(letterWordParagraphs($this->directory, fillLetterWord($type)), 3))->toBe(['End']);
});

test('the carbon copy block without a wrapper is removed when there are no carbon copies', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['${carbonCopy}', '- ${carbonCopy.name}', '${/carbonCopy}', 'End'])));

    expect(array_slice(letterWordParagraphs($this->directory, fillLetterWord($type)), 3))->toBe(['End']);
});

test('a type without carbon copies ignores the carbon copies of the letter', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent()), carbonCopies: false);

    $file = fillLetterWord($type, view: letterWordView(carbonCopies: [new CarbonCopy('Finance')]));

    expect(letterWordParagraphs($this->directory, $file))->toBe(['Ref REF/1', 'Date 1 March 2026', 'Signer Aminah']);
});

test('a computer-signed print keeps the computer-signed block and removes the hand-signed block', function (bool $computerSigned, string $kept): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent([
        '${computerSigned}', 'No signature is required.', '${/computerSigned}',
        '${handSigned}', 'Signature: ________', '${/handSigned}',
    ])), carbonCopies: false, computerSigned: true);

    $file = fillLetterWord($type, view: letterWordView(computerSigned: $computerSigned));

    expect(array_slice(letterWordParagraphs($this->directory, $file), 3))->toBe([$kept]);
})->with([
    'computer-signed' => [true, 'No signature is required.'],
    'hand-signed' => [false, 'Signature: ________'],
]);

test('text, number, date, and choice fields fill their places', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent(['${title}', '${amount}', '${issuedOn}', '${status}'])),
        fields: [Field::text('title'), Field::number('amount'), Field::date('issuedOn'), Field::choice('status', ['approved' => 'Approved', 'rejected' => 'Rejected'])],
        carbonCopies: false,
        locale: 'ms',
    );

    $file = fillLetterWord($type, ['title' => 'Permit', 'amount' => '12.5', 'issuedOn' => '2026-03-01', 'status' => 'approved']);

    expect(array_slice(letterWordParagraphs($this->directory, $file), 3))->toBe(['Permit', '12.5', '1 Mac 2026', 'Approved']);
});

test('a line break in a lines field becomes a Word line break', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['${address}'])), fields: [Field::lines('address')], carbonCopies: false);

    $file = fillLetterWord($type, ['address' => "Line 1\nLine 2"]);

    expect(substr_count(letterWordXml($this->directory, $file), '<w:br/>'))->toBe(1)
        ->and(letterWordParagraphs($this->directory, $file)[3])->toBe('Line 1Line 2');
});

test('a yes/no field fills with yes or no in the language of the type locale', function (string $locale, bool $value, string $expected): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['${urgent}'])), fields: [Field::yesNo('urgent')], carbonCopies: false, locale: $locale);

    expect(letterWordParagraphs($this->directory, fillLetterWord($type, ['urgent' => $value]))[3])->toBe($expected);
})->with([
    'English yes' => ['en', true, 'Yes'],
    'English no' => ['en', false, 'No'],
    'Malay yes' => ['ms_MY', true, 'Ya'],
    'Malay no' => ['ms', false, 'Tidak'],
]);

test('an empty optional value fills with an empty string', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent(['a${title}b${issuedOn}c${urgent}d'])),
        fields: [Field::text('title')->optional(), Field::date('issuedOn')->optional(), Field::yesNo('urgent')->optional()],
        carbonCopies: false,
    );

    expect(letterWordParagraphs($this->directory, fillLetterWord($type))[3])->toBe('abcd');
});

test('extra fields fill their extra places', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent(['${title} ${extra.title}'])),
        fields: [Field::text('title')],
        extraFields: [Field::text('title')],
        carbonCopies: false,
    );

    expect(letterWordParagraphs($this->directory, fillLetterWord($type, ['title' => 'Data'], ['title' => 'Extra']))[3])->toBe('Data Extra');
});

test('HTML and a place in a value stay literal text', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent(['${title}', '${items}', '${items.item}', '${/items}'])),
        fields: [Field::text('title'), Field::list('items')],
        carbonCopies: false,
    );

    $file = fillLetterWord($type, ['title' => '<b>${date}</b> & ${referenceNumber}', 'items' => ['${title} <i>']]);

    expect(array_slice(letterWordParagraphs($this->directory, $file), 3))->toBe(['<b>${date}</b> & ${referenceNumber}', '${title} <i>']);
});

test('an image fills its place with the size in the place and leaves no temporary file', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['Crest ${crest:60:60}'])), fields: [Field::image('crest')], carbonCopies: false);
    $data = ['crest' => letterWordUpload('crest.png', File::get(base_path('tests/Fixtures/Files/pixel.png')))];
    $uuid = Str::freezeUuids();

    $file = fillLetterWord($type, $data);

    expect(letterWordXml($this->directory, $file))->toContain('<v:imagedata')->toContain('width:60px;height:60px')->not->toContain('${')
        ->and(storage_path('framework/word/'.$uuid))->not->toBeFile();
});

test('a WebP image is converted to PNG', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['${crest:40:40}'])), fields: [Field::image('crest')], carbonCopies: false);

    $file = fillLetterWord($type, ['crest' => letterWordUpload('crest.webp', letterWordWebp())]);

    $path = $this->directory.'/filled.docx';
    File::put($path, $file->content);
    $zip = new ZipArchive;
    $zip->open($path);

    $media = collect(range(0, $zip->numFiles - 1))->map(fn (int $index): string => (string) $zip->getNameIndex($index))->filter(fn (string $name): bool => str_starts_with($name, 'word/media/'));
    $zip->close();

    expect($media->values()->all())->toHaveCount(1)
        ->and($media->first())->toEndWith('.png');
});

test('a fill that fails after an image is written leaves no temporary file', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent(['${crest:60:60}', '${issuedOn}'])),
        fields: [Field::image('crest'), Field::date('issuedOn')],
        carbonCopies: false,
    );
    $data = LetterData::from(
        [Field::image('crest'), Field::text('issuedOn')],
        ['crest' => letterWordUpload('crest.png', File::get(base_path('tests/Fixtures/Files/pixel.png'))), 'issuedOn' => 'not a date'],
    );
    $uuid = Str::freezeUuids();

    expect(fn (): WordFile => FillLetterTemplate::make()->execute($type, $data, LetterData::from([], []), letterWordView()))
        ->toThrow(LogicException::class, 'issuedOn')
        ->and(storage_path('framework/word/'.$uuid))->not->toBeFile();
});

test('an empty optional image fills nothing', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['a${crest:60:60}b'])), fields: [Field::image('crest')->optional()], carbonCopies: false);

    $file = fillLetterWord($type);

    expect(letterWordParagraphs($this->directory, $file)[3])->toBe('ab')
        ->and(letterWordXml($this->directory, $file))->not->toContain('<v:imagedata');
});

test('a list repeats its block for each item and an empty list removes the block', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent(['${items}', '- ${items.item}', '${/items}', 'End'])),
        fields: [Field::list('items')->optional()],
        carbonCopies: false,
    );

    expect(array_slice(letterWordParagraphs($this->directory, fillLetterWord($type, ['items' => ['One', 'Two']])), 3))->toBe(['- One', '- Two', 'End'])
        ->and(array_slice(letterWordParagraphs($this->directory, fillLetterWord($type, ['items' => []])), 3))->toBe(['End']);
});

test('a group block is kept once with its children when filled and removed when absent', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent(['${works}', 'Contractor ${works.contractor}', 'Site ${works.site}', '${/works}', 'End'])),
        fields: [Field::group('works', 'Works', [Field::text('contractor'), Field::text('site')->optional()])],
        carbonCopies: false,
    );

    expect(array_slice(letterWordParagraphs($this->directory, fillLetterWord($type, ['works' => ['contractor' => 'Acme']])), 3))->toBe(['Contractor Acme', 'Site ', 'End'])
        ->and(array_slice(letterWordParagraphs($this->directory, fillLetterWord($type, ['works' => null])), 3))->toBe(['End']);
});

test('a group that holds a list and an image fills them inside the kept block', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent(['${works}', '${works.sites}', 'Site ${works.sites.item}', '${/works.sites}', '${works.logo:20:20}', '${/works}', 'End'])),
        fields: [Field::group('works', 'Works', [Field::list('sites'), Field::image('logo')->optional()])],
        carbonCopies: false,
    );

    $file = fillLetterWord($type, ['works' => ['sites' => ['North', 'South']]]);

    expect(array_slice(letterWordParagraphs($this->directory, $file), 3))->toBe(['Site North', 'Site South', '', 'End']);
});

test('a table repeats its row for each item and fills list and group columns', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent([[
            ['Name', 'Amount', 'Notes', 'Note'],
            ['${lines.name}', '${lines.amount}', '${lines.notes}', '${lines.detail.note}'],
        ]])),
        fields: [Field::table('lines', [Field::text('name'), Field::number('amount'), Field::list('notes')->optional(), Field::group('detail', 'Detail', [Field::text('note')])])],
        carbonCopies: false,
    );

    $file = fillLetterWord($type, ['lines' => [
        ['name' => 'Chair', 'amount' => 2, 'notes' => ['Red', 'Wood'], 'detail' => ['note' => 'Fragile']],
        ['name' => 'Lamp', 'amount' => 1, 'notes' => [], 'detail' => null],
    ]]);

    $xml = letterWordXml($this->directory, $file);

    expect(preg_match_all('/<w:tr[ >]/', $xml))->toBe(3)
        ->and(substr_count($xml, '<w:br/>'))->toBe(1)
        ->and(array_slice(letterWordParagraphs($this->directory, $file), 3))->toBe([
            'Name', 'Amount', 'Notes', 'Note',
            'Chair', '2', 'RedWood', 'Fragile',
            'Lamp', '1', '', '',
        ]);
});

test('HTML and a place in a table cell stay literal text', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent([[['${lines.name}']]])),
        fields: [Field::table('lines', [Field::text('name')])],
        carbonCopies: false,
    );

    $file = fillLetterWord($type, ['lines' => [['name' => '${date} <b>']]]);

    expect(letterWordParagraphs($this->directory, $file)[3])->toBe('${date} <b>');
});

test('an empty table removes its row and keeps the header row', function (): void {
    $type = new PermitWordLetter(
        path: makeLetterWordTemplate($this->directory, letterWordContent([[['Name'], ['${lines.name}']]])),
        fields: [Field::table('lines', [Field::text('name')])->optional()],
        carbonCopies: false,
    );

    $file = fillLetterWord($type, ['lines' => []]);

    expect(preg_match_all('/<w:tr[ >]/', letterWordXml($this->directory, $file)))->toBe(1)
        ->and(letterWordParagraphs($this->directory, $file))->toContain('Name');
});

test('a template that does not fit the type is refused before the fill', function (): void {
    $type = new PermitWordLetter(path: makeLetterWordTemplate($this->directory, letterWordContent(['${unknown}'])), carbonCopies: false);

    fillLetterWord($type);
})->throws(LogicException::class, 'permit-word: the Word template does not fit the letter type: the place ${unknown} is not a place of the letter type.');

test('an optional-place type fills a template that leaves out a text field, a list, a group, a table, and an image', function (): void {
    $type = new PermitTemplatesLetter(
        everyFieldPlace: false,
        path: makeLetterWordTemplate($this->directory, letterWordContent(['Body'])),
        fields: [
            Field::text('title'),
            Field::list('items'),
            Field::group('works', 'Works', [Field::text('contractor')]),
            Field::table('lines', [Field::text('name')]),
            Field::image('crest'),
        ],
        carbonCopies: false,
    );

    $file = fillLetterWord($type, [
        'title' => 'Permit',
        'items' => ['One'],
        'works' => ['contractor' => 'Acme'],
        'lines' => [['name' => 'Chair']],
        'crest' => letterWordUpload('crest.png', File::get(base_path('tests/Fixtures/Files/pixel.png'))),
    ]);

    expect(letterWordParagraphs($this->directory, $file))->toBe(['Ref REF/1', 'Date 1 March 2026', 'Signer Aminah', 'Body'])
        ->and(letterWordXml($this->directory, $file))->not->toContain('${')->not->toContain('<v:imagedata');
});

test('a table whose first column place is absent fills by the next column', function (): void {
    $type = new PermitTemplatesLetter(
        everyFieldPlace: false,
        path: makeLetterWordTemplate($this->directory, letterWordContent([[['Amount'], ['${lines.amount}']]])),
        fields: [Field::table('lines', [Field::text('name'), Field::number('amount')])],
        carbonCopies: false,
    );

    $file = fillLetterWord($type, ['lines' => [['name' => 'Chair', 'amount' => 2], ['name' => 'Lamp', 'amount' => 1]]]);

    expect(preg_match_all('/<w:tr[ >]/', letterWordXml($this->directory, $file)))->toBe(3)
        ->and(array_slice(letterWordParagraphs($this->directory, $file), 3))->toBe(['Amount', '2', '1']);
});

test('a template that templates() does not list is refused', function (): void {
    $path = makeLetterWordTemplate($this->directory, letterWordContent());
    $type = new PermitTemplatesLetter(templatePaths: [$this->directory.'/other.docx'], path: $path, carbonCopies: false);

    fillLetterWord($type);
})->throws(LogicException::class, 'permit-word: templateFor() gives the Word template [');
