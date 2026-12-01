# Word Documents

The kit makes Word documents from Word templates. A Word template is a Word file in the repository with named places. The app fills the places with PhpWord. The result is a Word document. The app gives it as a Word file, or converts it to a PDF with LibreOffice. See `docs/adr/kit/0032-word-documents-fill-repo-word-templates-and-convert-with-libreoffice.md` for the reasons.

A Word document is not a letter. It has no reference number, no signer, and no carbon copies. For a letter, see [Letters](letters.md). Use a Word document when a client gives the form as a Word file.

A letter can also come from a Word template. A Word letter type makes a letter, not a Word document. It has a reference number, a signer, and carbon copies. See [Write a Word Letter Type](letters.md#write-a-word-letter-type).

## Requirements

An app that makes PDFs from Word documents needs one of these:

- LibreOffice on each server. The `soffice` command must run there.
- A Gotenberg service.

An app that makes only Word files needs neither. An app that does not use Word documents needs neither.

If the app uses the soffice engine, install LibreOffice. On Debian or Ubuntu, install the package libreoffice-writer-nogui. CI installs the same package. The scripts in `deploy/` do not install it.

```bash
sudo apt install libreoffice-writer-nogui
```

On macOS, run `brew install --cask libreoffice`. Then set `WORD_SOFFICE_BINARY` to the soffice file inside the LibreOffice app:

```dotenv
WORD_SOFFICE_BINARY=/Applications/LibreOffice.app/Contents/MacOS/soffice
```

## Make a Word Template

Keep the Word templates in the folder resources/templates. Make the folder when the app needs it.

### Places

A place is a name in the text of the Word template: `${name}`. The name is the key that the app gives when it fills the template.

- Type each place in one go. If you fix a typo in the middle of a place, Word can split the place into parts. PhpWord joins most split places when it opens the template, but not all. Delete the place and type it again in one go.
- A place must be in the main text, a header, or a footer. A place in a footnote is not checked and is not filled. If the value of a place in a field code has a line break, the Word document is broken.

### Table Rows

Put all the places of a row in one row of the table. `rows()` repeats that row for each item.

### Blocks

A block repeats its content. Mark it with `${name}` before the content and `${/name}` after the content.

- Put a block in the main text of the Word template, not in a header or footer. A block in a header or footer keeps its markers, so `fill()` throws a `LogicException`.
- Put each marker alone in its own paragraph.
- `blocks()` repeats the content only. The two marker paragraphs go away.
- A place in the content gets its value from each copy.

### Image Places

An image place holds the name and the size: `${crest:60:60}`. The app fills it with `image('crest', $path)`. Give the name without the size.

### Example

The kit example is `tests/Fixtures/Word/example.docx`. It holds these places: `${title}`, `${body}`, `${item}`, `${amount}`, `${note}` with `${/note}`, `${text}`, and `${crest:60:60}`.

The kit example of a Word letter type is `tests/Fixtures/Support/WordNoticeLetter.php`. Its template is `tests/Fixtures/Word/letters/notice.docx`. See [Kit Example](letters.md#kit-example).

## Fonts

Embedding the fonts in the Word template is optional. A template without embedded fonts uses the fonts of the server. Lines and pages can then break in other places on another machine.

In Word:

1. Open File, then Options, then Save.
2. Turn on Embed fonts in the file.

In LibreOffice Writer:

1. Open File, then Properties, then Font.
2. Turn on Embed fonts in document.

As a fallback, install the fonts on the server. The kit example embeds the font Inter. `tests/Feature/Domain/Shared/Word/ExampleTemplateTest.php` checks this.

## Fill a Template

Open the template with `WordTemplate::open()`. Call the methods that fill its places. Then call `fill()`.

```php
use App\Domain\Shared\Word\Support\WordTemplate;

$file = WordTemplate::open(resource_path('templates/purchase-order.docx'))
    ->values(['title' => 'Purchase Order', 'body' => $body])
    ->rows('item', $order->items->map(fn (Item $item): array => [
        'item' => $item->name,
        'amount' => number_format($item->amount, 2),
    ])->all())
    ->blocks('note', [['text' => 'Pay in 30 days.']])
    ->image('crest', resource_path('images/crest.png'))
    ->fill('purchase-order');
```

| Method                                  | What it does                                                                                           |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `open($path)`                           | Opens a Word template. It refuses a missing file and a file that is not a Word file.                   |
| `values($values)`                       | Fills places from a map of name to value.                                                              |
| `rows($place, $rows)`                   | Repeats the table row that holds `$place`, once for each row of values. An empty list removes the row. |
| `blocks($name, $copies)`                | Repeats the block `$name`, once for each map of values. An empty list removes the block.               |
| `image($place, $path, $width, $height)` | Fills an image place. The path must be a local file. The size is optional.                             |
| `places()`                              | Returns the names of the places in the main text, the headers, and the footers.                        |
| `fill($name)`                           | Returns a `WordFile`. The name becomes the slug of the file name.                                      |

### Values

A value is a string, an int, a float, a `Stringable`, a `RawXml`, or null. Null fills the place with nothing.

The template refuses a date, a bool, and an array. Format a date as text first. Use the preferences of the user, for example `Preferences::current()->date($order->ordered_at)`.

The template escapes each value. A value cannot make a new place. A line break in a value becomes a Word line break. This holds for `values()`, `rows()`, and `blocks()`.

`RawXml` puts Word XML into the template. It has no escaping. Never put user text in it. A `RawXml` value cannot hold a line break. Write the Word XML for the break.

The value starts inside the text of a run. The place's own closing tags close the last run. To add a bold run, close the current text and run first.

```php
use App\Domain\Shared\Word\Support\RawXml;

$template->values(['body' => new RawXml('</w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>Paid')]);
$template->values(['body' => new RawXml('Line one</w:t><w:br/><w:t>Line two')]);
```

Do not turn on the output escaping setting of PhpWord. The template already escapes each value, so the text gets escaped twice.

### Images

`image()` takes the path of a local image file. The width and the height are optional pixel sizes.

- The width and the height of the call win over the size in the place.
- A number without a unit is pixels.
- With no size in the call or in the place, PhpWord uses a box of 115 by 70 pixels.
- The image keeps its aspect ratio and fits inside the box, unless the place has `f` after the width and the height. An example is `${crest:60:60:f}`. The values `false` and `-` also turn the ratio off as the third part. The case does not matter.
- A width or a height of 0 or below in the call throws an `InvalidArgumentException`.

The file must be a valid image. PhpWord fails on a file that is not an image. The failure comes in `image()`, not in `fill()`. Check each upload before you pass it.

### Rules

- `open()` throws an `InvalidArgumentException` for a missing file or a file that is not a Word file. A zip without the main part of a Word file is not a Word file. The main part name comes from [Content_Types].xml, so a file with the main part document2.xml works.
- `open()` throws a `LogicException` while the PhpWord output escaping setting is on.
- `fill()` throws a `LogicException` when a place stays unfilled. For an optional place, give an empty string.
- A second `fill()` on one template throws. Open the template again for another Word document.
- A number that is not finite, for example NAN or INF, throws an `InvalidArgumentException`.

## Outputs

`fill()` returns a `WordFile`. It has two methods:

- `download()` sends the file as a download.
- `inline()` sends the file for the browser to show.

To make a PDF, use `ConvertWordToPdf`.

```php
use App\Domain\Shared\Word\Actions\ConvertWordToPdf;

$pdf = ConvertWordToPdf::make()->execute('purchase-order', $first, $second);

return $pdf->download();
```

`execute()` takes a name and one or more `WordFile` objects. It joins them into one PDF in one call. The result is a `PdfFile`. It has the same `download()` and `inline()` methods.

The app stores the content when it needs to keep a file. The kit stores nothing.

On the `soffice` engine, the joined PDF keeps the pages only. Links and bookmarks can be lost.

## Engines and Config

`config/word.php` holds the settings.

| Key                       | Environment variable      | Default   | Meaning                                 |
| ------------------------- | ------------------------- | --------- | --------------------------------------- |
| `word.driver`             | `WORD_DRIVER`             | `soffice` | The engine: `soffice` or `gotenberg`.   |
| `word.timeout`            | `WORD_TIMEOUT`            | 120       | The seconds that a conversion can take. |
| `word.soffice.binary`     | `WORD_SOFFICE_BINARY`     | `soffice` | The command of LibreOffice.             |
| `word.gotenberg.url`      | `WORD_GOTENBERG_URL`      | none      | The URL of the Gotenberg service.       |
| `word.gotenberg.username` | `WORD_GOTENBERG_USERNAME` | none      | The user name for basic authentication. |
| `word.gotenberg.password` | `WORD_GOTENBERG_PASSWORD` | none      | The password for basic authentication.  |

### The Gotenberg URL

The engine takes the URL and the credentials from one place only.

- If `word.gotenberg.url` is set, the engine uses it with its own user name and password. It does not use the credentials of `laravel-pdf`.
- If `word.gotenberg.url` is not set, the engine uses `laravel-pdf.gotenberg.url` with `laravel-pdf.gotenberg.username` and `laravel-pdf.gotenberg.password`. The URL of `laravel-pdf` has the default http://localhost:3000.

The engine sends basic authentication only when both the user name and the password are set.

Keep the credentials out of the URL. Put them in the user name and password settings. A connection error can show the URL.

### The soffice Engine

Each run has its own work folder in storage/framework/word, with its own LibreOffice profile. Runs at the same time do not collide. The engine deletes the work folder after the run.

If a conversion times out, a LibreOffice child process can stay running. Check the server for such processes.

## Errors

A failed conversion throws `WordConversionFailed`. These cases exist:

- The `soffice` command is missing, or the process fails to run.
- The conversion takes longer than `word.timeout`. Both engines have this case.
- The `soffice` engine cannot write its work folder or the Word documents. This is a disk case.
- `soffice` exits with an error code.
- `soffice` writes no PDF for a Word document.
- The output is not a PDF.
- The engine cannot join the PDFs.
- Gotenberg answers with an HTTP error status.
- The app cannot connect to Gotenberg.
- No Gotenberg URL is set.

Two cases throw another exception:

- A call with no Word documents throws an `InvalidArgumentException`.
- An unknown `word.driver` throws a `LogicException`.

The message can show storage paths. Do not show it to end users.

The input must be Word documents that `WordTemplate` made. For other content, `soffice` can convert without an error.

## Limits

- A conversion runs inside the request. For a batch, use a queue that you write.
- Word templates are files in the repository. Staff cannot upload them. See the ADR above.

## Rules

The names of the tests of the module. A failing test fails the build, so each rule is true.

<!-- generated:test-rules path="tests/Feature/Domain/Shared/Word" -->

### ConvertWordToPdf

- one Word document gives one PDF file
- several Word documents go to the engine in order
- the PDF file takes its name from the given name, with a fallback
- a conversion with no Word document is refused
- the Word engine is soffice by default
- the Word engine is Gotenberg for the gotenberg driver
- an unknown Word driver is refused
- a real conversion joins filled Word documents into one PDF with the embedded font

### GotenbergEngine

- gotenberg sends the documents to the LibreOffice route with merge and ordered names
- gotenberg uses the configured timeout
- gotenberg uses the laravel-pdf URL and credentials when word has no URL
- gotenberg uses the laravel-pdf URL and credentials when the word URL is an empty string
- gotenberg uses only its own credentials when word has a URL
- gotenberg sends no basic auth when a credential is missing
- gotenberg refuses an empty list of documents
- gotenberg fails on a response that is not successful
- gotenberg fails on a connection error
- gotenberg fails when the body is not a PDF
- gotenberg fails when no URL is configured

### SofficeEngine

- soffice runs once for all documents
- each soffice run has its own profile folder
- soffice uses the configured binary and timeout
- soffice returns the PDF of one document unchanged
- soffice joins several documents in order and keeps each page size
- soffice refuses an empty list of documents
- soffice fails on a non-zero exit
- the soffice exit message names the exit code and the error output
- the soffice exit message keeps only the first 500 characters of the error output
- soffice fails when it times out
- soffice fails when an output file is missing
- soffice fails when the output is not a PDF
- soffice fails when a PDF to join cannot be read
- soffice fails when the binary does not exist
- soffice removes its folder after success and failure
- soffice converts documents in order when the list has other keys
- soffice encodes the profile folder as a file URL
- soffice fails when it cannot make its work folder
- soffice fails and removes its work folder when it cannot write a document

### ExampleTemplate

- the example Word template embeds its fonts
- the example Word template has every place the docs use

### WordTemplate

- a value fills its place
- a document without a name gets the fallback name
- numbers and stringable values fill places
- XML characters in a value print as text and the document stays valid XML
- a line break in a value becomes a Word line break
- a value cannot form a new place for a later value
- a dollar sign in a value cannot form a new place for a later value
- a control character in a value does not break the document
- invalid UTF-8 in a value does not break the document
- a raw value inserts Word XML
- a raw value with a line break is refused
- a date is refused
- a value that is not text or a number is refused
- a number that is not finite is refused
- null and an empty string fill a place
- rows copy a table row and fill each copy
- rows accept a list with other keys
- an empty row list removes the row
- a date in a row is refused
- blocks copy a block and fill each copy with escaped values and line breaks
- an empty block list removes the block
- a bool in a block is refused
- an image fills its place
- an image path that is not a local file is refused
- an image size of zero or below is refused
- places lists every place in document order with its image size and block ends
- an unfilled place throws and names it
- an unfilled block throws
- an unfilled image place throws
- a missing template file is refused
- a template whose main part has another name opens and fills
- a template that is not a Word file is refused, is kept, and leaves no temporary file
- a processor that cannot copy the template leaves no temporary file
- a template cannot open while PhpWord escapes output
- the temporary file is gone after a fill
- the temporary file is gone after a fill with unfilled places
- a second fill throws
- a template that refuses a value leaves no temporary file
- a template with an image that is never filled leaves no temporary file once released
- a template that is never filled leaves no temporary file once released

<!-- /generated:test-rules -->
