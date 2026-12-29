<?php

declare(strict_types=1);

function cardScript(string $body): string
{
    $helpers = <<<'SCRIPT'
        const toggle = (heading) => [...document.querySelectorAll('[data-card-toggle]')].find((button) => button.textContent.trim() === heading);
        const card = (heading) => toggle(heading).closest('[data-flux-card]');
        const bodyShown = (heading) => ! card(heading).querySelector(':scope > [data-flux-card-body]').hasAttribute('hidden');
        const folded = (heading) => toggle(heading).getAttribute('aria-expanded') === 'false' && ! bodyShown(heading);
        const opened = (heading) => toggle(heading).getAttribute('aria-expanded') === 'true' && bodyShown(heading);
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

            return box.height > 0 && box.top >= 0 && box.bottom <= window.innerHeight;
        };

        return await until(() => opened('Notes') && inView());
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});
