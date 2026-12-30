# Letters

The kit makes PDF letters. A letter type maps a letter source to declared letter data. A letter type renders from a Blade view or from a Word template, never both. Everything else is shared: the fields, the numbering, the signer, the carbon copies, the access rules, and the letters table.

- A Blade letter type prints the data with a Blade view. Headless Chrome turns the view into a PDF. See `docs/adr/kit/0011-letters-render-from-blade-with-headless-chrome.md` and `docs/adr/kit/0012-letters-are-kit-records-that-print-declared-letter-data.md` for the reasons.
- A Word letter type fills a Word template with the data. LibreOffice or Gotenberg turns the Word document into a PDF. See **Write a Word Letter Type** and `docs/adr/kit/0032-word-documents-fill-repo-word-templates-and-convert-with-libreoffice.md` for the reasons.

A letter is signed correspondence with a reference number. A report or a bill is not a letter. For these, see **Render a Report or a Bill**.

## Add a Letter Type

The example is the approval of a permit. The letter source is the `Permit` model.

### 1. Add HasLetters to the Source

```php
use App\Domain\Shared\Letter\Concerns\HasLetters;

class Permit extends Model
{
    use HasLetters;
}
```

`HasLetters` gives the source a `letters()` relation. The source needs a policy with the abilities that `sourceAbility()` returns. See **Access**.

### 2. Write the Letter Type

A letter type extends `App\Domain\Shared\Letter\Support\LetterType`. Four methods are required. A Word letter type needs `template()` in place of `view()`. See **Write a Word Letter Type**.

| Method     | What it returns                                                          |
| ---------- | ------------------------------------------------------------------------ |
| `view()`   | The name of the Blade view. Blade letter types only.                     |
| `fields()` | The list of `Field` objects. They declare all the letter data.           |
| `source()` | The class of the letter source. It needs an integer key.                 |
| `data()`   | The values of the letter data, made from the source and the letter date. |

```php
class PermitApprovalLetter extends LetterType
{
    public function view(): string
    {
        return 'letters.permit-approval';
    }

    public function source(): string
    {
        return Permit::class;
    }

    public function fields(): array
    {
        return [
            Field::text('applicantName'),
            Field::date('approvedOn'),
            Field::number('fee'),
            Field::group('conditions', 'Conditions', [
                Field::lines('summary'),
                Field::list('deadlines')->optional(),
            ]),
        ];
    }

    public function data(Model $source, CarbonImmutable $date): array
    {
        $hasConditions = $source->conditions !== null;

        return [
            'applicantName' => $source->applicant->name,
            'approvedOn' => $source->approved_at->toDateString(),
            'fee' => $source->fee,
            'conditions' => $hasConditions ? [
                'summary' => $source->conditions,
                'deadlines' => $source->deadlines,
            ] : null,
        ];
    }
}
```

The field types are text, lines, date, number, yes or no, choice, list, table, image, and group. Make a field optional with `optional()`. Set its label with `label()`. Add a help text to a field with `description()`. The form shows it with the input, and a letter never prints it. A group holds child fields. A group that has no filled child counts as absent. A yes or no child set to no does not count as filled.

The form shows a label as written. For a label in the page language, write `->label(__('key'))`. A message names a field as inside a sentence. It writes the first word in lower case, unless a later letter of that word is a capital, as in "MyKad". The other words keep their case. A field without a label gets its name in lower case in a message. To keep an acronym, give the field a label. A letter never prints a label.

The mapping makes every decision. It compares dates with `$date`, never with today, so a reprint makes the same choices. Fixed text belongs to the view. A change to fixed text is a change to the letter type.

#### Strict Mapping

`data()` must return every required key. An optional key that `data()` leaves out is null. If `data()` returns an undeclared key or misses a required key, `LetterType::letterData()` throws a `LogicException` that names the letter type and the key. The values also pass the validation rules of the fields.

An image field holds the uuid of a raster image (PNG, JPEG, WebP, or GIF) that belongs to the letter source. An uploaded image can be at most 10 MB. A table field cannot have an image column, and its group columns cannot hold an image field.

An uploaded extra image belongs to the letter. After a save commits, `SaveLetter` deletes each extra image that the letter no longer uses. A refused save keeps the old images. A save that an outer transaction rolls back deletes the images that it stored. `SaveLetter` also deletes the Livewire upload of each extra image after the commit. A manual print keeps its uploads, so the compose page can print again with the same upload.

`SaveLetter` takes no snapshot of the letter, because `LetterForm` takes it. A caller outside a form that keeps the letter after a failure, such as a job that saves letters in a loop, calls `ModelSnapshot::restoreOnRollBack()` as the first step in its transaction, or loads the letter again. Otherwise the letter keeps the id of a row that rolled back.

#### Other Settings

Override these methods only when the letter type needs them.

| Method                      | Default                 | Meaning                                                                                                                                                 |
| --------------------------- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `label()`                   | the headline of the key | The name of the letter type in the letter form, the letters table, and the compose page.                                                                |
| `locale()`                  | `system.locale`         | The locale of the text and of the date.                                                                                                                 |
| `dateFormat()`              | `d MMMM y`              | The ICU format of the letter date.                                                                                                                      |
| `signer()`                  | optional                | `SignerRequirement::Required`, `SignerRequirement::Optional`, or `SignerRequirement::Hidden`.                                                           |
| `signers()`                 | all users               | Narrows the users who can sign. See [Signers](#signers).                                                                                                |
| `allowedFor()`              | everyone                | Says which printers may use the letter type. See [Access](#access).                                                                                     |
| `creatableByHand()`         | true                    | If false, a user cannot create a letter of this type. See [Letters That Only the App Makes or Keeps](#letters-that-only-the-app-makes-or-keeps).        |
| `deletable()`               | true                    | If false, a user cannot delete a letter of this type.                                                                                                   |
| `numbered()`                | does nothing            | Runs when a letter gets its reference number. See [Run Code When a Letter Gets Its Number](#run-code-when-a-letter-gets-its-number).                    |
| `keepsPrints()`             | false                   | If true, each print is stored as a kept print.                                                                                                          |
| `letterhead()`              | none                    | A fixed `Letterhead` or `LetterheadView`. It wins over the stored letterheads. Blade letter types only.                                                 |
| `template()`                | none                    | The path of the Word template. Word letter types only, and required there. See [Choose a Template for Each Source](#choose-a-template-for-each-source). |
| `templateFor()`             | `template()`            | The Word template for one source. Word letter types only.                                                                                               |
| `templates()`               | `template()` only       | The paths of all the Word templates of the type. Word letter types only.                                                                                |
| `requiresEveryFieldPlace()` | true                    | If false, a Word template can leave out field places. Word letter types only.                                                                           |
| `offersCarbonCopies()`      | true                    | Shows the carbon copy fields in the letter form and on the compose page. If false, the letter prints no carbon copies.                                  |
| `offersLetterhead()`        | true                    | Shows the letterhead switch in the letter form.                                                                                                         |
| `offersComputerSigned()`    | false                   | Shows the computer-signed switch in the letter form.                                                                                                    |
| `lockedFields()`            | none                    | Names of extra fields and form parts that the user cannot change.                                                                                       |
| `extraFields()`             | none                    | Fields that the user types for one letter, for example a remark. The view gets them as `$extra`.                                                        |
| `extraDefaults()`           | none                    | The first values of the extra fields of a new letter. See [Default Values of Extra Fields](#default-values-of-extra-fields).                            |

A new letter gets today as its date, in `system.timezone`. A letter printed without a date also uses today in `system.timezone`.

`offersLetterhead()` and `letterhead()` are final in a Word letter type. A Word letter type has no kit letterhead.

#### Signers

The signer list starts from the users who have a position, sorted by name. In the letter form, these are only users of the organization of the printer. If the printer has no organization, the list is empty. `signers()` narrows this list.

`signers()` gets the letter source as the third argument. The source is null on a blank manual letter. This example leaves out the applicant of the permit:

```php
public function signers(Builder $users, User $printer, ?Model $source = null): Builder
{
    if ($source instanceof Permit) {
        $users->whereKeyNot($source->applicant_id);
    }

    return $users;
}
```

Only narrow the query. Never add an `orWhere`, because it adds users that the kit left out.

`SaveLetter` does not call `signers()`. It only checks that a newly chosen signer has a position. An app action that makes many letters starts from `LetterType::signerQuery()`, so that it follows the same list as the form. Set `acrossOrganizations` to true to include the users of all organizations.

```php
$users = LetterType::signerQuery($printer, acrossOrganizations: false);

$signer = $type->signers($users, $printer, $permit)->whereKey($signerId)->firstOrFail();
```

Make a new query for each letter, because `signers()` changes the query.

#### Default Values of Extra Fields

`extraDefaults()` gives the first values of the extra fields. It returns them by field name, in the form that `data()` uses.

```php
public function extraDefaults(Model $source, User $user): array
{
    return ['remark' => $source->remark];
}
```

- The letter form uses the defaults for a new letter only, also after a change of the type. A saved letter keeps its own values. The compose page does not use the defaults.
- A field that is not locked is prefilled, and the user can change it.
- A locked field shows the default. At the save, the kit takes the value from the server again, not from the browser.
- A locked required field without a default refuses the type for a new letter. This also holds when `lockedFields()` holds `extra`, which locks all extra fields.
- The kit ignores the default of an image field and a key that is not a field. So a locked required image field always refuses the type.
- The method can run several times in one request. Keep it cheap.

#### Letters That Only the App Makes or Keeps

Use these methods when an app action makes or removes the letters of a type.

- If `creatableByHand()` is false, a user cannot create a letter of the type. The letter form does not offer the type for a new letter.
- If `deletable()` is false, a user cannot delete a letter of the type.

Both also hold for a user with `bypass-authorization`. Letters that exist stay, and a user can still change and print them. The compose page still offers the type.

`SaveLetter` and `DeleteLetter` do not check these methods. So an app action can still make or delete the letter. `LetterPolicy` refuses `create` or `delete` for such a type, so do not authorize the app action with that ability.

#### Run Code When a Letter Gets Its Number

The kit calls `numbered()` each time the reference number of a letter goes from empty to a value:

- At the first print of a letter with an automatic number.
- At a save that stores a typed reference number or an override number.

It does not call `numbered()` at a reprint, at a preview, or for a manual letter. It does not call it when a number changes or is cleared. A number that is typed again after a clear calls it again.

This example moves the source to its next state:

```php
public function numbered(Letter $letter, Model $source, User $printer): void
{
    $source->state->transitionTo(Issued::class);
}
```

`numbered()` runs in the transaction of the number. If it throws, the letter gets no number, and a save stores nothing. At a print, a letter whose source no longer exists gets no number. A direct caller of `SaveLetter` that catches the throw reads the letter again before a retry. Otherwise the letter object still holds the number, and the retry does not call `numbered()`.

If `numbered()` throws an `Illuminate\Validation\ValidationException`, the user sees its message. At a save, the letter form shows the message at the number field. If the key names the signer or an extra field, the message shows at that field. At a print, the message shows as a toast.

The first print holds the letter data from before `numbered()`. The kit builds the letter data first, and then it gives the number.

### 3. Write the View

The view only prints and checks whether a value is filled. It runs no query, calls no model, and compares nothing. It uses no `{!! !!}`.

Every letter view gets three values.

| Value     | Holds                                                                                |
| --------- | ------------------------------------------------------------------------------------ |
| `$data`   | The letter data of `fields()`. A group is null when absent. A date is a Carbon date. |
| `$extra`  | The letter data of `extraFields()`.                                                  |
| `$letter` | The reference number, the date, the signer, the carbon copies, and the letterhead.   |

```blade
<x-letter :letter="$letter">
    <x-letter.recipient>{{ $data->applicantName }}</x-letter.recipient>
    <x-letter.subject>Approval of permit</x-letter.subject>

    <x-letter.item>The fee is {{ $data->fee }}.</x-letter.item>

    @if ($data->conditions)
        <x-letter.item>{{ $data->conditions->summary }}</x-letter.item>
        @foreach ($data->conditions->deadlines as $deadline)
            <x-letter.item>{{ $deadline }}</x-letter.item>
        @endforeach
    @endif

    <x-letter.signature :letter="$letter" />
    <x-letter.carbon-copies :letter="$letter" />
</x-letter>
```

Put the view in the folder resources/views/letters. The letter stylesheet `resources/css/letter.css` scans this folder for Tailwind classes. Run `bun run build` after you add a view or a class.

The letter parts are Blade components:

| Component                  | Prints                                                         |
| -------------------------- | -------------------------------------------------------------- |
| `<x-letter>`               | The page, the reference number, and the date. Takes `:letter`. |
| `<x-letter.recipient>`     | The recipient block.                                           |
| `<x-letter.subject>`       | The subject line in bold capitals.                             |
| `<x-letter.item>`          | One numbered paragraph.                                        |
| `<x-letter.signature>`     | The signer name and position, or space for a hand signature.   |
| `<x-letter.carbon-copies>` | The list of carbon copies.                                     |

The draft mark on a preview of a Blade letter type comes from a hidden context key that `RenderPdf` sets. The view needs no flag.

### 4. Register the Letter Type

Add the class to `system.letters.types` in `config/system.php`. The key is the name of the letter type. It is stored with each letter.

```php
'letters' => [
    'types' => [
        'permit-approval' => PermitApprovalLetter::class,
    ],
],
```

### 5. Drop in the Letters Table

Put one tag on the page of the source.

```blade
<livewire:data-tables.letter-data-table :source="$permit" />
```

The table renders its own letter modal. If two tables share a page, each table talks only to the modal of its own source. See [Letter Data Table](../components/letter-data-table.md). The modal uses [Letter Data Fields](../components/letter.data-fields.md).

## Write a Word Letter Type

A Word letter type makes the letter from a Word template, not from a Blade view. Use it when a client gives the letter as a Word file. The fields, the numbering, the signer, and the access rules work as for a Blade letter type. See [Word Documents](word-documents.md) for the Word template tools and for the LibreOffice setup.

Extend `App\Domain\Shared\Letter\Support\WordLetterType`. Return the path of the Word template from `template()`. Apps keep their templates in the folder resources/templates/letters.

```php
class PermitNoticeLetter extends WordLetterType
{
    public function template(): string
    {
        return resource_path('templates/letters/permit-notice.docx');
    }

    // source(), fields(), and data() are the same as for a Blade letter type.
}
```

Register the class in `system.letters.types`, as in **Register the Letter Type**.

### Choose a Template for Each Source

A Word letter type can have more than one template. `templateFor()` chooses the template from the letter source. The source is null on a blank manual letter. `templates()` lists all the paths.

```php
public function templateFor(?Model $source): string
{
    if ($source instanceof Permit && $source->conditions !== null) {
        return resource_path('templates/letters/permit-notice-conditions.docx');
    }

    return $this->template();
}

public function templates(): array
{
    return [
        $this->template(),
        resource_path('templates/letters/permit-notice-conditions.docx'),
    ];
}
```

Each path that `templateFor()` returns must be in `templates()`. Otherwise the fill throws a `LogicException`.

By default, each template must hold every field place. If `requiresEveryFieldPlace()` returns false, the [Place Check](#place-check) changes.

A Word letter type has no view. It has no letterhead choice and no kit letterhead. Put the letterhead in the header of the Word template. The template author places the whole letter: the reference number, the date, the data, the signer, and the carbon copies.

### Reserved Places

The kit fills these places from the letter.

| Place                                       | Needed                                | Filled with                                                                                                                                                                                                                  |
| ------------------------------------------- | ------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `${referenceNumber}`                        | required                              | The reference number. It is empty when the letter has no number: a preview, or manual numbering without a number.                                                                                                            |
| `${date}`                                   | required                              | The letter date, in `dateFormat()` and `locale()` of the type.                                                                                                                                                               |
| `${signerName}`                             | required, unless `signer()` is Hidden | The name of the signer.                                                                                                                                                                                                      |
| `${signerPosition}`                         | optional                              | The position of the signer.                                                                                                                                                                                                  |
| `${carbonCopies}` to `${/carbonCopies}`     | optional                              | An outer block. The kit keeps it once when there is at least one carbon copy. Put a heading in it, such as "s.k.". If the type offers no carbon copies, the template must have no carbon copy place. The check refuses them. |
| `${carbonCopy}` to `${/carbonCopy}`         | required if `offersCarbonCopies()`    | A block with one copy for each carbon copy. It holds `${carbonCopy.name}`.                                                                                                                                                   |
| `${computerSigned}` to `${/computerSigned}` | see below                             | Kept when the print is computer-signed.                                                                                                                                                                                      |
| `${handSigned}` to `${/handSigned}`         | see below                             | Kept when the print is not computer-signed. It holds the space for the hand signature.                                                                                                                                       |

Both signing blocks are required when `offersComputerSigned()` is true. They are optional when it is false. Fixed text with no signing blocks also works.

A field name cannot be a reserved name, and it cannot be `extra`. `LetterPlaces::check()` refuses such a letter type.

### Field Places

Each declared field has a place with its name. An extra field has the prefix `extra.`.

| Field            | Place             |
| ---------------- | ----------------- |
| Data field       | `${name}`         |
| Extra field      | `${extra.name}`   |
| Child of a field | `${parent.child}` |

The place gets the value as follows. An empty optional value fills the place with an empty string.

| Field type  | Fill                                                                                                                                                                    |
| ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| text, lines | The text. A line break becomes a Word line break.                                                                                                                       |
| number      | The number as stored.                                                                                                                                                   |
| date        | The date in the format and the locale of the letter type.                                                                                                               |
| choice      | The label of the chosen option.                                                                                                                                         |
| yes or no   | The text of `letters/letters.yes` or `letters/letters.no`, in the language of the letter type.                                                                          |
| image       | `${name}` or `${name:W:H}`. The size in the place is optional. An empty optional image fills nothing. A WebP image becomes a PNG.                                       |
| list        | A block: `${name}` before the content and `${/name}` after it. The content holds `${name.item}`. The kit makes one copy for each item. An empty list removes the block. |
| group       | A block like a list. The kit keeps it once when the group is filled and removes it when the group is absent. The children are `${name.child}`, of any type.             |
| table       | One table row with `${name.column}` for each column. The kit makes one row for each item. An empty table removes the row. The header row stays.                         |

In a table cell, a list column joins its items with line breaks. A group column has flat places: `${table.group.child}`. A table cannot hold a table.

### Place Check

`LetterPlaces::check()` compares the places of one Word template with the fields of the letter type. It refuses the template when it finds one of these problems:

- An unknown place.
- A missing required place.
- A missing place of a field.
- A block with no end, or a block end with no start.
- A block end before its start.
- A block marker that appears twice.
- A place of a child outside the block of its parent.

If `requiresEveryFieldPlace()` returns false, a template can leave out field places. These rules still hold:

- The required reserved places stay required.
- A place of a child needs the block of its parent.
- A list block needs its item place `${name.item}`.
- Each field place must be in at least one template of `templates()`. `LetterPlaces::checkCoverage()` checks this in the test below, not at a print.

`FillLetterTemplate` runs `LetterPlaces::check()` on the chosen template before it fills it. `tests/Feature/Domain/Shared/Letter/WordLetterTemplatesTest.php` checks every template of every registered Word letter type. It also checks that together the templates hold every field place. An app inherits this test, so a wrong template fails the build.

### Template Rules

- Put blocks and table rows in the body of the document, not in a header or a footer.
- Sibling blocks must not cross each other.
- PhpWord numbers every place in a cloned table row: `${name#1}`, `${name#2}`. The kit fills only the columns of that table, so a place of another field in that row stays unfilled and the fill fails. The place check does not find this. Keep only the columns of that table in its row.
- The kit escapes each value. A value cannot add Word XML.

### Fonts

Embedding fonts in the template is optional. A template without embedded fonts uses the fonts of the server. Lines and pages can then break in other places on another machine.

PhpWord writes Arial 10 pt as the default font of a template that it generates. A server without Arial uses its own substitute. LibreOffice uses Liberation Sans, which has the same widths. See [Word Documents](word-documents.md) to embed fonts.

### Draft Mark

`StampDraftMark` stamps the draft mark onto the converted PDF of each preview. It uses FPDI. The mark is in the language of the locale of the letter type. A template has no draft place. The mark spans 60% of the page diagonal. On a long, narrow page, the mark gets smaller, so the rotated text stays inside the page.

The free FPDI parser cannot read a PDF with compressed object streams. The PDF of `soffice` works. The PDF of Gotenberg may not work. Then a Word preview fails.

### How a Letter Renders

`RenderLetter` chooses the renderer. A Blade letter type goes to `RenderPdf`. A Word letter type goes to `FillLetterTemplate`, then to `ConvertWordToPdf`, and for a preview to `StampDraftMark`.

- A preview and a print run in the request. A Word letter type has the same limits as a Blade letter type. The `letters.preview` route allows 30 previews a minute for each user. A print, and a preview on the compose page, have no throttle.
- The app does not catch a conversion failure (`WordConversionFailed`), as it does not catch a Chrome failure.
- The app assigns the number before the render. A retry after a failure reuses it.

### Kit Example

The kit example is `tests/Fixtures/Support/WordNoticeLetter.php`. Its template is `tests/Fixtures/Word/letters/notice.docx`. `tests/Fixtures/Word/WordNoticeTemplate.php` makes the template. To make the template again, run this command:

```sh
php artisan tinker --execute 'new Tests\Fixtures\Word\WordNoticeTemplate()->write(base_path("tests/Fixtures/Word/letters/notice.docx"));'
```

## Numbering

`numbering()` returns a `NumberingMode`.

| Mode                                   | Behavior                                                            |
| -------------------------------------- | ------------------------------------------------------------------- |
| `NumberingMode::Manual`                | The user types the reference number. The default.                   |
| `NumberingMode::Automatic`             | The app gives the next number at the first print.                   |
| `NumberingMode::AutomaticWithOverride` | Like automatic numbering. The user can also type a sequence number. |

`reference(int $number, Letter $letter)` turns the number into the reference number. The default returns the number as text.

### Sequence Keys

`sequenceKey()` returns a list of parts. The parts make the key of the sequence. The default is the key of the letter type and the organization of the signer. Without a signer, the key uses the organization of the printer. Each key has its own count.

To share one count between letter types, return the same parts from both. For example, a per-file `Bil.` returns the file id as a part.

Letter types that share a key must have the same `numbering()`, the same `sequenceReset()`, and the same `reference()` format. The app checks a duplicate by the reference string within the key, not by the number. With two formats, an override number that another letter type already has passes, so one number prints twice. With two resets, each new number sets the reset of the count to the reset of its letter type. The app cannot check this rule, because `sequenceKey()` runs per letter.

A part must be a string or an integer. `ReferenceSequence::key()` refuses any other part with a `LogicException`. If the default key finds no organization, the letter gets no number. This happens when the letter has no signer and the printer has no organization. The print then fails with the `letters/letters.organization_required` message.

The letter stores its key at the first number. The key does not change later, even if the signer changes.

### Resets

`sequenceReset()` returns a `Hasyirin\RunningNumber\Enums\ResetInterval`. The default is `NEVER`. With `YEARLY`, the count starts again at 1 each year.

A reset type must put the period in `reference()`. If two letters in one key get the same reference number, `AssignReferenceNumber` throws a `LogicException`. This is how numbering stops when `reference()` leaves out the period. The transaction rolls back, so no number is lost.

The period is the day the number is issued, not the letter date. A backdated letter shows the year of the issue day. To use the year of the letter date, put that year in the sequence key and keep `NEVER`.

```php
public function sequenceReset(): ResetInterval
{
    return ResetInterval::YEARLY;
}

public function reference(int $number, Letter $letter): string
{
    $year = CarbonImmutable::now(config()->string('system.timezone'))->year;

    return "PA/{$number}/{$year}";
}
```

### Rules for Numbers

- A number is never given again. A deleted letter keeps its number, and the next letter gets the next number.
- A number that the user types is skipped by the counter.
- The app does not release an override number.
- Two printers at the same time get two numbers. The count is locked in a transaction. SQLite ignores the lock, so test the lock on PostgreSQL.
- If the render fails after the number is given, the letter keeps its number. A retry uses it. This holds for Chrome and for a Word conversion.
- The resets use `system.timezone`.

## Letterheads

A letterhead is a header image and an optional footer image for an organization. It can also be for one branch or one department of the organization.

Staff with the `internal.controls.letterheads.create` permission manage letterheads on the Letterheads tab of the organization page, in internal controls.

- Each image must be at least 2480 pixels wide (A4 at 300 ppi). The height is free.
- Each image can be at most 10 MB.
- An image letterhead prints on page 1 only. A `LetterheadView` can print on every page.
- The letter form has a letterhead switch. The letter stores the choice.

### Lookup Order

`ResolveLetterhead` takes the first match:

1. The `letterhead()` of the letter type.
2. The best letterhead for the placement of the signer.
3. The best letterhead for the placement of the printer.

For one placement, a letterhead for a branch wins over a letterhead for a department. A letterhead for both wins over both. A letterhead for the whole organization is the last choice.

The placement of the signer comes from the profile on the signature, not from the newest profile. The letter form shows the same letterhead. For a newly chosen signer, the form uses the active profile of that signer.

### Write a Custom Letterhead View

Return a `LetterheadView` from `letterhead()` when an image is not enough.

```php
public function letterhead(): LetterheadView
{
    return new LetterheadView('letters.office-letterhead', heightMm: 40, everyPage: true);
}
```

The view prints HTML for the header. `heightMm` is the height that the page reserves. If `everyPage` is false, the header prints on page 1 only.

To build a page yourself, use `<x-letter.page>` and its slots.

```blade
<x-letter.page :header-height="40" :footer-height="20">
    <x-slot:header>
        <p>Office</p>
    </x-slot:header>

    <x-slot:footer>
        <p>Footer</p>
    </x-slot:footer>

    {{ $slot }}
</x-letter.page>
```

| Slot or attribute                                       | Meaning                                                          |
| ------------------------------------------------------- | ---------------------------------------------------------------- |
| `header`, `footer`                                      | Print on every page.                                             |
| `firstHeader`, `firstFooter`                            | Print on page 1 only.                                            |
| `src` on a slot                                         | The slot is an image, and the page draws it as a CSS background. |
| `header-height`, `first-header-height`, `footer-height` | The height in mm that the page reserves.                         |

Follow these limits:

- An image slot becomes a CSS background in the page margin. A letter of 300 ppi keeps its sharpness.
- An HTML header is a fixed element at the top of every page. The page adds spacer rows so that text does not run under it.
- A letter has one HTML header. An HTML `firstHeader` with an HTML `header` throws a `LogicException`.
- A page-1-only footer must be an image. An HTML `firstFooter` throws a `LogicException`.
- An image `src` must be a `data:` URI. Any other `src` throws a `LogicException`. The page loads no file and no URL.

## Render a Report or a Bill

A report or a bill is not a letter. It has no letter row, no reference number, and no signer. Render it with `RenderPdf` and print the letterhead with `<x-letterhead :placement>`.

```php
$pdf = RenderPdf::make()->execute('pdf.sales', ['sales' => $sales], Preferences::current());

return $pdf->download('sales.pdf');
```

```blade
<x-letterhead :placement="$placement">
    <h1>Sales</h1>
</x-letterhead>
```

`$placement` is a `Placement`, for example `Placement::of($user->profile)`. The component finds the best letterhead for it. `RenderPdf` takes the view, the view data, the preferences (timezone and locale), an optional draft flag, and an optional language.

Without `language`, the language of the text comes from the locale of the preferences. With `language`, the text is in that language, and the dates stay in the locale. Pass a language that the app supports.

```php
$pdf = RenderPdf::make()->execute('pdf.sales', ['sales' => $sales], Preferences::current(), language: 'ms');
```

Put the view in the folder resources/views/pdf, for example resources/views/pdf/sales.blade.php. The letter stylesheet `resources/css/letter.css` scans this folder for Tailwind classes. A view in another folder gets only the classes that the letter views and components already use. Run `bun run build` after you add a view or a class.

If the client gives the form as a Word file, make a Word document instead. See [Word Documents](word-documents.md).

## Access

`LetterPolicy` asks the policy of the letter source. It does not check a permission of its own. `LetterType::sourceAbility()` maps each letter ability to an ability on the source.

| Letter ability               | Source ability |
| ---------------------------- | -------------- |
| `view`, `print`              | `view`         |
| `create`, `update`, `delete` | `update`       |

A letter type can override `sourceAbility()`. For example, it can return `archive` for `create`.

> [!WARNING]
> If users who are not staff can `view` the source, override `sourceAbility()`. Map `view` and `print` to an ability that only staff have. An applicant who can view the own application can otherwise do these things:
>
> - Read a draft letter on `letters.preview`, before staff issue it.
> - Open the kept prints, the signed scan, and the extra images through `media.show`.
> - Print the letter. A print gives the letter its reference number.
>
> A letter of an unknown type needs the `view` and the `update` ability of the source for `view`. This protects the letter only when users who are not staff cannot `update` the source. For example, an applicant who can `view` and `update` the own draft application can still open the kept prints, the signed scan, and the extra images of such a letter.

```php
public function sourceAbility(string $letterAbility): string
{
    return match ($letterAbility) {
        'create', 'update', 'delete' => 'update',
        default => 'process',
    };
}
```

`LetterPolicy` also asks `LetterType::allowedFor()` for `print`, `create`, and `update`. A user that the letter type does not allow can still view the letter. That user cannot print it, preview it, upload its signed scan, or change it. The letters table hides these actions.

`allowedFor()` limits who may use a letter type. It does not stop the cleanup of old letters. So `delete` needs only the source ability. If a letter type later refuses everyone, its letters can still be deleted. A letter type with a false `deletable()` also refuses `delete`.

`create` also refuses these letter types:

- A type whose `creatableByHand()` is false.
- A type with a required signer, when the user cannot `print`.
- A type that locks a required extra field for which `extraDefaults()` gives no value.

`create` without a type passes when one letter type of the source passes. The letters table shows its create button only when the user may create, and one type is allowed and creatable by hand.

A user with `bypass-authorization` passes `LetterPolicy`. The kit still applies `allowedFor()`, `creatableByHand()`, and `deletable()` to that user in the letters table and the letter form. The other two `create` refusals do not apply. So the form can offer a type with a locked required field without a default, and the save then gives a validation error.

A letter of an unknown type has a key that is not in `system.letters.types` any more, for example after a letter type was removed. Such a letter passes only `view` and `delete`. `view` needs the `view` and the `update` ability of the source. `delete` needs only the `update` ability. An unknown type has no `sourceAbility()` mapping, so the policy cannot map `view` to an ability that only staff have. So the policy also asks for `update`, because in many apps only staff can `update` a source. It keeps `view`, because a user who can `update` the source cannot always `view` it. The letters table shows its raw key as the type. `DeleteLetter` does not release its number.

`LetterPolicy` is a stated exception to the rule that a policy extends `Policy` and checks permissions with `hasPermission()`. It has no permissions. The source decides, so each app controls its letters through the policy of its source.

`AuditEntryPolicy` checks `system.logs.audits.view`, the permission of the audit log page.

In the letter form:

- The print choices (signer, carbon copies, letterhead, computer signed) need the `print` ability.
- A user without `print` cannot choose a signer. So for a new letter, the type list hides each letter type that `create` refuses.
- The reference number, the sequence number, the date, and the extra fields need the `update` ability.
- The signed scan upload needs `print`, not `update`. Signed scans come back after the source is locked.
- The preview route `letters.preview` needs `print`. If the letter cannot be printed, the preview shows the messages with the status 422. It does not redirect.

Letterheads use `LetterheadPolicy` and the `internal.controls.letterheads.*` permissions.

## Manual Letters

A system administrator makes a manual letter on the `system.letters.compose` route. It needs the `system.letters.compose` permission. The letter has no letter row and takes no number from a sequence.

The system administrator chooses a letter type and a start point:

- A blank letter.
- A letter source. The page loads the letter data from the source.
- An existing letter of the source. The page also loads its saved values.

The system administrator can change any value. For a start from a source, the system administrator must have the `view` ability on the source. `PrintManualLetter` checks that the source belongs to the letter type, and that the letter belongs to the source and the type.

Each print writes an audit entry with the event `printed-manual-letter`. Through `LetterAuditEvent`, the audit log shows the event as "Printed manual letter". The entry holds the letter type, the letter data, the extra data, the source, and the letter. It also holds the print details: the reference number, the date, the signer, and the carbon copies. The print details also hold the signer profile, the signer position, and the letterhead that the page showed. The entry is written even when activity logging is off. An upload becomes media on the audit entry. An image of the letter is copied onto the audit entry, so a later change to the letter does not remove it. An image of the source stays on the source, and the entry logs its uuid. A preview writes nothing.

`PruneAuditLog` archives old entries, then deletes their media and rows. See `AUDIT_RETENTION_DAYS` in `config/system.php`. Do not use the `activitylog:clean` command of the package. It deletes rows by query and leaves the images of manual letters.

The signer list on this page holds all staff with a position, in any organization. `signers()` of the letter type can narrow it.

## Fonts

Each letter uses only bundled fonts, so a letter looks the same on every server. See `docs/adr/kit/0018-letters-bundle-their-fonts-in-one-folder-for-each-family.md` for the reasons.

The folder `resources/fonts/letter` holds one folder for each font family. Each folder holds static font files and the font license:

| Folder                        | Font           | Family name | Tailwind class | Files                              |
| ----------------------------- | -------------- | ----------- | -------------- | ---------------------------------- |
| `resources/fonts/letter/sans` | Inter          | Letter Sans | `font-sans`    | regular, bold, italic, bold-italic |
| `resources/fonts/letter/mono` | JetBrains Mono | Letter Mono | `font-mono`    | regular, bold                      |

Both fonts have the SIL Open Font License. All letter text uses `font-sans`, and so does the page number. Put `font-mono` on text that needs equal character widths. Put `tabular-nums` on a column of numbers in `font-sans`, so that the digits align.

`resources/css/letter.css` has one `@font-face` rule for each file. The build writes each file into the stylesheet as a `data:` URI, so the letter page loads no font file.

The letter page holds one hidden character in the regular sans file. Without it, Chrome prints the page number in a system font when the body has no regular text.

### Replace a Font

1. Overwrite the files in the folder with the files of your font. Keep the file names.
2. If your font has other files or another file format, change the `@font-face` rules of the family in `resources/css/letter.css`.
3. Replace `LICENSE.txt` in the folder with the license of your font.
4. Run `bun run build`.
5. Change the font names in the two font tests of `tests/Feature/Views/Components/Letter/PageTest.php`.
6. Run `composer test`. The font tests fail when a letter PDF holds a font that they do not name, or a font that is not of the type CID TrueType. `tests/Pest.php` makes `composer test` run the letter tests that make a PDF again after a change to a font file or to `resources/css/letter.css`.

### Add a Font Family

This example adds a font for headings.

1. Make the folder resources/fonts/letter/heading and put the font files and the license in it.
2. Add one `@font-face` rule for each file to `resources/css/letter.css`, with a new family name:

    ```css
    @font-face {
        font-family: 'Letter Heading';
        font-weight: 700;
        font-style: normal;
        src: url('../fonts/letter/heading/bold.woff2') format('woff2');
    }
    ```

3. Add the family to the `@theme` block. Tailwind then makes the class `font-heading`:

    ```css
    --font-heading: 'Letter Heading', 'Letter Sans', sans-serif;
    ```

4. Add the class to the `@source inline(...)` line of `resources/css/letter.css`. The class is then in the stylesheet for the test, also when no letter view uses it.
5. Add a line of text with the class to `tests/Fixtures/Views/letters/fonts.blade.php`, and add the font names to the font test.
6. Use the class in a letter view, and run `bun run build`.
7. Run `composer test`.

For another weight or style of a family, such as `font-semibold`, add a font file and a `@font-face` rule. For a weight without a file, Chrome uses the nearest file and gives no error: `font-medium` prints as regular, and `font-semibold` prints as bold.

### Rules for Font Files

- Use static font files with TrueType outlines, one for each weight and style: TTF files, or WOFF2 files made from TTF files. Chrome embeds a variable font, and a font with CFF outlines (most OTF files), as a Type 3 font. The PDF text measurements then become wrong.
- Use only a font whose license allows a copy on your server. A font from Microsoft Office, such as Aptos, needs a server license. Keep a licensed font out of a public repository.
- Each letter page holds all the font files, about 350 KB together. The PDF holds only the fonts that the letter uses.
- Chrome prints a character that no bundled file has in a system font. That character can look different on each server.

### The Bundled Files

The bundled files are subsets of the static TTF files of the Inter 4.1 and JetBrains Mono 2.304 releases.

- They hold the Latin and Latin Extended characters. These include the letters of Malay, Turkish, Vietnamese, and the European languages that use the Latin script. Greek and Cyrillic are not included.
- They hold common symbols: currency signs, arrows, fractions, superscript and subscript digits, common mathematical signs, the circled numbers ① to ⑨, and marks such as ✓ and ●.
- They do not hold the checkbox marks ☐ and ☑, the heavy check mark ✔, or the circled numbers from ⑩. Chrome prints these in a system font.
- JetBrains Mono has fewer characters than Inter. For a character that JetBrains Mono does not have, mono text uses the Inter file.
- The files have no contextual alternates and no code ligatures, so the characters of -> and != print as typed.
- Mono text has no italic file. Chrome slants the regular file.

The fonttools command `pyftsubset` made each file. This is the command for the regular sans file:

```sh
pyftsubset Inter-Regular.ttf --output-file=regular.woff2 --flavor=woff2 --no-hinting \
    --name-IDs=0,1,2,3,4,5,6,7,8,9,11,12,13,14 \
    --layout-features+=tnum,pnum,case,zero,ordn,sups,subs,sinf --layout-features-=calt,liga \
    --unicodes=U+0000-024F,U+0259,U+02BB-02DD,U+0300-036F,U+1E00-1EFF,U+2000-206F,U+2070-209F,U+20A0-20C0,U+2100-22FF,U+2460-24FF,U+25A0-25FF,U+2600-27BF,U+FEFF,U+FFFD
```

The mono files use `--layout-features+=case,zero,ordn,sups,subs,sinf` in place of the first `--layout-features` option.

## Server Setup

Each server needs Node, Puppeteer, and Chrome 131 or later. Chrome 131 supports the CSS page margin boxes that the letters use.

- For local work, `composer setup` runs `bunx puppeteer browsers install chrome-headless-shell`. On a server, `deploy/install.sh` and `deploy/update.sh` install Chrome. They put it in the .cache/puppeteer folder of the app. `RenderPdf` uses that folder when it exists, so the web server user and the deploy user use the same Chrome. Without the folder, Puppeteer looks in its default folder, ~/.cache/puppeteer.
- Set the package variables in `.env` when the defaults do not fit: `LARAVEL_PDF_NODE_BINARY`, `LARAVEL_PDF_NPM_BINARY`, `LARAVEL_PDF_CHROME_PATH`, `LARAVEL_PDF_NODE_MODULES_PATH`, `LARAVEL_PDF_BIN_PATH`, and `LARAVEL_PDF_TEMP_PATH`.
- Set `LARAVEL_PDF_NO_SANDBOX` to true when Chrome runs as root or in a container.
- Install a font package on each server, for example `apt install fonts-liberation`. Chrome uses it for a character that the bundled letter fonts do not have. Without it, Chrome prints empty boxes for those characters. `fonts-liberation` holds Latin, Greek, and Cyrillic. For symbols or another script, install a package that holds them.
- A Word letter type needs LibreOffice or Gotenberg on each server. See [Word Documents](word-documents.md).
- Run `bun run build` before the first render. The letter page reads the built `resources/css/letter.css`.
- CI needs `poppler-utils` for the tests that read PDF text. `.github/workflows/tests.yml` installs it.

`RenderPdf` starts Chrome with the option `--font-render-hinting=none`. Without it, the headless Chrome on Linux puts each character on a whole pixel. The width of a line then differs from macOS, and a PDF reader can split a word into parts. With it, the character positions on Linux and on macOS are the same. An app that changes the PDF driver must set the same option in the new driver.

`RenderPdf` blocks every `http://` and `https://` request and turns off JavaScript. The page has a content security policy that allows only inline styles and data images. A letter cannot load a file or a URL.

`RenderPdf`, `RenderLetter`, `PrintManualLetter`, and `FillLetterTemplate` mark the letter data with `#[SensitiveParameter]`. A stack trace of a failed render then does not show the data in the frames of the kit. Keep the PHP setting `zend.exception_ignore_args=On` in production. Only that setting also hides the data in the frames of Laravel and other packages.

A Chrome render takes one to two seconds and runs inside the request. The `letters.preview` route allows 30 previews a minute for each user. A large batch must run in a queue that you write.

## Limits

- No `.docx` output.
- No email sending.
- No appended PDFs.
- No QR code. Apps add their own.
- No page-1-only HTML footer at the bottom of the page. Use an image.
- A render runs inside the request.
- A Word letter type has no kit letterhead. Put the letterhead in the Word template.
- A Word template cannot hold a table in a table.
- A Word conversion runs in the request.
- A Word preview needs a PDF that FPDI can read. The PDF of Gotenberg may fail.

## Rules

The names of the tests of the module. A failing test fails the build, so each rule is true.

### Domain

<!-- generated:test-rules path="tests/Feature/Domain/Shared/Letter" -->

### AssignReferenceNumber

- assigning twice gives one number
- two letters of one sequence get 1 and 2
- two organizations get separate sequences
- the key uses the signature profile, not the newest profile
- without a signer the key uses the printer organization
- a printer without an organization and no signer is refused
- the key does not change when the signer changes after the number
- an empty date becomes today
- a kept date stays
- manual numbering without a reference number is refused
- manual numbering keeps a typed reference number
- a yearly sequence starts again at 1 in the next year
- a stale second instance gets the first instance number
- a backdated letter takes the year of the day its number is given
- a number that repeats the reference of a deleted letter is refused and not used
- the key uses the organization of a deleted signature profile
- a letter that already has a reference number but no date gets today
- the first number calls the numbered hook once with the stored number, the source and the printer
- without a loaded source the numbered hook gets the source of the letter
- a reprint does not call the numbered hook
- a typed reference number at the print does not call the numbered hook
- a throw in the numbered hook at the print leaves no number and does not move the sequence
- a change that the numbered hook makes to the source stays, and the caller sees it
- a change that the numbered hook makes to the source rolls back when the hook throws after it
- a letter whose source no longer exists is refused, gets no number and does not move the sequence

### DeleteLetter

- deleting a letter soft deletes it
- the app deletes a letter of a type that users cannot delete by hand
- a delete in the current cycle records an undo
- a deleted number is not given again
- a delete after the cycle ended records nothing and keeps the number
- a delete of a typed reference number records nothing
- a delete of a letter of an unknown type records nothing

### PrintLetter

- a preview assigns no number and keeps nothing
- a preview of a dated letter uses its date
- a preview of an undated letter uses today
- a print assigns a number and does not mark a draft
- a print keeps the number of a reprint
- extra fields reach the view
- the date prints in the format and locale of the type
- the signer name and position come from the signature profile, also after the position is deleted
- the carbon copies print
- a letter with a letterhead prints its images
- a letter without a letterhead prints with none when none is found
- a letter without the letterhead option prints with none
- a deleted image in the letter data refuses the print
- a refused print assigns no number and no date and leaves the sequence
- a deleted image in the mapped data refuses the print and assigns no number
- the stored date is the date the data was built with
- a print stores the date it rendered
- a letter type mapping error is not reported as a deleted file
- a printer without a profile prints a letter with the letterhead option
- a kept print stores the bytes with the printer and time
- a type without kept prints stores nothing
- a preview of a type with kept prints stores nothing
- the file downloads and shows inline as a pdf
- a Word preview has the draft mark, no reference number, and keeps no print
- a Word print has no draft mark and its document holds the new number
- a Word reprint keeps its number
- a kept Word print stores the bytes it returns
- the signer, the carbon copies, and the signing block of the letter reach the Word document
- a failed Word conversion throws, keeps the number, and the retry uses it
- a real print keeps the downloaded bytes
- a real print numbers the items
- the print of a Word letter uses the template of its source

### PrintManualLetter

- a print writes one audit entry with the values
- a print logs the letterhead it printed
- a print writes its audit entry while activity logging is off
- a print keeps the trace id and the impersonator on its audit entry
- a print makes no letter row and does not move the sequence
- a preview writes no audit entry and marks the page as a draft
- a ticked group prints its section
- an unticked group prints no section
- an upload ends on the audit entry and its uuid is logged
- a print keeps the upload for the next print
- a preview keeps the upload out of the audit log
- a failed audit entry leaves no stored image
- an audit entry that an outer transaction rolls back leaves no stored image
- an image of the source stays on the source and its uuid is logged
- an image uuid of another owner is refused
- a missing required value is refused with a key for the part
- a signer without a position is refused
- a letter start logs the letter id
- a letter of another source or type is refused
- an image of the letter is copied onto the audit entry and stays when the letter image is replaced
- a failed audit entry leaves no copy of a letter image
- a missing required value is named by its label in the message
- a wrong table column value is named by the label of the column, without a row index
- a manual Word print writes its audit entry, logs no letterhead, and has no draft mark
- a manual Word preview writes no audit entry and has the draft mark
- a failed render hides the letter data in the frame of the print
- a print logs the table rows in the order of the input, also in a table inside a group
- an error in a table row of a print names the index of the input row
- a manual Word letter uses the template of its source, and a blank one the template for no source

### SaveLetter

- saving keeps the source, the type, the reference number, the date, and the carbon copies
- a signer makes one sign action
- a new signer replaces the actor of the one sign action
- no signer deletes the sign action
- a signer without a position is refused
- the unchanged signer who lost the position passes
- a signer with the id of an actor of another type is not the unchanged signer
- changing to a signer without a position is still refused
- a letter type that requires a signer refuses no signer
- a letter type that hides the signer refuses a signer
- computer signed forces the letterhead
- a letter type that is not allowed for the user is refused
- the app saves a letter of a type that users cannot create by hand
- a source that does not fit the letter type is refused
- the type of a saved letter cannot change
- the source of a saved letter cannot change
- bad extra values are refused and nothing is saved
- the image cleanup compares the images only with uuid values
- extra values are kept
- an extra image is stored in the letter images collection and its uuid is kept
- an extra image that is kept by uuid is not stored twice
- a refused save leaves no stored image and keeps the upload for a retry
- a saved letter deletes the upload of its extra image after the commit
- a save that an outer transaction rolls back keeps the upload
- a replaced extra image is deleted with its file
- a removed extra image is deleted with its file
- a failed cleanup query after the commit is reported and keeps the save
- a refused save keeps the extra image it would replace
- a failed image cleanup is reported and the refusal is thrown
- a typed reference number keeps the sequence key of the printer organization
- a typed duplicate reference number is refused
- a typed reference number of a deleted letter is refused
- the same typed reference number in another sequence passes
- a letter keeps its own typed reference number when saved again
- the sequence key does not change after the letter has a reference number
- a unique index error becomes a validation error
- automatic numbering ignores a typed reference number
- an override number is formatted by the letter type
- an override number above the counter is skipped by the counter
- an override number at or below the counter is accepted when no letter has it
- an override number that a letter has is refused
- a save that an outer transaction rolls back leaves no stored image and no letter
- two saves by one action that an outer transaction rolls back leave no stored image and the saved letter as it was
- an override number below 1 is refused
- clearing a typed reference number clears the sequence key
- a missing extra field is named by its label in the message
- a typed reference number at a save calls the numbered hook once with the stored number, the source and the user
- a second save and a changed reference number do not call the numbered hook
- a cleared reference number does not call the numbered hook, and the next reference number calls it again
- a save without a reference number does not call the numbered hook
- an override number at a save calls the numbered hook, and the later print does not
- a throw in the numbered hook at a save stores no new letter
- a throw in the numbered hook at a save keeps the saved letter unchanged
- a changed override number does not call the numbered hook again
- a save stores the table rows in the order of the input, also in a table inside a group
- an error in a table row names the index of the input row

### UploadSignedScan

- a new signed scan replaces the old one

### FindLetterhead

- the letterhead for the branch and department wins
- the branch letterhead wins over the department letterhead, and the department letterhead over the organization letterhead
- two departments with the same name in two branches get their own letterheads
- a placement without a branch or department matches only organization-wide letterheads
- no match gives null

### ResolveLetterhead

- the letterhead of the letter type wins
- the signer placement wins over the printer placement
- the printer placement is used without a signer
- the printer placement is used when the signer placement has no letterhead
- no match gives null

### SaveLetterhead

- saving keeps the placement, the name, and one header and one footer image
- a new header replaces the old one
- a header that is 2479 px wide is refused
- a second letterhead for the same placement gives a validation error
- a placement without a branch or department is unique too
- another placement, or a placement freed by a delete, is allowed
- saving a letterhead again keeps its own placement

### BuildLetterView

- a type that offers carbon copies prints the stored carbon copies
- a type that offers no carbon copies prints none, even when the letter has stored carbon copies

### FillLetterTemplate

- the reserved places fill with the reference number, date, signer name, and signer position
- a letter without a reference number, a signer, or a position fills them empty
- the file takes the reference number as its name, or the type key without one
- the signer name place can be left out when the signer is hidden
- the carbon copies block is kept once and the carbon copy block repeats for each carbon copy
- the carbon copies block is removed when there are no carbon copies
- the carbon copy block without a wrapper is removed when there are no carbon copies
- a type without carbon copies ignores the carbon copies of the letter
- a computer-signed print keeps the computer-signed block and removes the hand-signed block
- text, number, date, and choice fields fill their places
- a line break in a lines field becomes a Word line break
- a yes/no field fills with yes or no in the language of the type locale
- an empty optional value fills with an empty string
- extra fields fill their extra places
- HTML and a place in a value stay literal text
- an image fills its place with the size in the place and leaves no temporary file
- a WebP image is converted to PNG
- a fill that fails after an image is written leaves no temporary file
- an empty optional image fills nothing
- a list repeats its block for each item and an empty list removes the block
- a group block is kept once with its children when filled and removed when absent
- a group that holds a list and an image fills them inside the kept block
- a table repeats its row for each item and fills list and group columns
- HTML and a place in a table cell stay literal text
- an empty table removes its row and keeps the header row
- a template that does not fit the type is refused before the fill
- an optional-place type fills a template that leaves out a text field, a list, a group, a table, and an image
- a table whose first column place is absent fills by the next column
- a template that templates() does not list is refused

### RenderLetter

- a Blade letter renders through Chrome with the draft mark of a preview
- a Word letter fills its template and converts it without Chrome
- a Word preview has the draft mark in the language of the type
- a Word print has no draft mark
- a failed Word conversion throws
- a Word render leaves no temporary Word file, also when the conversion fails
- a real Word preview is a PDF with the letter text and the draft mark

### RenderPdf

- it renders a view to a pdf
- it marks a draft
- it formats dates in the letter locale and time zone
- it takes the text language from the letter locale without a language
- it renders the text in the given language and the date in the letter locale
- it restores the request language after a failed render in another language
- it prints html in letter data as text
- it uses the Chrome in the app folder when the folder exists
- it uses the default Chrome folder when the app folder has none
- it loads no local file
- it hides the view data in its own frame of the trace of a failed render

### StampDraftMark

- the stamped PDF keeps the page count and the size and orientation of each page
- the draft mark is drawn in upper case, rotated, on top of every page
- the draft mark is half transparent through an ExtGState, which raises the PDF version to 1.4
- on an A4 page the draft mark spans 60 percent of the page diagonal
- on a long page the rotated draft mark shrinks to stay inside the page
- a Malay draft mark is stamped on every page
- bytes that are not a PDF throw a runtime exception that wraps the FPDI error
- a draft mark without text throws
- a draft mark with no Windows-1252 form throws

### Letter

- carbon copies round-trip through the database
- a new letter has no carbon copies and no extra values
- the letter type comes from the registry
- extra values round-trip through the database
- the signature is the sign action
- a soft-deleted letter keeps its row and its source
- a reference number is unique within its sequence key while the letter is not deleted
- two letters without a sequence key cannot share a reference number
- a carbon copy that is not a carbon copy is refused
- a carbon copy array is stored as a carbon copy
- the factory makes a letter of the registered type
- the factory asks for a registered letter type
- the audit entry of a letter leaves out its sequence key and its sequence cycle

### LetterheadObserver

- a letterhead can have a branch and a department of its organization
- a letterhead cannot have a branch of another organization
- a letterhead cannot have a department of another organization
- a letterhead cannot move to a branch of another organization

### LetterPolicy

- each letter ability follows the source policy
- create reads the source from the unsaved letter
- print passes when the source allows view but not update
- the policy checks the given user, not the logged-in user
- a letter without a source passes no ability
- a letter whose source is gone passes no ability
- create without a type passes when the user may create one letter type of the source
- create without a type fails when the source has no letter type
- a letter type that is not allowed for the user passes only view and delete
- create without a type skips letter types that are not allowed for the user
- create fails for a letter type the user cannot save, with or without the type
- a letter of an unknown type passes only view, with view and update on the source, and delete, with update
- a letter type that users cannot create or delete by hand passes view, print, and update only
- create without a type skips letter types that users cannot create by hand
- create passes for a type that locks a required extra field only when its default fills the field
- create computes the extra defaults only for a type that locks a required extra field
- create refuses a type that locks the whole extra part when a required extra field has no default
- create does not compute the extra defaults when the source refuses the letter
- create refuses a type whose source class is not the class of the source

### LetterheadPolicy

- each ability needs its own letterhead permission
- another letterhead permission grants nothing

### Field

- it declares a field with a name, a type and children
- it chains optional and label without changing the original field
- it keeps the description through optional and label in any order
- it adds a description without changing the original field
- it names a described field only by its label
- it gives group, list and table rules with dot keys
- it refuses an image column in a table
- it refuses an image field in a group column of a table
- it gives table columns a rule under each row
- it requires the fields of a group only when the group is filled
- it lets an optional field stay empty
- it accepts only the declared options of a choice
- it accepts an image uuid of an owner
- it refuses an image uuid of another model
- it refuses a path as an image
- it accepts a temporary upload as an image
- it refuses a temporary upload larger than 10 MB
- it treats a group with only empty children as absent
- it still requires the children of a filled group
- it refuses a temporary upload that is not an image
- it refuses a malformed uuid as an image
- it refuses an svg as an image
- it refuses an invalid table row
- it refuses a wrong number, date or yes-no value
- it names each rule key by the label of its field, or by its name
- it gives a name to every key that has a rule
- it names a table column and a group member by their own label, not by a path
- it keeps acronyms and names in a field name
- it keeps a name in the first word of a message
- a label written with a translation follows the page language
- it names an image field by its label in its messages

### LetterData

- it reads declared values by name
- it returns null for an empty optional field
- it keeps line breaks in lines
- it reads an empty group as null and a filled group as letter data
- it reads a table as a list of letter data
- it throws for an undeclared name
- it turns an image uuid into a data uri and keeps the uuid in the array
- it turns a temporary upload into a data uri
- it turns the data into an array that json can store
- it refuses the image uuid of another model
- it refuses an image uuid when there is no owner
- it refuses an svg image
- it refuses a temporary upload that is not a raster image
- it refuses to store the data of a temporary upload
- it stores an empty image as null
- it stores an empty table as an empty list
- it passes the media owners to the fields of a group

### LetterPlaces

- an empty template misses exactly the main reserved places
- a template with the required reserved places fits
- a template with every optional reserved place fits
- a missing reference number, date, or signer name place fails
- the signer name place is optional when the signer is hidden
- the carbon copy places are required when the type offers carbon copies
- the carbon copy places are not places of a type without carbon copies
- the computer-signed and hand-signed blocks are optional when the type does not offer computer signing
- the computer-signed and hand-signed blocks are required when the type offers computer signing
- a place the kit does not fill fails
- an optional block start without its end fails
- an optional block end without its start fails
- a field block start without its end fails
- a field block end without its start fails
- a block end before its start fails
- a block start that appears twice fails
- a block end that appears twice fails
- a group child place outside its group block fails
- a carbon copy name outside the carbon copy block fails
- a list item outside its list block fails
- a child place inside its block may appear more than once
- each field maps to its places and every field place is required
- a template with every field place fits, with an image size in the image place
- a size on a place that is not an image fails
- a missing place of an optional field fails
- a missing table column place fails
- a missing extra field place fails
- a field with a reserved name is refused
- a table column that is a table is refused
- the check names the type key and every problem
- a type that does not require every field place fits a template without field places
- a missing reserved place fails when field places are optional
- the carbon copy block stays required when field places are optional
- an unknown place fails when field places are optional
- a child place without its block fails when field places are optional
- a block start without its end fails when field places are optional
- a block end before its start fails when field places are optional
- a problem names the template file when the type has several templates
- the templates of an optional-place type together hold every field place
- a field place that no template holds fails
- a list block without its item place fails when field places are optional
- a group block with only fixed text fits when field places are optional
- a list block without its item place fails in a type that requires every field place

### LetterType

- it turns the mapping into validated letter data
- it refuses undeclared letter data
- it refuses missing letter data
- it reads an optional field that the mapping leaves out as null
- it refuses a value that fails its field rule
- it maps letter abilities to source abilities
- it has safe defaults
- a letter type fills no extra field by default
- the label is the headline of the config key by default
- a letter type can override its label
- it names a group member by its label when a value fails its rule
- a letter type formats a date in its format and locale
- the numbered hook changes nothing by default
- a preview and a manual letter do not call the numbered hook
- the base signer query has the users with a position in the organization of the printer, by name
- the base signer query across organizations has the users with a position in every organization
- the base signer query has no user for a printer without an organization, unless across organizations
- a letter type without an override keeps the signers with a source

### LetterTypes

- it lists every configured letter type by key
- it finds a letter type by key
- it refuses an unknown key
- it gives the config key of a letter type
- it gives the config key of a letter type that the container swaps for a subclass
- it returns only the letter types of the given source

### ReferenceSequence

- the key joins its parts with a colon
- a key part that is not a string or an int is refused
- the first number registers the sequence with its reset and recorded undos
- numbers count up within one key
- a reserved number above the counter is never given
- a reserved number at or below the counter changes nothing
- a released number in the current cycle is recorded and not given again
- releasing a number twice records one undo
- a released number of an ended cycle records nothing
- a released number after the cycle ended but before the next number records nothing
- releasing a number of an unknown sequence does nothing
- a sequence with other settings is registered again with recorded undos and its reset
- a yearly reset happens once when the app time zone is not UTC on PostgreSQL

### WordLetterType

- a Word letter type has no view
- a Word letter type has no kit letterhead and offers none
- a Word letter type resolves no letterhead even when the letter asks for one

### WordLetterTemplates

- the kit example Word template fits its letter type
- the Word template of each registered Word letter type fits its letter type
- the committed kit example Word template has the places that its generator writes
- a fill of the kit example leaves no unfilled place and keeps only the signing block of the print
- each template of a type that requires every field place must hold every field place
- the templates of an optional-place type fit when together they hold every field place
- a field place that no template of an optional-place type holds fails the check
- a type with the default reports a missing field place once
- a type whose templates() lists no template fails the check

<!-- /generated:test-rules -->

### Letter Components

<!-- generated:test-rules path="tests/Feature/Views/Components/Letter" -->

### CopyFields

- the add and remove buttons change the rows in the browser
- the error of a carbon copy row shows one time, on its row
- the error of the carbon copy list shows one time, under the rows
- the carbon copy rows follow a disabled card, and an explicit disabled on the rows wins

### DataFields

- each field type renders its input bound to the prefix and the name
- a choice lists its options
- an image renders the file upload bound to the field
- a label comes from the field, or from its name
- each field type shows its description under its label
- the description of a field stands between its label and its input
- a description with HTML shows as plain text
- a field without a description prints no description element
- a described table column shows its description in each row
- an optional field with a description shows the text and no required mark
- an optional field is not marked required
- a required field inside a group or a table row is marked required
- a locked field is disabled and the others are not
- a locked field of every type is disabled
- a locked image upload is disabled
- a locked group disables the fields inside it
- a group switch is bound to the groups key and shows the fields only when on
- a list renders one input and one remove button for each row, and an add button
- a table renders the columns of each row bound to the row index
- the add and remove buttons change the property in the browser
- a locked list or table has no add or remove buttons
- the error of a list row or a table cell shows one time, on its row
- the error of a list or a table itself shows one time, under the rows
- the delete button of a list row or a table row does not shrink
- the error of a group shows one time, at its group

### Page

- it refuses an html first header with an html header
- it refuses an html first footer
- it refuses an image that is not a data uri
- it prints a first page image header and footer on page 1 only
- it prints an every page image header and footer on each page at full width
- it prints an html header and footer on each page
- it keeps body text clear of an html header and footer
- it prints page numbers as page of pages
- it prints the text and the page number in the bundled fonts only
- it prints the page number in the bundled font when the body has no regular text

<!-- /generated:test-rules -->

### Manual Letter Page

<!-- generated:test-rules path="tests/Feature/Pages/System/Letters" -->

### Compose

- users without system.letters.compose cannot open the page
- users with system.letters.compose can open the page
- a user without the permission cannot run an action
- the type list shows the label of each letter type
- a blank start gives empty fields
- a source start fills the mapping
- a source start without the view ability of the source is refused
- the source picker lists only sources the system administrator can view, found by id or name
- a source id or a search that does not fit the key type is not sent as a key
- a search that is a valid uuid is not sent as a key, because a letter source has an integer key
- a letter start fills the print details and the extra values of the letter
- a letter start keeps the group columns of a table, from the source data and from the letter
- a print downloads the letter and writes one audit entry, no letter row, no mark
- an unreadable letter is an error on the type
- a preview downloads a draft and writes no audit entry
- a ticked group prints its section and an unticked one does not
- a group that is on with no filled child is refused
- a missing required value shows an error on its field
- an upload ends on the audit entry
- the same upload prints again after a fix
- a signer must have a position and be in the list
- a blank start lists the signer that the source leaves out, and a source or a letter start does not
- a change of the source builds the signer list again and refuses a signer that it leaves out
- a required signer is checked
- a system administrator without an organization can pick a signer and print a type that needs one
- a system administrator can pick staff and departments of another organization
- a type that offers no carbon copies hides the fields and prints none
- a letter start keeps a saved signer from another organization
- a source that stops being viewable after the start cannot be printed
- a letter id of another source is not found
- an empty letter id is ignored
- the source cannot be set from the browser
- the source picker skips sources that cannot be viewed until it finds enough
- the browser does not block a submit that the server rules decide

<!-- /generated:test-rules -->

### Other Tests

These files test the letters table, the letter modal, the preview route, and the letterhead components:

- `tests/Feature/Livewire/DataTables/LetterDataTableTest.php`
- `tests/Feature/Livewire/Components/LetterModalTest.php`
- `tests/Feature/Http/Controllers/LetterPreviewControllerTest.php`
- `tests/Feature/Views/Components/LetterTest.php`
- `tests/Feature/Views/Components/LetterheadTest.php`
- `tests/Feature/Livewire/DataTables/Internal/Organization/LetterheadDataTableTest.php`
- `tests/Feature/Pages/Internal/Controls/Organization/LetterheadModalTest.php`
- `tests/Browser/LetterDataFieldsTest.php`
