<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

test('the dropdown of a long trail opens and shows the hidden levels', function (): void {
    $page = visit('/docs/components/breadcrumbs');

    expect($page->script(browserScript(<<<'SCRIPT'
        const dropdown = document.querySelector('[data-docs-example] nav ui-dropdown');
        const menu = dropdown.querySelector('[data-flux-navmenu]');
        const hiddenAtFirst = ! menu.checkVisibility();

        dropdown.querySelector('button').click();

        return hiddenAtFirst && await until(() => menu.checkVisibility()) && menu.querySelectorAll('a').length > 0;
        SCRIPT)))->toBeTrue();
});

test('a long trail wraps on a phone and the page does not scroll sideways', function (): void {
    $page = visit('/docs/components/breadcrumbs')->resize(360, 720);

    expect($page->script(browserScript(<<<'SCRIPT'
        const trails = [...document.querySelectorAll('nav > [data-flux-breadcrumbs]')];

        return trails.length > 0 && trails.every((trail) => trail.scrollWidth <= trail.clientWidth);
        SCRIPT)))->toBeTrue();
});

test('a long label without spaces breaks on a phone and the page stays as wide as the screen', function (): void {
    Route::get('/browser/breadcrumbs', fn (): string => Blade::render(
        '<x-layouts::guest><x-breadcrumbs :items="[[\'label\' => str_repeat(\'a\', 80)]]" /></x-layouts::guest>',
    ))->middleware('web');

    $page = visit('/browser/breadcrumbs')->resize(360, 720);

    expect($page->script(browserScript(<<<'SCRIPT'
        const trail = () => document.querySelector('nav > [data-flux-breadcrumbs]');

        await until(() => innerWidth === 360 && trail()?.checkVisibility() === true);

        return document.documentElement.scrollWidth <= innerWidth && trail().lastElementChild.getBoundingClientRect().right <= innerWidth;
        SCRIPT)))->toBeTrue();
});
