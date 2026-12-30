<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Livewire\CardErrorPage;
use Tests\Fixtures\Livewire\CardFooterPage;

function cardScript(string $body): string
{
    $helpers = <<<'SCRIPT'
        const toggle = (heading) => [...document.querySelectorAll('[data-card-toggle]')].find((button) => button.textContent.trim() === heading);
        const card = (heading) => toggle(heading).closest('[data-flux-card]');
        const bodyShown = (heading) => ! card(heading).querySelector(':scope > [data-flux-card-body]').hasAttribute('hidden');
        const folded = (heading) => toggle(heading).getAttribute('aria-expanded') === 'false' && ! bodyShown(heading);
        const opened = (heading) => toggle(heading).getAttribute('aria-expanded') === 'true' && bodyShown(heading);
        const footer = (heading) => [...document.querySelectorAll('[data-flux-card-heading]')]
            .find((element) => element.textContent.trim() === heading)
            .closest('[data-flux-card]')
            .querySelector(':scope > [data-flux-card-footer]');
        const footerButtons = (heading) => [...footer(heading).querySelectorAll('[data-flux-card-actions] button')];
        const frame = () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        const errorShown = (heading) => [...card(heading).querySelectorAll('[data-flux-error]')].map((error) => error.textContent.trim()).join('');
        SCRIPT;

    return browserScript("{$helpers}\n{$body}");
}

test('an accordion card folds and opens from its header', function (): void {
    $page = visit('/docs/components/card');

    expect($page->script(cardScript(<<<'SCRIPT'
        toggle('Address').click();
        const wasFolded = await until(() => folded('Address'));

        toggle('Address').click();

        return wasFolded && await until(() => opened('Address'));
        SCRIPT)))->toBeTrue();
});

test('a click on a card action does not fold the card', function (): void {
    $page = visit('/docs/components/card');

    expect($page->script(cardScript(<<<'SCRIPT'
        card('Address').querySelector('[data-flux-card-actions] button').click();
        await new Promise((resolve) => setTimeout(resolve, 400));

        return opened('Address');
        SCRIPT)))->toBeTrue();
});

test('a collapsed card starts folded', function (): void {
    $page = visit('/docs/components/card');

    expect($page->script(cardScript("return folded('Notes');")))->toBeTrue();
});

test('folding a card moves the focus from a field inside it to the toggle', function (): void {
    $page = visit('/docs/components/card');

    expect($page->script(cardScript(<<<'SCRIPT'
        card('Address').querySelector('input').focus();
        toggle('Address').click();
        await until(() => folded('Address'));

        return document.activeElement === toggle('Address');
        SCRIPT)))->toBeTrue();
});

test('a folded card opens when the browser rejects a field inside it', function (): void {
    $page = visit('/docs/components/card');

    expect($page->script(cardScript(<<<'SCRIPT'
        toggle('Company').click();
        await until(() => folded('Company'));

        card('Company').closest('form').querySelector('[type="submit"]').click();

        return await until(() => opened('Company'));
        SCRIPT)))->toBeTrue();
});

test('a folded card opens after each submit that leaves an error in it, also when the error is the same', function (): void {
    Route::livewire('/browser/card-error', CardErrorPage::class)->middleware('web');

    $page = visit('/browser/card-error');

    expect($page->script(cardScript(<<<'SCRIPT'
        const save = () => document.querySelector('[data-test="save"]').click();

        save();
        await until(() => errorShown('Code') !== '');
        await frame();

        toggle('Code').click();
        await until(() => folded('Code'));
        save();
        const openedAfterClick = await until(() => opened('Code'));

        toggle('Code').click();

        return openedAfterClick && await until(() => folded('Code'));
        SCRIPT)))->toBeTrue();

    $page->keys('[data-test="name"]', 'Enter');

    expect($page->script(cardScript("return await until(() => opened('Code'));")))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a submit leaves folded a card without an error and a card outside the submitted form', function (): void {
    Route::livewire('/browser/card-error', CardErrorPage::class)->middleware('web');

    $page = visit('/browser/card-error');

    expect($page->script(cardScript(<<<'SCRIPT'
        document.querySelector('[data-test="inner-form"]').requestSubmit();
        await until(() => errorShown('Inner') !== '');
        await frame();

        toggle('Inner').click();
        toggle('Name').click();
        await until(() => folded('Inner') && folded('Name'));

        document.querySelector('[data-test="save"]').click();
        await until(() => errorShown('Code') !== '');
        await frame();
        await tick();

        return folded('Inner') && errorShown('Inner') !== '' && folded('Name');
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a folded card with the same error stays folded after an update that is not a submit', function (): void {
    Route::livewire('/browser/card-error', CardErrorPage::class)->middleware('web');

    $page = visit('/browser/card-error');

    expect($page->script(cardScript(<<<'SCRIPT'
        document.querySelector('[data-test="save"]').click();
        await until(() => errorShown('Code') !== '');
        await frame();
        toggle('Code').click();

        return await until(() => folded('Code'));
        SCRIPT)))->toBeTrue();

    $page->type('[data-test="name"]', 'Ada');

    expect($page->script(cardScript(<<<'SCRIPT'
        await until(() => document.querySelector('[data-test="state"]').textContent.trim() === 'Ada|0');
        await frame();
        await tick();

        return folded('Code') && errorShown('Code') === 'The code field must be 3 characters.';
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a folded card opens for a new error after an update that is not a submit', function (): void {
    Route::livewire('/browser/card-error', CardErrorPage::class)->middleware('web');

    $page = visit('/browser/card-error');

    expect($page->script(cardScript(<<<'SCRIPT'
        document.querySelector('[data-test="save"]').click();
        await until(() => errorShown('Code') !== '');
        await frame();
        toggle('Code').click();
        await until(() => folded('Code'));

        document.querySelector('[data-test="check"]').click();

        return await until(() => opened('Code') && errorShown('Code') === 'Check 1 failed.');
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a folded card with an error stays folded after a submit whose request fails', function (): void {
    Route::livewire('/browser/card-error', CardErrorPage::class)->middleware('web');

    $page = visit('/browser/card-error');

    expect($page->script(cardScript(<<<'SCRIPT'
        const submit = () => document.querySelector('[data-test="inner-form"]').requestSubmit();
        const realFetch = window.fetch;
        let failed = false;

        submit();
        await until(() => errorShown('Inner') !== '');
        await frame();
        toggle('Inner').click();
        await until(() => folded('Inner'));

        window.fetch = () => {
            window.fetch = realFetch;
            failed = true;

            return Promise.reject(new TypeError('The network is down.'));
        };
        submit();
        await until(() => failed);
        await frame();
        await tick();

        return folded('Inner');
        SCRIPT)))->toBeTrue();
});

test('a folded card opens after each submit of a form inside it that leaves an error', function (): void {
    Route::livewire('/browser/card-error', CardErrorPage::class)->middleware('web');

    $page = visit('/browser/card-error');

    expect($page->script(cardScript(<<<'SCRIPT'
        const submit = () => document.querySelector('[data-test="inner-form"]').requestSubmit();

        submit();
        await until(() => errorShown('Inner') !== '');
        await frame();

        toggle('Inner').click();
        await until(() => folded('Inner'));
        submit();

        return await until(() => opened('Inner'));
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a malformed fragment leaves a card with its default fold', function (): void {
    $page = visit('/docs/components/card');

    // The browser plugin drops the fragment of a URL, so the test sets it and reloads the page.
    $page->script('history.replaceState(null, "", "#%E0%A4%A"); setTimeout(() => location.reload())');

    expect($page->script(cardScript(<<<'SCRIPT'
        await until(() => performance.getEntriesByType('navigation')[0].type === 'reload' && document.readyState === 'complete');

        return await until(() => folded('Notes') && opened('Address'));
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a fragment of an element inside a folded card opens the card after wire:navigate and shows the element', function (): void {
    $page = visit('/docs/components');

    // On a full page load, the browser opens the card itself. wire:navigate only scrolls to the fragment, so the card must open it.
    $page->script('Livewire.navigate("/docs/components/card#note")');

    expect($page->script(cardScript(<<<'SCRIPT'
        await until(() => location.pathname === '/docs/components/card' && document.getElementById('note'));
        const inView = () => {
            const box = document.getElementById('note').getBoundingClientRect();

            return box.height > 0 && box.top > -1 && box.bottom < window.innerHeight + 1;
        };

        return await until(() => opened('Notes') && inView());
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('below sm the footer actions fill the footer in source order, and from sm they keep their width', function (): void {
    $page = visit('/docs/components/card')->resize(375, 800);

    expect($page->script(cardScript(<<<'SCRIPT'
        const style = getComputedStyle(footer('Shipping'));
        const contentWidth = footer('Shipping').clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        const buttons = footerButtons('Shipping').map((button) => ({ text: button.textContent.trim(), box: button.getBoundingClientRect() }));

        return {
            full: buttons.every(({ box }) => Math.abs(box.width - contentWidth) < 1),
            order: buttons.map(({ text }) => text),
            stacked: buttons[0].box.bottom <= buttons[1].box.top,
            textGap: Math.round(buttons[0].box.top - footer('Shipping').querySelector('[data-flux-text]').getBoundingClientRect().bottom),
        };
        SCRIPT)))->toBe(['full' => true, 'order' => ['Back', 'Save'], 'stacked' => true, 'textGap' => 8]);

    $page->resize(1024, 800);

    expect($page->script(cardScript(<<<'SCRIPT'
        const [back, save] = footerButtons('Shipping').map((button) => button.getBoundingClientRect());

        return back.top === save.top && back.right < save.left && save.width < footer('Shipping').clientWidth / 2;
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('below sm a wrapped footer button fills the footer, while a button in a dialog, a square button in a group, and the header actions keep their width', function (): void {
    Route::livewire('/browser/card-footer', CardFooterPage::class)->middleware('web');

    $page = visit('/browser/card-footer')->resize(375, 800);

    expect($page->script(browserScript(<<<'SCRIPT'
        const element = (name) => document.querySelector(`[data-test="${name}"]`);
        const box = (name) => element(name).getBoundingClientRect();
        const footer = document.querySelector('[data-flux-card-footer]');
        const style = getComputedStyle(footer);
        const contentWidth = footer.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        const full = (width) => Math.abs(width - contentWidth) < 1;

        element('trigger-button').click();
        await until(() => element('dialog-button').checkVisibility());

        return {
            tooltip: full(box('tooltip-button').width),
            trigger: full(box('trigger-button').width),
            group: full(box('group').width),
            groupButtonGrows: box('group-button').width > box('group-chevron').width * 2,
            chevronSquare: Math.abs(box('group-chevron').width - box('group-chevron').height) < 1,
            dialogButtonOwnWidth: box('dialog-button').width < contentWidth / 2,
            headerActionOwnWidth: box('header-action').width < contentWidth / 2,
        };
        SCRIPT)))->toBe([
        'tooltip' => true,
        'trigger' => true,
        'group' => true,
        'groupButtonGrows' => true,
        'chevronSquare' => true,
        'dialogButtonOwnWidth' => true,
        'headerActionOwnWidth' => true,
    ]);

    $page->assertNoJavaScriptErrors();
});
