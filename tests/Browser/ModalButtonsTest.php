<?php

declare(strict_types=1);

test('below sm the buttons of a dialog fill the row in source order, also a button in modal.close, and from sm they keep their width', function (): void {
    $script = browserScript(<<<'SCRIPT'
        const open = [...document.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Add a contact' && button.checkVisibility());
        open.click();
        await until(() => document.querySelector('dialog[open] form [type="submit"]'));

        const form = document.querySelector('dialog[open] form');
        const row = form.querySelector('[type="submit"]').closest('form > div');
        const buttons = [...row.querySelectorAll('[data-flux-button]')].map((button) => ({ text: button.textContent.trim(), box: button.getBoundingClientRect() }));
        const width = row.getBoundingClientRect().width;

        return {
            order: buttons.map(({ text }) => text),
            full: buttons.every(({ box }) => Math.abs(box.width - width) < 1),
            stacked: buttons[0].box.bottom <= buttons[1].box.top,
            reachable: buttons.every(({ box }) => box.bottom <= window.innerHeight),
        };
        SCRIPT);

    $page = visit('/docs/components/modal')->resize(375, 800);

    expect($page->script($script))->toBe(['order' => ['Cancel', 'Save'], 'full' => true, 'stacked' => true, 'reachable' => true]);

    $page = visit('/docs/components/modal')->resize(1024, 800);

    expect($page->script($script))->toBe(['order' => ['Cancel', 'Save'], 'full' => false, 'stacked' => false, 'reachable' => true]);

    $page->assertNoJavaScriptErrors();
});
