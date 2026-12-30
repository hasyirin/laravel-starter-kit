# Next Version

This file lists the work for the kit changes that have no version yet. At the release, it gets the name of the version.

## The App Records Its Side of the Kit in docs/kit.md

Who: every app.

Do:

1. Read the rules at the top of `docs/kit.md`, and fill its tables from now on.
2. If the app already has its own list of kit issues, move the list to the Kit Issues table of `docs/kit.md`. Then remove the old file.
3. If the app already has its own `docs/kit.md`, keep the headings and tables of the kit file, and move the rows of the app into them.

## Letter Action Classes Are in Group Folders (#134)

Who: an app that names a letter Action class of the kit, or that has its own classes in app/Domain/Shared/Letter/Actions.

The letter Action classes of the kit moved from the namespace App\Domain\Shared\Letter\Actions to three group namespaces below it. Their tests moved to the same group folders below tests/Feature/Domain/Shared/Letter/Actions. The class names stay the same.

| Classes | Old namespace | New namespace |
| --- | --- | --- |
| `SaveLetterhead`, `DeleteLetterhead`, `FindLetterhead`, `ResolveLetterhead` | App\Domain\Shared\Letter\Actions | App\Domain\Shared\Letter\Actions\Letterhead |
| `RenderLetter`, `RenderPdf`, `BuildLetterView`, `FillLetterTemplate`, `StampDraftMark` | App\Domain\Shared\Letter\Actions | App\Domain\Shared\Letter\Actions\Rendering |
| `SaveLetter`, `DeleteLetter`, `PrintLetter`, `PrintManualLetter`, `AssignReferenceNumber`, `UploadSignedScan` | App\Domain\Shared\Letter\Actions | App\Domain\Shared\Letter\Actions\Letter |

Do all steps in the merge, before the merge commit:

1. Merge the kit with `git merge --no-commit`. Resolve the conflicts, and stage every file with `git add -A`. The command in step 2 reads only the files that git knows. Do not stage again until step 5.
2. Run this command in the root folder of the app. It changes each old name to the new name, in code, strings, PHPStan baselines, and paths. It does not change the files in `docs/upgrades`. A second run changes nothing.

   ```bash
   git grep -lzE 'Shared(\\+|/)Letter(\\+|/)Actions' -- . ':!docs/upgrades' | xargs -0 -r perl -pi -e 's{Shared(\\{1,4}|/)Letter\1Actions\1(?=(?:SaveLetterhead|DeleteLetterhead|FindLetterhead|ResolveLetterhead)(?:Test)?\b)}{Shared$1Letter$1Actions$1Letterhead$1}g; s{Shared(\\{1,4}|/)Letter\1Actions\1(?=(?:RenderLetter|RenderPdf|BuildLetterView|FillLetterTemplate|StampDraftMark)(?:Test)?\b)}{Shared$1Letter$1Actions$1Rendering$1}g; s{Shared(\\{1,4}|/)Letter\1Actions\1(?=(?:SaveLetter|DeleteLetter|PrintLetter|PrintManualLetter|AssignReferenceNumber|UploadSignedScan)(?:Test)?\b)}{Shared$1Letter$1Actions$1Letter$1}g'
   ```

3. If the app has its own classes in app/Domain/Shared/Letter/Actions, move each one with `git mv` to the group folder that fits it. Move its test to the same group folder below tests/Feature/Domain/Shared/Letter/Actions. Change the namespace of the class to the namespace of that folder. The class used kit classes without a `use` line, because they were in the same namespace. Add a `use` line for each kit class that is now in another group. Then change the imports of the moved classes in the rest of the app.
4. Fix by hand what the command cannot fix:
   - A grouped import with braces, such as use App\Domain\Shared\Letter\Actions\{SaveLetter, RenderPdf};. Split it, or give each class its new namespace.
   - An own class of the app that stays in the old namespace and uses a kit class without a `use` line. Add the `use` line.
   - A class name that the code builds from parts at run time.
5. Run Pint on the PHP files that steps 2 to 4 changed, so the imports are in order again. The command leaves out the files of the merge and the Blade views:

   ```bash
   git diff -z --name-only --diff-filter=d -- '*.php' ':!*.blade.php' | xargs -0 -r vendor/bin/pint
   ```

6. Run `composer types:check` and the tests. PHPStan finds a class name that is still old.
7. Stage every file with `git add -A`, and make the merge commit.

## Form Buttons Stack on a Phone (#72)

Who: an app with its own dialogs or forms, or with its own phone classes on footer buttons.

Below `sm`, the actions of every Flux card footer stack at full width. From `sm` up, nothing changes. The buttons keep the order of the source, so put the main button last. A button inside a dialog, a popover, or an input in the row keeps its width. A button group fills the width, and a square button in it stays square.

Do:

1. In dialogs and forms, replace each button row `<div class="flex justify-end gap-2">` with `<div class="flex flex-col gap-2 sm:flex-row sm:justify-end" data-form-buttons>`. The attribute also makes a button fill the width when it is inside `<flux:modal.close>`, a tooltip, a form, or a dropdown trigger.
2. Remove the classes that the app added to footer actions for this, such as `max-sm:col-span-full max-sm:flex-col` or `w-full sm:w-auto`.
3. To keep the old phone look on one card, add `!` classes to its actions, such as `max-sm:flex-row!`.

## Cards Are Divided by Default (#80)

Who: an app with an `<x-card>` that sets no `body`.

`<x-card>` now passes `body="divided"` to the Flux card. So lines split the header, the body, and the footer. A card with only a header has less padding. A card with only a body in the `muted`, `soft`, or `outline` variant turns white. See [Body](../components/card.md#body).

Do:

1. Add `body="seamless"` to each card that must keep the old look. This includes a card with its own padding class, such as `p-2!`.
2. Remove `body="divided"` where the app sets it. It is now the default.

## Tab Bars Scroll on a Phone (#105, #112)

Who: an app that passes `class` to `<x-tabs>`, has a bar in a flex or grid row, or has its own scroll wrapper around a bar. Also an app with its own copy of `resources/views/components/tabs.blade.php`, `resources/views/components/tabs/navbar.blade.php`, or `resources/js/components/tabs.js`, or that reads the background of a segmented bar in a test or in CSS.

`<x-tabs>` and `<x-tabs.navbar>` now scroll sideways inside the page when their tabs do not fit. A `class` on `<x-tabs>` now goes on the inner `ui-tabs`, inside the scroll area. So a margin such as `mb-4` puts the underline below a gap. The background of a segmented bar is now on the wrapper div of Flux, not on `[data-flux-tabs]`. A `class` on `<x-tabs.navbar>` stays on the navbar itself. See [Narrow Screens](../components/tabs.md#narrow-screens).

Do:

1. Move each layout class, such as a margin or a width, from `<x-tabs>` to an element around the bar.
2. If the bar is in a flex or grid row, give that element `min-w-0`. Otherwise the row keeps the full width of the tabs, and the page gets wider.
3. Remove the app's own `overflow-x-auto` wrapper around a bar.
4. Merge your own copies of the three files with the new kit files.
5. Change each selector that reads the background of a segmented bar on `[data-flux-tabs]` to its wrapper, for example `div:has(> ui-tabs-scroll-area [data-flux-tabs])`. See the selectors in `tests/Feature/Views/Components/Card/TabsTest.php`.
