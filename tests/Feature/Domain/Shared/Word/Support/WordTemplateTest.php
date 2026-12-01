<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Support\WordFile;
use App\Domain\Shared\Word\Support\RawXml;
use App\Domain\Shared\Word\Support\WordTemplate;
use App\Domain\Shared\Word\Support\WordTemplateProcessor;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;

beforeEach(function (): void {
    $this->directory = storage_path('framework/testing/'.str()->uuid7());
    File::ensureDirectoryExists($this->directory);
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

function makeWordTemplate(string $directory, Closure $build): string
{
    $phpWord = new PhpWord;
    $build($phpWord->addSection());

    $path = $directory.'/'.str()->uuid7().'.docx';
    IOFactory::createWriter($phpWord, 'Word2007')->save($path);

    return $path;
}

function openWordTemplate(string $directory, string ...$paragraphs): WordTemplate
{
    return WordTemplate::open(makeWordTemplate($directory, function (Section $section) use ($paragraphs): void {
        collect($paragraphs)->each(fn (string $paragraph) => $section->addText($paragraph));
    }));
}

function wordDocumentXml(string $directory, WordFile $file): string
{
    $path = $directory.'/'.str()->uuid7().'.docx';
    File::put($path, $file->content);

    $zip = new ZipArchive;
    $zip->open($path);

    $xml = $zip->getFromName('word/document.xml');
    $zip->close();

    return (string) $xml;
}

function wordDocumentText(string $directory, WordFile $file): string
{
    $document = new DOMDocument;

    expect($document->loadXML(wordDocumentXml($directory, $file)))->toBeTrue();

    return (string) $document->documentElement?->textContent;
}

function wordTemplateTempFile(WordTemplate $template): string
{
    return (fn (): string => $this->processor->getTempDocumentFilename())->call($template);
}

test('a value fills its place', function (): void {
    $file = openWordTemplate($this->directory, 'Dear ${name},')
        ->values(['name' => 'Aminah'])
        ->fill('Permit 7');

    expect($file->name)->toBe('permit-7.docx')
        ->and(wordDocumentText($this->directory, $file))->toContain('Dear Aminah,');
});

test('a document without a name gets the fallback name', function (): void {
    expect(openWordTemplate($this->directory, 'Plain')->fill('')->name)->toBe('document.docx');
});

test('numbers and stringable values fill places', function (): void {
    $file = openWordTemplate($this->directory, '${count} ${price} ${title}')
        ->values(['count' => 3, 'price' => 1.5, 'title' => str('Permit')])
        ->fill('permit');

    expect(wordDocumentText($this->directory, $file))->toContain('3 1.5 Permit');
});

test('XML characters in a value print as text and the document stays valid XML', function (): void {
    $file = openWordTemplate($this->directory, '${name}')
        ->values(['name' => '<w:b/> & "Tan" \'s'])
        ->fill('permit');

    expect(wordDocumentText($this->directory, $file))->toContain('<w:b/> & "Tan" \'s');
});

test('a line break in a value becomes a Word line break', function (): void {
    $file = openWordTemplate($this->directory, '${address}')
        ->values(['address' => "Line 1\nLine 2\r\nLine 3"])
        ->fill('permit');

    $xml = wordDocumentXml($this->directory, $file);

    expect(substr_count($xml, '<w:br/>'))->toBe(2)
        ->and(wordDocumentText($this->directory, $file))->toContain('Line 1Line 2Line 3');
});

test('a value cannot form a new place for a later value', function (): void {
    $file = openWordTemplate($this->directory, '${first} ${second}', '$${third}')
        ->values(['first' => '${second}', 'third' => '{second}', 'second' => 'filled'])
        ->fill('permit');

    expect(wordDocumentText($this->directory, $file))->toBe('${second} filled${second}');
});

test('a dollar sign in a value cannot form a new place for a later value', function (): void {
    $file = openWordTemplate($this->directory, '${first}{second}')
        ->values(['first' => '$', 'second' => 'filled'])
        ->fill('permit');

    expect(wordDocumentText($this->directory, $file))->toBe('${second}');
});

test('a control character in a value does not break the document', function (): void {
    $file = openWordTemplate($this->directory, '${name}')
        ->values(['name' => "Ami\x01\x0Bnah\u{FFFE}"])
        ->fill('permit');

    expect(wordDocumentText($this->directory, $file))->toContain('Aminah');
});

test('invalid UTF-8 in a value does not break the document', function (): void {
    $file = openWordTemplate($this->directory, '${name}')
        ->values(['name' => "Ami\xC3nah"])
        ->fill('permit');

    expect(wordDocumentText($this->directory, $file))->toContain("Ami\u{FFFD}nah");
});

test('a raw value inserts Word XML', function (): void {
    $file = openWordTemplate($this->directory, '${name}')
        ->values(['name' => new RawXml('</w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>Bold')])
        ->fill('permit');

    expect(wordDocumentXml($this->directory, $file))->toContain('<w:b/></w:rPr><w:t>Bold')
        ->and(wordDocumentText($this->directory, $file))->toContain('Bold');
});

test('a raw value with a line break is refused', function (string $break): void {
    openWordTemplate($this->directory, '${name}')->values(['name' => new RawXml("<w:t>a{$break}b</w:t>")]);
})->with(['line feed' => "\n", 'carriage return' => "\r"])->throws(InvalidArgumentException::class);

test('a date is refused', function (): void {
    openWordTemplate($this->directory, '${date}')->values(['date' => Date::now()]);
})->throws(InvalidArgumentException::class, 'format');

test('a value that is not text or a number is refused', function (mixed $value): void {
    openWordTemplate($this->directory, '${name}')->values(['name' => $value]);
})->with([
    'bool' => [true],
    'array' => [['a']],
    'object' => [new stdClass],
    'immutable date' => [new DateTimeImmutable],
])->throws(InvalidArgumentException::class);

test('a number that is not finite is refused', function (float $value): void {
    openWordTemplate($this->directory, '${name}')->values(['name' => $value]);
})->with([
    'not a number' => [NAN],
    'infinity' => [INF],
    'negative infinity' => [-INF],
])->throws(InvalidArgumentException::class, 'finite');

test('null and an empty string fill a place', function (): void {
    $file = openWordTemplate($this->directory, 'a${first}b${second}c')
        ->values(['first' => null, 'second' => ''])
        ->fill('permit');

    expect(wordDocumentText($this->directory, $file))->toContain('abc');
});

function makeRowTemplate(string $directory): WordTemplate
{
    return WordTemplate::open(makeWordTemplate($directory, function (Section $section): void {
        $table = $section->addTable();
        $table->addRow();
        $table->addCell()->addText('Item');
        $table->addCell()->addText('Quantity');
        $table->addRow();
        $table->addCell()->addText('${item}');
        $table->addCell()->addText('${quantity}');
    }));
}

test('rows copy a table row and fill each copy', function (): void {
    $file = makeRowTemplate($this->directory)
        ->rows('item', [
            ['item' => 'Chair & table', 'quantity' => 2],
            ['item' => "Lamp\nwhite", 'quantity' => '${quantity}'],
        ])
        ->fill('order');

    $xml = wordDocumentXml($this->directory, $file);

    expect(preg_match_all('/<w:tr[ >]/', $xml))->toBe(3)
        ->and(substr_count($xml, '<w:br/>'))->toBe(1)
        ->and(wordDocumentText($this->directory, $file))->toContain('Chair & table2')->toContain('Lampwhite${quantity}');
});

test('rows accept a list with other keys', function (): void {
    $file = makeRowTemplate($this->directory)
        ->rows('item', [5 => ['item' => 'Chair', 'quantity' => 1]])
        ->fill('order');

    expect(wordDocumentText($this->directory, $file))->toContain('Chair1');
});

test('an empty row list removes the row', function (): void {
    $file = makeRowTemplate($this->directory)->rows('item', [])->fill('order');

    expect(preg_match_all('/<w:tr[ >]/', wordDocumentXml($this->directory, $file)))->toBe(1);
});

test('a date in a row is refused', function (): void {
    makeRowTemplate($this->directory)->rows('item', [['item' => Date::now(), 'quantity' => 1]]);
})->throws(InvalidArgumentException::class);

test('blocks copy a block and fill each copy with escaped values and line breaks', function (): void {
    $file = openWordTemplate($this->directory, 'Start', '${note}', 'Note: ${text}', '${/note}', 'End')
        ->blocks('note', [
            ['text' => '<b> & ${text}'],
            ['text' => "First\nSecond"],
        ])
        ->fill('permit');

    $xml = wordDocumentXml($this->directory, $file);

    expect(substr_count($xml, '<w:br/>'))->toBe(1)
        ->and(wordDocumentText($this->directory, $file))->toBe('StartNote: <b> & ${text}Note: FirstSecondEnd');
});

test('an empty block list removes the block', function (): void {
    $file = openWordTemplate($this->directory, 'Start', '${note}', 'Note: ${text}', '${/note}', 'End')
        ->blocks('note', [])
        ->fill('permit');

    expect(wordDocumentText($this->directory, $file))->toBe('StartEnd');
});

test('a bool in a block is refused', function (): void {
    openWordTemplate($this->directory, '${note}', '${text}', '${/note}')->blocks('note', [['text' => true]]);
})->throws(InvalidArgumentException::class);

test('an image fills its place', function (): void {
    $file = openWordTemplate($this->directory, 'Crest ${crest:60:60}', 'Photo ${photo}')
        ->image('crest', base_path('tests/Fixtures/Files/pixel.png'))
        ->image('photo', base_path('tests/Fixtures/../Fixtures/Files/pixel.png'), 40, 40)
        ->fill('permit');

    $xml = wordDocumentXml($this->directory, $file);

    expect(substr_count($xml, '<v:imagedata'))->toBe(2)
        ->and($xml)->toContain('width:60px;height:60px')->toContain('width:40px;height:40px')
        ->not->toContain('${');
});

test('an image path that is not a local file is refused', function (string $path): void {
    openWordTemplate($this->directory, '${crest}')->image('crest', $path);
})->with([
    'url' => ['https://example.com/pixel.png'],
    'stream wrapper' => ['file://'.__FILE__],
    'data wrapper' => ['data://image/png;base64,iVBORw0KGgo='],
    'missing file' => [__DIR__.'/missing.png'],
    'directory' => [__DIR__],
])->throws(InvalidArgumentException::class);

test('an image size of zero or below is refused', function (int $width, int $height): void {
    openWordTemplate($this->directory, '${crest}')->image('crest', base_path('tests/Fixtures/Files/pixel.png'), $width, $height);
})->with([
    'zero width' => [0, 40],
    'negative width' => [-1, 40],
    'zero height' => [40, 0],
    'negative height' => [40, -1],
])->throws(InvalidArgumentException::class, 'above zero');

test('places lists every place in document order with its image size and block ends', function (): void {
    $template = openWordTemplate($this->directory, '${name} ${name}', '${crest:60:60}', '${note}', '${text}', '${/note}');

    expect($template->places())->toBe(['name', 'name', 'crest:60:60', 'note', 'text', '/note']);
});

test('an unfilled place throws and names it', function (): void {
    openWordTemplate($this->directory, '${name} ${number}')->values(['name' => 'Aminah'])->fill('permit');
})->throws(LogicException::class, 'number');

test('an unfilled block throws', function (): void {
    openWordTemplate($this->directory, '${note}', 'Note', '${/note}')->fill('permit');
})->throws(LogicException::class, 'note');

test('an unfilled image place throws', function (): void {
    openWordTemplate($this->directory, '${crest:60:60}')->fill('permit');
})->throws(LogicException::class, 'crest:60:60');

test('a missing template file is refused', function (string $path): void {
    WordTemplate::open($path);
})->with([
    'missing file' => [__DIR__.'/missing.docx'],
    'directory' => [__DIR__],
])->throws(InvalidArgumentException::class);

test('a template whose main part has another name opens and fills', function (): void {
    $path = makeWordTemplate($this->directory, fn (Section $section) => $section->addText('Dear ${name},'));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->renameName('word/document.xml', 'word/document2.xml');
    $zip->renameName('word/_rels/document.xml.rels', 'word/_rels/document2.xml.rels');
    $zip->addFromString('[Content_Types].xml', str_replace('/word/document.xml', '/word/document2.xml', (string) $zip->getFromName('[Content_Types].xml')));
    $zip->addFromString('_rels/.rels', str_replace('"word/document.xml"', '"word/document2.xml"', (string) $zip->getFromName('_rels/.rels')));
    $zip->close();

    $file = WordTemplate::open($path)->values(['name' => 'Aminah'])->fill('permit');

    $filled = $this->directory.'/filled.docx';
    File::put($filled, $file->content);

    $zip->open($filled);
    $xml = (string) $zip->getFromName('word/document2.xml');
    $zip->close();

    expect($xml)->toContain('Dear Aminah,');
});

test('a template that is not a Word file is refused, is kept, and leaves no temporary file', function (string $contents): void {
    $template = $this->directory.'/template.docx';
    File::put($template, $contents);

    $temporary = $this->directory.'/temporary';
    File::ensureDirectoryExists($temporary);
    Settings::setTempDir($temporary);

    try {
        expect(fn (): WordTemplate => WordTemplate::open($template))->toThrow(InvalidArgumentException::class, 'Word file')
            ->and($template)->toBeFile()
            ->and(File::files($temporary))->toBeEmpty();
    } finally {
        Settings::setTempDir('');
    }
})->with([
    'garbage' => 'not a zip',
    'empty file' => '',
    'zip without a document' => function (): string {
        $path = $this->directory.'/other.zip';

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('word/styles.xml', '<styles/>');
        $zip->close();

        return File::get($path);
    },
    'content types that name a missing main part' => function (): string {
        $path = makeWordTemplate($this->directory, fn (Section $section) => $section->addText('Plain'));

        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('[Content_Types].xml', str_replace('/word/document.xml', '/word/document2.xml', (string) $zip->getFromName('[Content_Types].xml')));
        $zip->close();

        return File::get($path);
    },
]);

test('a processor that cannot copy the template leaves no temporary file', function (): void {
    $temporary = $this->directory.'/temporary';
    File::ensureDirectoryExists($temporary);
    Settings::setTempDir($temporary);

    try {
        expect(fn (): WordTemplateProcessor => new WordTemplateProcessor($this->directory.'/missing.docx'))->toThrow(ErrorException::class)
            ->and(File::files($temporary))->toBeEmpty();
    } finally {
        Settings::setTempDir('');
    }
});

test('a template cannot open while PhpWord escapes output', function (): void {
    Settings::setOutputEscapingEnabled(true);

    try {
        expect(fn (): WordTemplate => openWordTemplate($this->directory, 'Plain'))->toThrow(LogicException::class, 'twice');
    } finally {
        Settings::setOutputEscapingEnabled(false);
    }
});

test('the temporary file is gone after a fill', function (): void {
    $template = openWordTemplate($this->directory, '${name}')->values(['name' => 'Aminah']);
    $path = wordTemplateTempFile($template);

    expect($path)->toBeFile();

    $template->fill('permit');

    expect($path)->not->toBeFile();
});

test('the temporary file is gone after a fill with unfilled places', function (): void {
    $template = openWordTemplate($this->directory, '${name} ${crest}')->image('crest', base_path('tests/Fixtures/Files/pixel.png'));
    $path = wordTemplateTempFile($template);

    expect(fn (): WordFile => $template->fill('permit'))->toThrow(LogicException::class)
        ->and($path)->not->toBeFile();
});

test('a second fill throws', function (): void {
    $template = openWordTemplate($this->directory, 'Plain');
    $template->fill('permit');

    $template->fill('permit');
})->throws(LogicException::class, 'already');

test('a template that refuses a value leaves no temporary file', function (): void {
    $template = openWordTemplate($this->directory, '${name}');
    $path = wordTemplateTempFile($template);

    expect(fn (): WordTemplate => $template->values(['name' => true]))->toThrow(InvalidArgumentException::class);

    unset($template);

    expect($path)->not->toBeFile();
});

test('a template with an image that is never filled leaves no temporary file once released', function (): void {
    $template = openWordTemplate($this->directory, '${crest}')->image('crest', base_path('tests/Fixtures/Files/pixel.png'));
    $path = wordTemplateTempFile($template);

    expect($path)->toBeFile();

    unset($template);

    expect($path)->not->toBeFile();
});

test('a template that is never filled leaves no temporary file once released', function (): void {
    $template = openWordTemplate($this->directory, '${name}');
    $path = wordTemplateTempFile($template);

    expect($path)->toBeFile();

    unset($template);

    expect($path)->not->toBeFile();
});
