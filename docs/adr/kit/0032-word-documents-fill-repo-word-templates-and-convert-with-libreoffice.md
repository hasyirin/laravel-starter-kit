# Word Documents Fill Repo Word Templates and Convert With LibreOffice

The kit makes a Word document from a Word template. It fills the named places of the template with PhpWord, then gives the result as a Word file or converts it to a PDF with LibreOffice. It can also join several Word documents into one PDF. A Word template is a file in the app's repository that a developer changes, so the output can match a form that a client gives as a Word file without a rewrite in Blade. A Word document is not a letter: letters still render from Blade with headless Chrome, as [kit ADR-0011](0011-letters-render-from-blade-with-headless-chrome.md) says. This replaces the rejected option "Word templates converted by LibreOffice" in that ADR, for Word documents only.

Before this, two apps each kept their own copy of a Word template class, and the copies had already become different.

## Considered Options

- **Word templates as a second way to render a letter type**: rejected for now. A letter type in Word would need the reference number, the signer, the carbon copies, the draft mark, and the letterhead in Word too.
- **Word templates that staff upload at run time**: rejected. A template in the repository is reviewed and tested with the code that fills it.
- **Only `soffice` on the server, or only Gotenberg**: rejected. The kit has both engines behind one config key, word.driver, with `soffice` as the default. An app with no Docker uses `soffice`, and an app that already runs Gotenberg for PDFs uses it for Word documents too.
- **Bundled fonts, as for letters in [kit ADR-0018](0018-letters-bundle-their-fonts-in-one-folder-for-each-family.md)**: rejected. Gotenberg cannot use them without a custom image. The author of a Word template embeds its fonts in the file instead.

## Consequences

- An app that uses Word documents needs LibreOffice on each server, or a Gotenberg service. An app that does not use them needs neither.
- PhpWord has the LGPL-3.0 licence. The kit uses it as an unchanged Composer package, so the kit and its apps keep their own licences. An app must not copy or change the PhpWord source in its own code.
- Each `soffice` run uses its own profile folder, so two conversions at the same time do not collide. The `soffice` engine joins PDFs with FPDI, and the Gotenberg engine joins them in its own request.
- A Word template with no embedded fonts gets other fonts on a server without them, and its lines and pages can break in other places.
- The kit escapes each value and throws when a named place stays unfilled. Only a raw value puts Word XML into a template.
- Remote content in a Word template is not a risk only while templates stay repository files. A change to templates that users upload must look at this again.
