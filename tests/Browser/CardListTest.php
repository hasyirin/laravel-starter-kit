<?php

declare(strict_types=1);

use App\Domain\User\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Livewire\CardListPage;
use Tests\Fixtures\Models\Note;

beforeEach(function (): void {
    Schema::create('fixture_notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('notebook_id');
        $table->foreignUuid('parcel_id')->nullable();
        $table->string('title');
        $table->boolean('hidden')->default(false);
        $table->boolean('locked')->default(false);
        $table->timestamps();
        $table->softDeletes();
    });

    Relation::morphMap(['note' => Note::class]);

    foreach (range(1, 25) as $number) {
        Note::query()->create(['notebook_id' => 1, 'title' => $number === 3 ? str_repeat('Longtitlewithoutspaces', 8) : "Note {$number}"]);
    }

    Route::livewire('/browser/card-list', CardListPage::class)->middleware('web');

    $this->actingAs(User::factory()->create());
});

function cardListScript(string $body): string
{
    $helpers = <<<'SCRIPT'
        const root = () => document.querySelector('[data-card-list]');
        const list = () => root().querySelector('[data-card-list-items]');
        const items = () => [...root().querySelectorAll('[data-card-list-items] > li')];
        const switchButton = (name) => root().querySelector(`[role="group"] > button[aria-label="${name}"]`);
        const view = () => getComputedStyle(list()).rowGap === '0px' ? 'rows' : 'grid';
        const pressed = () => ['Grid', 'Rows'].filter((name) => switchButton(name).getAttribute('aria-pressed') === 'true');
        const state = () => ({ view: view(), pressed: pressed(), attribute: root().getAttribute('data-view') });
        const ready = async () => {
            await document.fonts.ready;
            await until(() => root()?._x_dataStack && switchButton('Grid').hasAttribute('aria-pressed'));
        };
        SCRIPT;

    return browserScript("{$helpers}\n{$body}");
}

test('below md the list is a grid, and from md it shows rows, with no data-view attribute', function (): void {
    $page = visit('/browser/card-list')->resize(390, 844);

    expect($page->script(cardListScript(<<<'SCRIPT'
        await ready();
        await until(() => pressed()[0] === 'Grid');

        return state();
        SCRIPT)))->toBe(['view' => 'grid', 'pressed' => ['Grid'], 'attribute' => null]);

    $page->resize(1280, 800);

    expect($page->script(cardListScript(<<<'SCRIPT'
        await until(() => view() === 'rows' && pressed()[0] === 'Rows');

        return state();
        SCRIPT)))->toBe(['view' => 'rows', 'pressed' => ['Rows'], 'attribute' => null]);
    $page->assertNoJavaScriptErrors();
});

test('the switch changes the view and the pressed button', function (): void {
    $page = visit('/browser/card-list')->resize(1280, 800);

    expect($page->script(cardListScript(<<<'SCRIPT'
        await ready();
        switchButton('Grid').click();
        await until(() => view() === 'grid');
        const grid = state();

        switchButton('Rows').click();
        await until(() => view() === 'rows');

        return [grid, state()];
        SCRIPT)))->toBe([
        ['view' => 'grid', 'pressed' => ['Grid'], 'attribute' => 'grid'],
        ['view' => 'rows', 'pressed' => ['Rows'], 'attribute' => 'rows'],
    ]);

    $page->resize(390, 844);

    expect($page->script(cardListScript(<<<'SCRIPT'
        await until(() => innerWidth === 390);
        await tick();

        return state();
        SCRIPT)))->toBe(['view' => 'rows', 'pressed' => ['Rows'], 'attribute' => 'rows']);
    $page->assertNoJavaScriptErrors();
});

test('the chosen view stays after load more, after a filter change, and after a filter with no records', function (): void {
    $page = visit('/browser/card-list')->resize(1280, 800);

    expect($page->script(cardListScript(<<<'SCRIPT'
        await ready();
        switchButton('Grid').click();
        await until(() => view() === 'grid');

        root().querySelector('[data-card-list-more] button').click();
        await until(() => items().length === 20);
        const loaded = state();

        await wire(root()).$set('search', 'Note 1');
        await until(() => items().length === 10 && items()[0].textContent.includes('Note 1'));
        const filtered = state();

        await wire(root()).$set('search', 'nothing matches this');
        await until(() => list() === null && root().querySelector('[role="group"]') === null);

        await wire(root()).$set('search', '');
        await until(() => items().length === 10);
        await tick();

        return [loaded, filtered, state()];
        SCRIPT)))->toBe([
        ['view' => 'grid', 'pressed' => ['Grid'], 'attribute' => 'grid'],
        ['view' => 'grid', 'pressed' => ['Grid'], 'attribute' => 'grid'],
        ['view' => 'grid', 'pressed' => ['Grid'], 'attribute' => 'grid'],
    ]);
    $page->assertNoJavaScriptErrors();
});

test('from md, the details column and the actions column start at the same x in every row', function (): void {
    $page = visit('/browser/card-list')->resize(1280, 800);

    expect($page->script(cardListScript(<<<'SCRIPT'
        await ready();
        await until(() => view() === 'rows');

        const left = (item, part) => Math.round(item.querySelector(`[data-card-list-${part}]`).getBoundingClientRect().left);
        const rows = items();

        return {
            menus: rows.map((item) => item.querySelector('[data-card-list-menu]') !== null).slice(0, 3),
            longTitle: rows[2].querySelector('[data-card-list-title]').textContent.trim().length,
            details: new Set(rows.map((item) => left(item, 'details'))).size,
            actions: new Set(rows.map((item) => left(item, 'actions'))).size,
        };
        SCRIPT)))->toBe(['menus' => [false, true, false], 'longTitle' => 176, 'details' => 1, 'actions' => 1]);
    $page->assertNoJavaScriptErrors();
});

test('a long title does not widen the page on a phone, in both views', function (): void {
    $page = visit('/browser/card-list')->resize(390, 844);

    expect($page->script(cardListScript(<<<'SCRIPT'
        await ready();
        const grid = document.documentElement.scrollWidth;

        switchButton('Rows').click();
        await until(() => view() === 'rows');

        return [grid, document.documentElement.scrollWidth, innerWidth];
        SCRIPT)))->toBe([390, 390, 390]);
    $page->assertNoJavaScriptErrors();
});

test('load more moves the focus to the first new record and fills the status region', function (): void {
    $page = visit('/browser/card-list')->resize(1280, 800);

    $page->script(cardListScript('await ready();'));
    $page->keys('[data-card-list-more] button', 'Enter');

    expect($page->script(cardListScript(<<<'SCRIPT'
        const status = root().querySelector('[data-card-list-status]');
        await until(() => items().length === 20 && document.activeElement === items()[10]);
        const first = [items().indexOf(document.activeElement), document.activeElement.matches(':focus-visible'), status.textContent];

        root().querySelector('[data-card-list-more] button').click();
        await until(() => items().length === 25 && document.activeElement === items()[20]);

        return [first, [items().indexOf(document.activeElement), status.textContent], root().querySelector('[data-card-list-more]')];
        SCRIPT)))->toBe([[10, true, 'More records are shown.'], [20, "More records are shown.\u{a0}"], null]);
    $page->assertNoJavaScriptErrors();
});

test('the focus stays when the list changes without a click on load more', function (): void {
    $page = visit('/browser/card-list')->resize(1280, 800);

    expect($page->script(cardListScript(<<<'SCRIPT'
        await ready();
        const search = root().querySelector('input');
        search.focus();

        await wire(root()).$call('loadMore');
        await until(() => items().length === 20);
        await tick();
        const afterCall = document.activeElement === search;

        await wire(root()).$set('search', 'Note 2');
        await until(() => items().length === 7);
        await tick();

        return [afterCall, document.activeElement === search, root().querySelector('[data-card-list-status]').textContent];
        SCRIPT)))->toBe([true, true, '']);
    $page->assertNoJavaScriptErrors();
});

test('the page has no JavaScript errors', function (): void {
    visit('/browser/card-list')->assertNoJavaScriptErrors();
});
