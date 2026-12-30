<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Enums\FieldType;
use App\Domain\Shared\Letter\Support\Field;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Tests\Fixtures\Models\Crest;

beforeEach(function (): void {
    Schema::create('fixture_crests', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
        $table->softDeletes();
    });

    Relation::morphMap(['crest' => Crest::class]);
    Storage::fake('media');
});

function crestWithImage(string $name = 'Crest'): string
{
    $crest = Crest::query()->create(['name' => $name]);

    return $crest->addMedia(base_path('tests/Fixtures/Files/pixel.png'))->preservingOriginal()->toMediaCollection()->uuid;
}

/**
 * @return Field[]
 */
function groupFields(): array
{
    return [
        Field::group('minorWorks', 'Minor works', [
            Field::list('works'),
            Field::text('contractor'),
        ]),
    ];
}

it('declares a field with a name, a type and children', function (): void {
    $table = Field::table('items', [Field::text('description'), Field::number('quantity')->optional()]);

    expect($table->name)->toBe('items')
        ->and($table->type)->toBe(FieldType::Table)
        ->and($table->children)->toHaveCount(2)
        ->and($table->isOptional)->toBeFalse()
        ->and($table->children[1]->isOptional)->toBeTrue();
});

it('chains optional and label without changing the original field', function (): void {
    $field = Field::text('title');
    $changed = $field->optional()->label('Title');

    expect($field->isOptional)->toBeFalse()
        ->and($changed->isOptional)->toBeTrue()
        ->and($changed->label)->toBe('Title');
});

it('keeps the description through optional and label in any order', function (Field $field): void {
    expect($field->description)->toBe('As on the MyKad.')
        ->and($field->label)->toBe('Full name')
        ->and($field->isOptional)->toBeTrue();
})->with([
    'description first' => [Field::text('name')->description('As on the MyKad.')->optional()->label('Full name')],
    'description last' => [Field::text('name')->label('Full name')->optional()->description('As on the MyKad.')],
    'description between' => [Field::text('name')->optional()->description('As on the MyKad.')->label('Full name')],
]);

it('adds a description without changing the original field', function (): void {
    $field = Field::text('title');
    $changed = $field->description('Keep it short.');

    expect($field->description)->toBeNull()
        ->and($changed->description)->toBe('Keep it short.');
});

it('names a described field only by its label', function (): void {
    $fields = [Field::text('ref')->label('Reference No')->description('From the form.')];

    $errors = Validator::make([], Field::rules($fields), [], Field::attributes($fields))->errors();

    expect(Field::attributes($fields))->toBe(['ref' => 'reference No'])
        ->and($errors->first('ref'))->toBe('The reference No field is required.');
});

it('gives group, list and table rules with dot keys', function (): void {
    $rules = Field::rules(groupFields());

    expect($rules)->toHaveKeys(['minorWorks', 'minorWorks.works', 'minorWorks.works.*', 'minorWorks.contractor'])
        ->and($rules['minorWorks'])->toContain('nullable', 'array');
});

it('refuses an image column in a table', function (): void {
    expect(fn (): Field => Field::table('items', [Field::text('description'), Field::image('photo')]))
        ->toThrow(LogicException::class, 'Table [items] cannot have the image column [photo].');
});

it('refuses an image field in a group column of a table', function (): void {
    expect(fn (): Field => Field::table('items', [Field::group('proof', 'Proof', [Field::image('photo')])]))
        ->toThrow(LogicException::class, 'Table [items] cannot have the image column [proof].');
});

it('gives table columns a rule under each row', function (): void {
    $rules = Field::rules([Field::table('items', [Field::text('description')])]);

    expect($rules)->toHaveKeys(['items', 'items.*', 'items.*.description']);
});

it('requires the fields of a group only when the group is filled', function (): void {
    $fields = groupFields();

    expect(Validator::make(['minorWorks' => null], Field::rules($fields))->passes())->toBeTrue()
        ->and(Validator::make(['minorWorks' => ['works' => ['Paint'], 'contractor' => 'Ali']], Field::rules($fields))->passes())->toBeTrue()
        ->and(Validator::make(['minorWorks' => ['works' => ['Paint']]], Field::rules($fields))->fails())->toBeTrue();
});

it('lets an optional field stay empty', function (): void {
    $rules = Field::rules([Field::text('note')->optional(), Field::text('title')]);

    expect(Validator::make(['title' => 'A'], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['note' => 'x'], $rules)->fails())->toBeTrue();
});

it('accepts only the declared options of a choice', function (): void {
    $rules = Field::rules([Field::choice('size', ['s' => 'Small', 'l' => 'Large'])]);

    expect(Validator::make(['size' => 's'], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['size' => 'xl'], $rules)->fails())->toBeTrue();
});

it('accepts an image uuid of an owner', function (): void {
    $uuid = crestWithImage();
    $owner = Crest::query()->firstOrFail();

    expect(Validator::make(['logo' => $uuid], Field::rules([Field::image('logo')], [$owner]))->passes())->toBeTrue();
});

it('refuses an image uuid of another model', function (): void {
    $uuid = crestWithImage('First');
    $other = Crest::query()->create(['name' => 'Second']);

    expect(Validator::make(['logo' => $uuid], Field::rules([Field::image('logo')], [$other]))->fails())->toBeTrue()
        ->and(Validator::make(['logo' => $uuid], Field::rules([Field::image('logo')]))->fails())->toBeTrue();
});

it('refuses a path as an image', function (): void {
    $owner = Crest::query()->create(['name' => 'Owner']);

    expect(Validator::make(['logo' => '/etc/passwd'], Field::rules([Field::image('logo')], [$owner]))->fails())->toBeTrue();
});

it('accepts a temporary upload as an image', function (): void {
    Storage::fake('local');
    UploadedFile::fake()->image('logo.png')->storeAs('livewire-tmp', 'logo.png', 'local');
    $upload = new TemporaryUploadedFile('logo.png', 'local');

    expect(Validator::make(['logo' => $upload], Field::rules([Field::image('logo')]))->passes())->toBeTrue();
});

it('refuses a temporary upload larger than 10 MB', function (): void {
    Storage::fake('local');
    $image = UploadedFile::fake()->image('logo.png');
    file_put_contents($image->getRealPath(), str_repeat("\0", 10 * 1024 * 1024), FILE_APPEND);
    $image->storeAs('livewire-tmp', 'logo.png', 'local');
    $upload = new TemporaryUploadedFile('logo.png', 'local');

    expect(Validator::make(['logo' => $upload], Field::rules([Field::image('logo')]))->fails())->toBeTrue();
});

it('treats a group with only empty children as absent', function (): void {
    $rules = Field::rules(groupFields());

    expect(Validator::make(['minorWorks' => ['works' => [], 'contractor' => null]], $rules)->passes())->toBeTrue();
});

it('still requires the children of a filled group', function (): void {
    $rules = Field::rules(groupFields());

    expect(Validator::make(['minorWorks' => ['works' => [], 'contractor' => 'Ali']], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['minorWorks' => ['works' => ['Paint'], 'contractor' => null]], $rules)->fails())->toBeTrue();
});

it('refuses a temporary upload that is not an image', function (): void {
    Storage::fake('local');
    UploadedFile::fake()->create('note.pdf', 5, 'application/pdf')->storeAs('livewire-tmp', 'note.pdf', 'local');
    $upload = new TemporaryUploadedFile('note.pdf', 'local');

    expect(Validator::make(['logo' => $upload], Field::rules([Field::image('logo')]))->fails())->toBeTrue();
});

it('refuses a malformed uuid as an image', function (): void {
    $owner = Crest::query()->create(['name' => 'Owner']);

    expect(Validator::make(['logo' => 'not-a-uuid'], Field::rules([Field::image('logo')], [$owner]))->fails())->toBeTrue();
});

it('refuses an svg as an image', function (): void {
    $crest = Crest::query()->create(['name' => 'Crest']);
    $svg = tempnam(sys_get_temp_dir(), 'svg');
    file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
    $uuid = $crest->addMedia($svg)->usingFileName('logo.svg')->toMediaCollection()->uuid;

    expect(Validator::make(['logo' => $uuid], Field::rules([Field::image('logo')], [$crest]))->fails())->toBeTrue();
});

it('refuses an invalid table row', function (): void {
    $rules = Field::rules([Field::table('rows', [Field::text('name'), Field::number('qty')])]);

    expect(Validator::make(['rows' => [['name' => 'A', 'qty' => 1]]], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['rows' => [['name' => 'A', 'qty' => 'many']]], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['rows' => [['qty' => 1]]], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['rows' => ['text']], $rules)->fails())->toBeTrue();
});

it('refuses a wrong number, date or yes-no value', function (): void {
    $rules = Field::rules([Field::number('amount'), Field::date('on'), Field::yesNo('urgent')]);
    $valid = ['amount' => 5, 'on' => '2026-03-01', 'urgent' => true];

    expect(Validator::make($valid, $rules)->passes())->toBeTrue()
        ->and(Validator::make([...$valid, 'amount' => 'abc'], $rules)->fails())->toBeTrue()
        ->and(Validator::make([...$valid, 'on' => 'not a date'], $rules)->fails())->toBeTrue()
        ->and(Validator::make([...$valid, 'urgent' => 'maybe'], $rules)->fails())->toBeTrue();
});

it('names each rule key by the label of its field, or by its name', function (): void {
    $fields = [
        Field::text('recipient_name'),
        Field::text('ref')->label('Reference No'),
        Field::list('works'),
    ];

    expect(Field::attributes($fields))->toBe([
        'recipient_name' => 'recipient name',
        'ref' => 'reference No',
        'works' => 'works',
        'works.*' => 'works',
    ])->and(Field::text('unitPrice')->displayLabel())->toBe('Unit Price')
        ->and(Field::text('ref')->label('Reference No')->displayLabel())->toBe('Reference No');
});

it('gives a name to every key that has a rule', function (): void {
    $fields = [
        Field::text('title'),
        Field::lines('body'),
        Field::date('on'),
        Field::number('amount'),
        Field::yesNo('urgent'),
        Field::choice('size', ['s' => 'Small']),
        Field::list('notes'),
        Field::image('logo'),
        Field::table('items', [
            Field::text('description'),
            Field::group('proof', 'Proof', [Field::text('reference'), Field::list('pages')]),
        ]),
        Field::group('works', 'Works', [
            Field::list('tasks'),
            Field::table('costs', [Field::number('amount')]),
            Field::group('site', 'Site', [Field::text('address')]),
        ]),
    ];

    expect(collect(Field::attributes($fields))->keys()->all())->toEqualCanonicalizing(collect(Field::rules($fields))->keys()->all());
});

it('names a table column and a group member by their own label, not by a path', function (): void {
    $fields = [
        Field::table('items', [Field::text('description'), Field::number('unit_price')]),
        Field::group('minorWorks', 'Minor works', [
            Field::text('contractor')->label('Contractor name'),
            Field::text('site'),
        ]),
    ];
    $values = [
        'items' => [['description' => 'Paint', 'unit_price' => 'many']],
        'minorWorks' => ['site' => 'Hall'],
    ];

    $errors = Validator::make($values, Field::rules($fields), [], Field::attributes($fields))->errors();

    expect($errors->first('items.0.unit_price'))->toBe('The unit price field must be a number.')
        ->and($errors->first('minorWorks.contractor'))->toBe('The contractor name field is required when site is present.');
});

it('keeps acronyms and names in a field name', function (Field $field, string $name): void {
    expect(Field::attributes([$field]))->toBe([$field->name => $name]);
})->with([
    'a plain label' => [Field::text('recipient')->label('Recipient name'), 'recipient name'],
    'a name' => [Field::text('mykad')->label('MyKad number'), 'MyKad number'],
    'an acronym' => [Field::text('code')->label('SMS code'), 'SMS code'],
    'a short first word' => [Field::text('ic')->label('No. MyKad (IC)'), 'no. MyKad (IC)'],
    'no label' => [Field::number('unit_price'), 'unit price'],
]);

it('keeps a name in the first word of a message', function (): void {
    $fields = [Field::text('mykad')->label('MyKad number')];

    $errors = Validator::make([], Field::rules($fields), [], Field::attributes($fields))->errors();

    expect($errors->first('mykad'))->toBe('The MyKad number field is required.');
});

test('a label written with a translation follows the page language', function (): void {
    app()->setLocale('ms');
    $fields = [Field::text('signer')->label(__('letters/letters.signer'))];

    $errors = Validator::make([], Field::rules($fields), [], Field::attributes($fields))->errors();

    expect($errors->first('signer'))->toBe('Medan penandatangan diperlukan.');
});

it('names an image field by its label in its messages', function (): void {
    $owner = Crest::query()->create(['name' => 'Owner']);
    Storage::fake('local');
    $image = UploadedFile::fake()->image('logo.png');
    file_put_contents($image->getRealPath(), str_repeat("\0", 10 * 1024 * 1024), FILE_APPEND);
    $image->storeAs('livewire-tmp', 'logo.png', 'local');
    $fields = [Field::image('logo')->label('Crest logo')];

    $refused = Validator::make(['logo' => 'not-a-uuid'], Field::rules($fields, [$owner]), [], Field::attributes($fields));
    $tooLarge = Validator::make(['logo' => new TemporaryUploadedFile('logo.png', 'local')], Field::rules($fields), [], Field::attributes($fields));

    expect($refused->errors()->first('logo'))->toBe('The crest logo field must be an image.')
        ->and($tooLarge->errors()->first('logo'))->toBe('The crest logo field must not be greater than 10240 kilobytes.');
});
