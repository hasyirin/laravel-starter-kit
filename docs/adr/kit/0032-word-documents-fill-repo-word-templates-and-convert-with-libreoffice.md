# Word Documents Fill Repo Word Templates and Convert With LibreOffice

The kit makes a Word document from a Word template. It fills the named places of the template with PhpWord, then gives the result as a Word file or converts it to a PDF with LibreOffice. It can also join several Word documents into one PDF. A Word template is a file in the app's repository that a developer changes, so the output can match a form that a client gives as a Word file without a rewrite in Blade. This replaces the rejected option "Word templates converted by LibreOffice" in [kit ADR-0011](0011-letters-render-from-blade-with-headless-chrome.md).

A letter type can also render from a Word template. Such a type is a Word letter type. Clients give their letters as Word forms too, so a Word letter type keeps the client's form without a rewrite in Blade, and the letter still gets its reference number, signer, carbon copies, kept prints and signed scans from the kit.

Before this, two apps each kept their own copy of a Word template class, and the copies had already become different.

## Considered Options

- **Word templates as a second way to render a letter type**: accepted. It was rejected at first, because a letter type in Word needs the reference number, the signer, the carbon copies, the draft mark, and the letterhead in Word too. The decisions under "Word letter types" below answer each of these.
- **A letter type with both a Blade view and a Word template**: rejected. Each letter type has one renderer, so two outputs of one type cannot become different.
- **A `.docx` output of a letter**: rejected. A letter is a PDF. Staff could change a `.docx` letter after its print, and the kept print would then not match.
- **A draft place in the Word template**: rejected. Each template author would have to add it, and a template without it would print a preview that looks final.
- **Word templates that staff upload at run time**: rejected. A template in the repository is reviewed and tested with the code that fills it.
- **Only `soffice` on the server, or only Gotenberg**: rejected. The kit has both engines behind one config key, word.driver, with `soffice` as the default. An app with no Docker uses `soffice`, and an app that already runs Gotenberg for PDFs uses it for Word documents too.
- **Bundled fonts, as for letters in [kit ADR-0018](0018-letters-bundle-their-fonts-in-one-folder-for-each-family.md)**: rejected. Gotenberg cannot use them without a custom image. A template author can embed fonts in the file. Embedded fonts are optional.

## Consequences

- An app that uses Word documents or Word letter types needs LibreOffice on each server, or a Gotenberg service. An app that does not use them needs neither.
- PhpWord has the LGPL-3.0 licence. The kit uses it as an unchanged Composer package, so the kit and its apps keep their own licences. An app must not copy or change the PhpWord source in its own code.
- Each `soffice` run uses its own profile folder, so two conversions at the same time do not collide. The `soffice` engine joins PDFs with FPDI, and the Gotenberg engine joins them in its own request.
- A Word template with no embedded fonts uses the fonts of the server. Its lines and pages can break in other places on another machine.
- The kit escapes each value and throws when a named place stays unfilled. Only a raw value puts Word XML into a template.
- Remote content in a Word template is not a risk only while templates stay repository files. A change to templates that users upload must look at this again.

### Word letter types

- A letter type renders from a Blade view or from a Word template, never both. The choice is in code. All other parts of a letter type stay shared: the fields, the letter data, the signer rule, the numbering and reference numbers, kept prints, signed scans, and the policies.
- The templates of Word letter types are in the app's resources/templates/letters folder.
- The template author places the whole letter, the frame included. The kit does not wrap a Word template in a frame. The kit fills reserved places and the places of the type's fields.
- The letterhead is in the Word template, in its header. A Word letter type has no letterhead choice and no kit letterhead.
- The kit stamps the draft mark onto the converted PDF of each preview with FPDI. A template has no draft place.
- The output is a PDF only.
- A Word letter type uses the same render path as a Blade letter type. A preview and a print run in the request, with the same limits as for a Blade letter type. A batch runs in a queue that the app writes. The kit handles a failed Word conversion as it handles a failed PDF render.
- Reserved places and field places use the same case as the field names (camelCase), for example `${referenceNumber}`, `${date}`, `${signerName}` and `${signerPosition}`. The date uses the type's date format and locale. An empty optional value fills with an empty string. A letter with no reference number, for example a preview, fills `${referenceNumber}` with an empty string.
- One template serves both ways of signing, with two optional blocks. The kit keeps the computer-signed block when the print is computer-signed, and removes it otherwise. It keeps the hand-signed block, which holds the space for a hand signature, when the print is not computer-signed. If a Word letter type offers the computer-signed choice, its template must have both blocks. A template that prints one way only can use fixed text and no blocks.
- Carbon copies are an optional repeating block for the carbon copy names, in an optional outer block that holds a heading. If a Word letter type offers carbon copies, the repeating block is required. With no copies, the kit removes both blocks.
- A Word letter type can have several templates and choose one by the letter source. The app lists all of them, so the kit test checks each one.
- A type can let its templates leave out field places. The reserved places stay required, and each field place must be in at least one template.
- Each field type maps to Word places in one documented way: [docs/modules/letters.md](../../modules/letters.md) has the mapping.
- A kit test opens the template of each Word letter type and fails on a place that the kit does not fill, or on a required place that is missing. The fill runs the same check.
- The free FPDI parser cannot read a PDF with compressed object streams. The `soffice` output can be read. A Gotenberg output may use object streams, and then a preview of a Word letter type fails.
