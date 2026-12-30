<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Enums\SignerRequirement;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\Shared\Letter\Support\LetterPlaces;
use Tests\Fixtures\Support\PermitTemplatesLetter;
use Tests\Fixtures\Support\PermitWordLetter;

beforeEach(function (): void {
    config()->set('system.letters.types', ['permit-word' => PermitWordLetter::class]);
});

/**
 * @return list<string>
 */
function letterPlacesBase(string ...$places): array
{
    return ['referenceNumber', 'date', 'signerName', ...$places];
}

/**
 * @return list<string>
 */
function letterPlacesCarbonCopies(): array
{
    return ['carbonCopy', 'carbonCopy.name', '/carbonCopy'];
}

test('an empty template misses exactly the main reserved places', function (): void {
    expect(fn () => LetterPlaces::check(new PermitWordLetter, []))->toThrow(
        LogicException::class,
        'permit-word: the Word template does not fit the letter type: '
        .'the place ${referenceNumber} is missing; the place ${date} is missing; the place ${signerName} is missing; '
        .'the place ${carbonCopy} is missing; the place ${/carbonCopy} is missing; the place ${carbonCopy.name} is missing.',
    );
});

test('a template with the required reserved places fits', function (): void {
    LetterPlaces::check(new PermitWordLetter, letterPlacesBase(...letterPlacesCarbonCopies()));
})->throwsNoExceptions();

test('a template with every optional reserved place fits', function (): void {
    LetterPlaces::check(new PermitWordLetter, [
        ...letterPlacesBase('signerPosition', 'carbonCopies', '/carbonCopies'),
        ...letterPlacesCarbonCopies(),
        'computerSigned', '/computerSigned', 'handSigned', '/handSigned',
    ]);
})->throwsNoExceptions();

test('a missing reference number, date, or signer name place fails', function (string $place): void {
    $places = collect(letterPlacesBase(...letterPlacesCarbonCopies()))->reject(fn (string $name): bool => $name === $place)->values()->all();

    LetterPlaces::check(new PermitWordLetter, $places);
})->with(['referenceNumber', 'date', 'signerName'])->throws(LogicException::class, 'is missing');

test('the signer name place is optional when the signer is hidden', function (): void {
    $type = new PermitWordLetter(signer: SignerRequirement::Hidden, carbonCopies: false);

    LetterPlaces::check($type, ['referenceNumber', 'date']);
    LetterPlaces::check($type, ['referenceNumber', 'date', 'signerName']);
})->throwsNoExceptions();

test('the carbon copy places are required when the type offers carbon copies', function (): void {
    LetterPlaces::check(new PermitWordLetter, letterPlacesBase());
})->throws(LogicException::class, 'the place ${carbonCopy.name} is missing');

test('the carbon copy places are not places of a type without carbon copies', function (): void {
    $type = new PermitWordLetter(carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase());

    expect(fn () => LetterPlaces::check($type, letterPlacesBase('carbonCopies', '/carbonCopies')))
        ->toThrow(LogicException::class, 'the place ${carbonCopies} is not a place of the letter type; the place ${/carbonCopies} is not a place of the letter type');

    LetterPlaces::check($type, letterPlacesBase(...letterPlacesCarbonCopies()));
})->throws(LogicException::class, 'the place ${carbonCopy} is not a place of the letter type');

test('the computer-signed and hand-signed blocks are optional when the type does not offer computer signing', function (): void {
    $type = new PermitWordLetter(carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase());
    LetterPlaces::check($type, letterPlacesBase('computerSigned', '/computerSigned', 'handSigned', '/handSigned'));
})->throwsNoExceptions();

test('the computer-signed and hand-signed blocks are required when the type offers computer signing', function (): void {
    $type = new PermitWordLetter(carbonCopies: false, computerSigned: true);

    LetterPlaces::check($type, letterPlacesBase('computerSigned', '/computerSigned', 'handSigned', '/handSigned'));

    expect(fn () => LetterPlaces::check($type, letterPlacesBase()))->toThrow(LogicException::class, 'the place ${computerSigned} is missing; the place ${/computerSigned} is missing; the place ${handSigned} is missing; the place ${/handSigned} is missing');
});

test('a place the kit does not fill fails', function (): void {
    LetterPlaces::check(new PermitWordLetter(carbonCopies: false), letterPlacesBase('unknown'));
})->throws(LogicException::class, 'the place ${unknown} is not a place of the letter type');

test('an optional block start without its end fails', function (): void {
    LetterPlaces::check(new PermitWordLetter(carbonCopies: false), letterPlacesBase('computerSigned'));
})->throws(LogicException::class, 'the block ${computerSigned} has no end ${/computerSigned}');

test('an optional block end without its start fails', function (): void {
    LetterPlaces::check(new PermitWordLetter, letterPlacesBase('/carbonCopies', ...letterPlacesCarbonCopies()));
})->throws(LogicException::class, 'the block end ${/carbonCopies} has no start ${carbonCopies}');

test('a field block start without its end fails', function (): void {
    $type = new PermitWordLetter(fields: [Field::list('items')], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase('items', 'items.item'));
})->throws(LogicException::class, 'permit-word: the Word template does not fit the letter type: the place ${/items} is missing.');

test('a field block end without its start fails', function (): void {
    $type = new PermitWordLetter(fields: [Field::list('items')], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase('items.item', '/items'));
})->throws(LogicException::class, 'permit-word: the Word template does not fit the letter type: the place ${items} is missing.');

test('a block end before its start fails', function (): void {
    $type = new PermitWordLetter(fields: [Field::list('items')], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase('/items', 'items.item', 'items'));
})->throws(LogicException::class, 'the block end ${/items} comes before its start ${items}');

test('a block start that appears twice fails', function (): void {
    LetterPlaces::check(new PermitWordLetter(carbonCopies: false), letterPlacesBase('computerSigned', 'computerSigned', '/computerSigned'));
})->throws(LogicException::class, 'the block marker ${computerSigned} appears more than once');

test('a block end that appears twice fails', function (): void {
    $type = new PermitWordLetter(fields: [Field::list('items')], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase('items', 'items.item', '/items', '/items'));
})->throws(LogicException::class, 'the block marker ${/items} appears more than once');

test('a group child place outside its group block fails', function (): void {
    $type = new PermitWordLetter(fields: [Field::group('works', 'Works', [Field::text('contractor'), Field::list('sites')])], carbonCopies: false);

    expect(fn () => LetterPlaces::check($type, letterPlacesBase('works', 'works.sites', 'works.sites.item', '/works.sites', '/works', 'works.contractor')))
        ->toThrow(LogicException::class, 'the place ${works.contractor} is outside its block ${works}');

    LetterPlaces::check($type, letterPlacesBase('works', 'works.contractor', 'works.sites', 'works.sites.item', '/works', '/works.sites'));
})->throws(LogicException::class, 'the place ${/works.sites} is outside its block ${works}');

test('a carbon copy name outside the carbon copy block fails', function (): void {
    LetterPlaces::check(new PermitWordLetter, letterPlacesBase('carbonCopy.name', 'carbonCopy', '/carbonCopy'));
})->throws(LogicException::class, 'the place ${carbonCopy.name} is outside its block ${carbonCopy}');

test('a list item outside its list block fails', function (): void {
    $type = new PermitWordLetter(fields: [Field::list('items')], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase('items', '/items', 'items.item'));
})->throws(LogicException::class, 'the place ${items.item} is outside its block ${items}');

test('a child place inside its block may appear more than once', function (): void {
    $type = new PermitWordLetter(fields: [Field::list('items')], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase('items', 'items.item', 'items.item', '/items'));
})->throwsNoExceptions();

test('each field maps to its places and every field place is required', function (): void {
    $type = new PermitWordLetter(
        fields: [
            Field::text('title'),
            Field::lines('address')->optional(),
            Field::number('amount'),
            Field::date('issuedOn'),
            Field::choice('status', ['a' => 'Approved']),
            Field::yesNo('urgent'),
            Field::image('crest')->optional(),
            Field::list('items'),
            Field::group('works', 'Works', [Field::text('contractor'), Field::list('sites')]),
            Field::table('lines', [Field::text('name'), Field::list('notes'), Field::group('detail', 'Detail', [Field::text('note')])]),
        ],
        extraFields: [Field::text('remark')->optional()],
        carbonCopies: false,
    );

    $fieldPlaces = [
        'title', 'address', 'amount', 'issuedOn', 'status', 'urgent', 'crest',
        'items', '/items', 'items.item',
        'works', '/works', 'works.contractor', 'works.sites', '/works.sites', 'works.sites.item',
        'lines.name', 'lines.notes', 'lines.detail.note',
        'extra.remark',
    ];

    $missing = collect(letterPlacesBase(...$fieldPlaces))
        ->map(fn (string $place): string => "the place \${{$place}} is missing")
        ->implode('; ');

    expect(fn () => LetterPlaces::check($type, []))
        ->toThrow(LogicException::class, "permit-word: the Word template does not fit the letter type: {$missing}.");

    LetterPlaces::check($type, letterPlacesBase(
        'title', 'address', 'amount', 'issuedOn', 'status', 'urgent', 'crest',
        'items', 'items.item', '/items',
        'works', 'works.contractor', 'works.sites', 'works.sites.item', '/works.sites', '/works',
        'lines.name', 'lines.notes', 'lines.detail.note',
        'extra.remark',
    ));
});

test('a template with every field place fits, with an image size in the image place', function (): void {
    $type = new PermitWordLetter(
        fields: [Field::text('title'), Field::image('crest')->optional(), Field::group('works', 'Works', [Field::image('logo')])],
        carbonCopies: false,
    );

    LetterPlaces::check($type, letterPlacesBase('title', 'crest:60:60', 'works', 'works.logo:30:30', '/works'));
    LetterPlaces::check($type, letterPlacesBase('title', 'crest', 'works', 'works.logo', '/works'));
})->throwsNoExceptions();

test('a size on a place that is not an image fails', function (): void {
    LetterPlaces::check(new PermitWordLetter(fields: [Field::text('title')], carbonCopies: false), letterPlacesBase('title:60:60'));
})->throws(LogicException::class, 'the place ${title:60:60} is not a place of the letter type');

test('a missing place of an optional field fails', function (): void {
    LetterPlaces::check(new PermitWordLetter(fields: [Field::text('title')->optional()], carbonCopies: false), letterPlacesBase());
})->throws(LogicException::class, 'the place ${title} is missing');

test('a missing table column place fails', function (): void {
    $type = new PermitWordLetter(fields: [Field::table('lines', [Field::text('name'), Field::number('amount')])], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase('lines.name'));
})->throws(LogicException::class, 'the place ${lines.amount} is missing');

test('a missing extra field place fails', function (): void {
    LetterPlaces::check(new PermitWordLetter(extraFields: [Field::text('remark')], carbonCopies: false), letterPlacesBase());
})->throws(LogicException::class, 'the place ${extra.remark} is missing');

test('a field with a reserved name is refused', function (string $name, bool $extra): void {
    $fields = [Field::text($name)];
    $type = $extra
        ? new PermitWordLetter(extraFields: $fields, carbonCopies: false)
        : new PermitWordLetter(fields: $fields, carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase($extra ? "extra.{$name}" : $name));
})->with([
    'date' => ['date', false],
    'reference number' => ['referenceNumber', false],
    'carbon copy' => ['carbonCopy', false],
    'hand signed' => ['handSigned', false],
    'extra' => ['extra', false],
    'extra field named date' => ['date', true],
    'extra field named extra' => ['extra', true],
])->throws(LogicException::class, 'is reserved');

test('a table column that is a table is refused', function (): void {
    $type = new PermitWordLetter(
        fields: [Field::table('lines', [Field::text('name'), Field::group('detail', 'Detail', [Field::table('parts', [Field::text('part')])])])],
        carbonCopies: false,
    );

    LetterPlaces::check($type, letterPlacesBase('lines.name'));
})->throws(LogicException::class, 'the table column [lines.detail.parts] is a table, and a table in a table has no place');

test('the check names the type key and every problem', function (): void {
    $type = new PermitWordLetter(fields: [Field::text('title')]);

    expect(fn () => LetterPlaces::check($type, ['referenceNumber', 'unknown', 'computerSigned']))->toThrow(
        LogicException::class,
        'permit-word: the Word template does not fit the letter type: '
        .'the place ${unknown} is not a place of the letter type; '
        .'the place ${date} is missing; the place ${signerName} is missing; the place ${carbonCopy} is missing; '
        .'the place ${/carbonCopy} is missing; the place ${carbonCopy.name} is missing; the place ${title} is missing; '
        .'the block ${computerSigned} has no end ${/computerSigned}.',
    );
});

/**
 * @return list<Field>
 */
function letterPlacesOptionalFields(): array
{
    return [
        Field::text('title'),
        Field::image('crest')->optional(),
        Field::list('items'),
        Field::group('works', 'Works', [
            Field::text('contractor'),
            Field::image('logo')->optional(),
            Field::group('site', 'Site', [Field::text('name')]),
            Field::table('lines', [Field::text('name')]),
        ]),
        Field::table('rows', [Field::text('name'), Field::number('amount')]),
    ];
}

function letterPlacesOptionalType(bool $carbonCopies = false): PermitTemplatesLetter
{
    return new PermitTemplatesLetter(everyFieldPlace: false, fields: letterPlacesOptionalFields(), carbonCopies: $carbonCopies);
}

test('a type that does not require every field place fits a template without field places', function (): void {
    LetterPlaces::check(letterPlacesOptionalType(), letterPlacesBase());
    LetterPlaces::check(letterPlacesOptionalType(), letterPlacesBase('title', 'crest:60:60', 'works', 'works.logo:20:20', 'works.lines.name', '/works', 'rows.amount'));
})->throwsNoExceptions();

test('a missing reserved place fails when field places are optional', function (string $place): void {
    $places = collect(letterPlacesBase())->reject(fn (string $name): bool => $name === $place)->values()->all();

    LetterPlaces::check(letterPlacesOptionalType(), $places);
})->with(['referenceNumber', 'date', 'signerName'])->throws(LogicException::class, 'is missing');

test('the carbon copy block stays required when field places are optional', function (): void {
    LetterPlaces::check(letterPlacesOptionalType(carbonCopies: true), letterPlacesBase('carbonCopy.name'));
})->throws(LogicException::class, 'permit-word: the Word template does not fit the letter type: the place ${carbonCopy} is missing; the place ${/carbonCopy} is missing.');

test('an unknown place fails when field places are optional', function (): void {
    LetterPlaces::check(letterPlacesOptionalType(), letterPlacesBase('unknown'));
})->throws(LogicException::class, 'the place ${unknown} is not a place of the letter type');

test('a child place without its block fails when field places are optional', function (array $places, string $problem): void {
    expect(fn () => LetterPlaces::check(letterPlacesOptionalType(), letterPlacesBase(...$places)))
        ->toThrow(LogicException::class, "permit-word: the Word template does not fit the letter type: {$problem}.");
})->with([
    'group child' => [['works.contractor'], 'the place ${works.contractor} has no block ${works} around it'],
    'list item' => [['items.item'], 'the place ${items.item} has no block ${items} around it'],
    'image in a group' => [['works.logo:20:20'], 'the place ${works.logo} has no block ${works} around it'],
    'table column in a group' => [['works.lines.name'], 'the place ${works.lines.name} has no block ${works} around it'],
    'nested group child' => [['works', 'works.site.name', '/works'], 'the place ${works.site.name} has no block ${works.site} around it'],
    'nested group without its outer block' => [['works.site', 'works.site.name', '/works.site'], 'the place ${works.site} has no block ${works} around it; the place ${works.site.name} has no block ${works} around it; the place ${/works.site} has no block ${works} around it'],
]);

test('a block start without its end fails when field places are optional', function (): void {
    LetterPlaces::check(letterPlacesOptionalType(), letterPlacesBase('items', 'items.item'));
})->throws(LogicException::class, 'permit-word: the Word template does not fit the letter type: the block ${items} has no end ${/items}; the place ${items.item} has no block ${items} around it.');

test('a block end before its start fails when field places are optional', function (): void {
    LetterPlaces::check(letterPlacesOptionalType(), letterPlacesBase('/items', 'items.item', 'items'));
})->throws(LogicException::class, 'the block end ${/items} comes before its start ${items}');

test('a problem names the template file when the type has several templates', function (): void {
    $type = new PermitTemplatesLetter(templatePaths: ['/letters/first.docx', '/letters/second.docx'], path: '/letters/first.docx', fields: [Field::text('title')], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase(), '/letters/second.docx');
})->throws(LogicException::class, 'permit-word: the Word template [second.docx] does not fit the letter type: the place ${title} is missing.');

test('the templates of an optional-place type together hold every field place', function (): void {
    $type = new PermitTemplatesLetter(everyFieldPlace: false, fields: [Field::text('title'), Field::image('crest'), Field::list('items')], carbonCopies: false);

    LetterPlaces::checkCoverage($type, [
        letterPlacesBase('title', 'crest:60:60'),
        letterPlacesBase('items', 'items.item', '/items'),
    ]);
})->throwsNoExceptions();

test('a field place that no template holds fails', function (): void {
    $type = new PermitTemplatesLetter(everyFieldPlace: false, fields: [Field::text('title'), Field::list('items'), Field::table('rows', [Field::text('name')])], carbonCopies: false);

    LetterPlaces::checkCoverage($type, [letterPlacesBase('title'), letterPlacesBase('items', '/items')]);
})->throws(LogicException::class, 'permit-word: the Word templates do not hold every field place of the letter type: the place ${items.item} is in no template; the place ${rows.name} is in no template.');

test('a list block without its item place fails when field places are optional', function (): void {
    LetterPlaces::check(letterPlacesOptionalType(), letterPlacesBase('items', '/items'));
})->throws(LogicException::class, 'permit-word: the Word template does not fit the letter type: the list block ${items} has no item place ${items.item}.');

test('a group block with only fixed text fits when field places are optional', function (): void {
    LetterPlaces::check(letterPlacesOptionalType(), letterPlacesBase('works', '/works'));
})->throwsNoExceptions();

test('a list block without its item place fails in a type that requires every field place', function (): void {
    $type = new PermitWordLetter(fields: [Field::list('items')], carbonCopies: false);

    LetterPlaces::check($type, letterPlacesBase('items', '/items'));
})->throws(LogicException::class, 'permit-word: the Word template does not fit the letter type: the place ${items.item} is missing.');
