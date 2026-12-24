<?php

declare(strict_types=1);

test('a compact card has the height of an input', function (): void {
    $page = visit('/docs/components/radio');

    expect($page->script(browserScript(<<<'SCRIPT'
        const height = (element) => element.getBoundingClientRect().height;
        const cards = control('form.carrier_compact').querySelectorAll('ui-radio');

        const descriptions = [...cards].map((card) => card.querySelector('[data-flux-subheading]')).filter((description) => description?.checkVisibility());

        return [height(control('form.reference').closest('[data-flux-input]')), ...[...cards].map(height), descriptions.length];
        SCRIPT)))->toBe([40, 40, 40, 40, 0]);
});
