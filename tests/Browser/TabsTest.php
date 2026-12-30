<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Pest\Browser\Api\AwaitableWebpage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Fixtures\Livewire\Tabs\DefaultTabHost;
use Tests\Fixtures\Livewire\Tabs\DottedTabsPage;
use Tests\Fixtures\Livewire\Tabs\LateFontTabsPage;
use Tests\Fixtures\Livewire\Tabs\ManualTabsPage;
use Tests\Fixtures\Livewire\Tabs\ManyTabsPage;
use Tests\Fixtures\Livewire\Tabs\TabsPage;

use function Amp\delay;

const TABS_PAGE = '/docs/components/tabs';

function tabsScript(string $body): string
{
    $helpers = <<<'SCRIPT'
        const rootOf = (key) => document.querySelector(`[data-tabs-key="${key}"]`).closest('[wire\\:id]');
        const tab = (key, slug) => document.querySelector(`[data-tabs-key="${key}"] [data-tab="${slug}"]`);
        const panel = (key, slug) => [...rootOf(key).querySelectorAll(`[data-tab-panel="${slug}"]`)]
            .find((element) => element.closest('[wire\\:id]') === rootOf(key)) ?? null;
        const shown = (key, slug) => panel(key, slug)?.checkVisibility() ?? false;
        const network = window.tabsNetwork ??= { started: 0, finished: 0 };
        const slowNetwork = (milliseconds) => {
            const fetchOriginal = window.fetch;
            window.fetch = async (...args) => {
                network.started++;
                await new Promise((resolve) => setTimeout(resolve, milliseconds));

                try {
                    return await fetchOriginal(...args);
                } finally {
                    network.finished++;
                }
            };
        };
        const watchDim = (key) => {
            const content = rootOf(key).querySelector('[data-tab-content]');
            window.tabsDim = { seen: false };
            const look = () => {
                window.tabsDim.seen ||= Number(getComputedStyle(content).opacity) < 1;
                setTimeout(look, 20);
            };
            look();
        };
        const settled = async () => {
            for (let round = 0; round < 3; round++) {
                await until(() => network.started > 0 && network.started === network.finished);
                await new Promise((resolve) => setTimeout(resolve, 300));
            }
        };
        SCRIPT;

    return browserScript("{$helpers}\n{$body}");
}

test('a tab click swaps only the content and sets only its own query key', function (): void {
    $page = visit(TABS_PAGE.'?search=bob&filters[status]=open');

    $page->script('() => { window.samePage = true; }');

    expect($page->script(tabsScript(<<<'SCRIPT'
        tab('intro', 'notes').click();

        return await until(() => shown('intro', 'notes') && ! shown('intro', 'profile'))
            && tab('intro', 'notes').getAttribute('aria-selected') === 'true'
            && window.samePage === true;
        SCRIPT)))->toBeTrue()
        ->and($page->script('() => decodeURIComponent(location.search)'))->toBe('?search=bob&filters[status]=open&intro=notes');

    $page->assertNoJavaScriptErrors();
});

test('a tab click selects the tab with one request', function (): void {
    $page = visit(TABS_PAGE);

    $calls = $page->script(tabsScript(<<<'SCRIPT'
        const sent = [];
        const fetchOriginal = window.fetch;
        window.fetch = (...args) => {
            const components = JSON.parse(args[1]?.body ?? '{}').components ?? [];
            const id = rootOf('intro').getAttribute('wire:id');
            sent.push(...components.filter((component) => JSON.parse(component.snapshot).memo.id === id));

            return fetchOriginal(...args);
        };

        tab('intro', 'notes').click();
        await until(() => shown('intro', 'notes'));

        return sent.map((component) => [...component.calls.map((call) => call.method), ...Object.keys(component.updates)]);
        SCRIPT));

    expect($calls)->toBe([['switchTab']]);
});

test('back and forward restore the tab', function (): void {
    $page = visit(TABS_PAGE);

    $page->script(tabsScript(<<<'SCRIPT'
        tab('intro', 'notes').click();
        await until(() => shown('intro', 'notes'));
        SCRIPT));

    $page->back();

    expect($page->script(tabsScript("return await until(() => shown('intro', 'profile'));")))->toBeTrue();
    $page->assertQueryStringMissing('intro');

    $page->forward();

    expect($page->script(tabsScript("return await until(() => shown('intro', 'notes'));")))->toBeTrue();
    $page->assertQueryStringHas('intro', 'notes');
});

test('a hover link keeps the current query parameters', function (): void {
    $page = visit(TABS_PAGE.'?search=bob');

    $page->script(tabsScript(<<<'SCRIPT'
        history.replaceState(null, '', `${location.pathname}?search=bob&page=2`);
        SCRIPT));

    $page->hover('[data-tabs-key="intro"] [data-tab="notes"]');

    expect($page->attribute('[data-tabs-key="intro"] [data-tab="notes"]', 'href'))
        ->toEndWith('?search=bob&page=2&intro=notes');
});

test('a kept-alive panel shows at once and keeps its input', function (): void {
    $page = visit(TABS_PAGE);

    expect($page->script(tabsScript(<<<'SCRIPT'
        panel('keep-alive', 'profile').querySelector('input').value = 'kept value';

        tab('keep-alive', 'notes').click();
        await until(() => shown('keep-alive', 'notes'));

        slowNetwork(1000);
        tab('keep-alive', 'profile').click();
        await tick();
        const shownAtOnce = shown('keep-alive', 'profile') && ! shown('keep-alive', 'notes');

        return shownAtOnce && panel('keep-alive', 'profile').querySelector('input').value === 'kept value';
        SCRIPT)))->toBeTrue();
});

test('the current panel stays until a panel that is not rendered arrives', function (): void {
    $page = visit(TABS_PAGE);

    expect($page->script(tabsScript(<<<'SCRIPT'
        slowNetwork(500);
        tab('keep-alive', 'notes').click();
        await tick();
        const stayed = shown('keep-alive', 'profile') && panel('keep-alive', 'notes') === null;

        return stayed && await until(() => shown('keep-alive', 'notes') && ! shown('keep-alive', 'profile'));
        SCRIPT)))->toBeTrue();
});

test('the first paint has no fade and a new panel fades in', function (): void {
    $page = visit(TABS_PAGE);

    expect($page->script(tabsScript(<<<'SCRIPT'
        const noFadeAtFirst = getComputedStyle(panel('keep-alive', 'profile')).animationDuration === '0s';

        slowNetwork(300);
        tab('keep-alive', 'notes').click();
        const leavingPanelStill = panel('keep-alive', 'profile').getAnimations().every((animation) => animation.playState !== 'running');

        await until(() => shown('keep-alive', 'notes'));
        const style = getComputedStyle(panel('keep-alive', 'notes'));

        return { noFadeAtFirst, leavingPanelStill, fadesIn: style.animationName === 'tab-enter' && style.animationDuration === '0.15s' };
        SCRIPT)))->toBe(['noFadeAtFirst' => true, 'leavingPanelStill' => true, 'fadesIn' => true]);
});

test('only a slow switch dims the content', function (int $milliseconds, bool $dims): void {
    $page = visit(TABS_PAGE);

    $page->script(tabsScript(<<<SCRIPT
        watchDim('keep-alive');
        slowNetwork({$milliseconds});
        tab('keep-alive', 'notes').click();
        SCRIPT));

    expect($page->script(tabsScript(<<<'SCRIPT'
        await settled();

        return [window.tabsDim.seen, getComputedStyle(rootOf('keep-alive').querySelector('[data-tab-content]')).opacity];
        SCRIPT)))->toBe([$dims, '1']);
})->with([
    'fast' => [50, false],
    'slow' => [600, true],
]);

test('a kept-alive panel does not dim while its switch runs', function (): void {
    $page = visit(TABS_PAGE);

    $page->script(tabsScript(<<<'SCRIPT'
        tab('keep-alive', 'notes').click();
        await until(() => shown('keep-alive', 'notes'));
        SCRIPT));

    $page->script(tabsScript(<<<'SCRIPT'
        watchDim('keep-alive');
        slowNetwork(600);
        tab('keep-alive', 'profile').click();
        SCRIPT));

    expect($page->script(tabsScript(<<<'SCRIPT'
        await settled();

        return window.tabsDim.seen === false && shown('keep-alive', 'profile');
        SCRIPT)))->toBeTrue();
});

test('a quick click back wins over a pending switch', function (): void {
    $page = visit(TABS_PAGE);

    expect($page->script(tabsScript(<<<'SCRIPT'
        slowNetwork(300);
        tab('keep-alive', 'notes').click();
        await tick();
        tab('keep-alive', 'profile').click();
        await settled();

        return shown('keep-alive', 'profile')
            && ! shown('keep-alive', 'notes')
            && tab('keep-alive', 'profile').getAttribute('aria-selected') === 'true';
        SCRIPT)))->toBeTrue();

    $page->assertQueryStringMissing('keep-alive');
});

test('a load-fresh panel starts empty after a return', function (): void {
    $page = visit(TABS_PAGE);

    expect($page->script(tabsScript(<<<'SCRIPT'
        tab('keep-alive', 'notes').click();
        await until(() => shown('keep-alive', 'notes'));
        panel('keep-alive', 'notes').querySelector('input').value = 'fresh value';

        tab('keep-alive', 'profile').click();
        await until(() => shown('keep-alive', 'profile'));
        tab('keep-alive', 'notes').click();
        await until(() => shown('keep-alive', 'notes') && ! shown('keep-alive', 'profile'));

        return panel('keep-alive', 'notes').querySelector('input').value;
        SCRIPT)))->toBe('');
});

test('a nested tab set keeps the outer key and survives a reload', function (): void {
    $page = visit(TABS_PAGE);

    $page->script(tabsScript(<<<'SCRIPT'
        tab('outer', 'settings').click();
        await until(() => tab('outer-settings', 'notes') !== null);
        tab('outer-settings', 'notes').click();
        await until(() => shown('outer-settings', 'notes'));
        SCRIPT));

    $page->assertQueryStringHas('outer', 'settings')
        ->assertQueryStringHas('outer-settings', 'notes')
        ->refresh()
        ->assertAttribute('[data-tabs-key="outer-settings"] [data-tab="notes"]', 'aria-selected', 'true');
});

test('a disabled tab does not switch', function (): void {
    $page = visit(TABS_PAGE);

    expect($page->script(tabsScript(<<<'SCRIPT'
        tab('intro', 'billing').click();
        await new Promise((resolve) => setTimeout(resolve, 500));

        return shown('intro', 'profile');
        SCRIPT)))->toBeTrue();

    $page->assertQueryStringMissing('intro');
});

test('the navbar marks the current item', function (): void {
    $page = visit(TABS_PAGE);

    $page->script(tabsScript(<<<'SCRIPT'
        tab('navbar', 'notes').click();
        await until(() => shown('navbar', 'notes'));
        SCRIPT));

    $page->assertAttribute('[data-tabs-key="navbar"] [data-tab="notes"]', 'aria-current', 'page')
        ->assertAttributeMissing('[data-tabs-key="navbar"] [data-tab="profile"]', 'aria-current');
});

test('arrow keys move the focus in a tab bar', function (): void {
    $page = visit(TABS_PAGE);

    $page->keys('[data-tabs-key="intro"] [data-tab="profile"]', 'ArrowRight');

    expect($page->script('() => document.activeElement?.dataset.tab'))->toBe('notes');
});

test('a kept-alive tab clicked during a pending switch wins', function (): void {
    Route::livewire('/browser/tabs', TabsPage::class)->middleware('web');

    $page = visit('/browser/tabs');

    $page->script(tabsScript(<<<'SCRIPT'
        tab('tab', 'documents').click();
        await until(() => shown('tab', 'documents'));
        tab('tab', 'owner').click();
        await until(() => shown('tab', 'owner') && ! shown('tab', 'documents'));
        SCRIPT));

    $page->script(tabsScript(<<<'SCRIPT'
        slowNetwork(300);
        tab('tab', 'notes').click();
        await tick();
        tab('tab', 'documents').click();
        SCRIPT));

    expect($page->script(tabsScript(<<<'SCRIPT'
        await settled();

        return shown('tab', 'documents')
            && ! shown('tab', 'notes')
            && tab('tab', 'documents').getAttribute('aria-selected') === 'true'
            && location.search === '?tab=documents';
        SCRIPT)))->toBeTrue();
});

test('a failed switch gives the mark back to the current tab', function (): void {
    Route::livewire('/browser/tabs', TabsPage::class)->middleware('web');

    $page = visit('/browser/tabs');

    expect($page->script(tabsScript(<<<'SCRIPT'
        window.fetch = () => Promise.reject(new TypeError('Failed to fetch'));

        tab('tab', 'notes').click();
        const markedAtOnce = tab('tab', 'notes').getAttribute('aria-selected') === 'true';

        return markedAtOnce
            && await until(() => tab('tab', 'owner').getAttribute('aria-selected') === 'true')
            && tab('tab', 'notes').getAttribute('aria-selected') === 'false'
            && shown('tab', 'owner');
        SCRIPT)))->toBeTrue();
});

test('back to a step whose tab became the default opens that tab, and the next back leaves the step', function (): void {
    Route::livewire('/browser/default-tabs/{defaultSlug}', DefaultTabHost::class)->middleware('web');

    $page = visit('/browser/default-tabs/notes');

    expect($page->script(tabsScript(<<<'SCRIPT'
        window.samePage = true;
        window.startIndex = navigation.currentEntry.index;
        const opened = shown('tab', 'notes') && location.search === '';

        tab('tab', 'owner').click();
        await until(() => shown('tab', 'owner') && location.search === '?tab=owner');
        tab('tab', 'documents').click();
        await until(() => shown('tab', 'documents') && location.search === '?tab=documents');
        await Livewire.find(rootOf('tab').getAttribute('wire:id')).$set('defaultSlug', 'owner');

        return { opened, search: location.search, steps: navigation.currentEntry.index - window.startIndex };
        SCRIPT)))->toBe(['opened' => true, 'search' => '?tab=documents', 'steps' => 2]);

    $page->back();

    expect($page->script(tabsScript(<<<'SCRIPT'
        await until(() => shown('tab', 'owner') && ! shown('tab', 'documents'));
        await new Promise((resolve) => setTimeout(resolve, 500));

        return { owner: shown('tab', 'owner'), search: location.search, steps: navigation.currentEntry.index - window.startIndex };
        SCRIPT)))->toBe(['owner' => true, 'search' => '', 'steps' => 1]);

    $page->back();

    expect($page->script(tabsScript(<<<'SCRIPT'
        await until(() => navigation.currentEntry.index === window.startIndex);
        await new Promise((resolve) => setTimeout(resolve, 500));

        return { owner: shown('tab', 'owner'), search: location.search, steps: navigation.currentEntry.index - window.startIndex, samePage: window.samePage === true };
        SCRIPT)))->toBe(['owner' => true, 'search' => '', 'steps' => 0, 'samePage' => true]);
});

test('a kept-alive default tab hides and keeps its unsaved input when the default moves away', function (string $defaultSlug, string $setUp, string $move): void {
    Route::livewire('/browser/default-tabs/{defaultSlug}', DefaultTabHost::class)->middleware('web');

    $page = visit("/browser/default-tabs/{$defaultSlug}");

    expect($page->script(tabsScript(<<<SCRIPT
        const host = () => Livewire.find(rootOf('tab').getAttribute('wire:id'));
        {$setUp}
        await until(() => shown('tab', 'documents'));
        panel('tab', 'documents').querySelector('input').value = 'unsaved value';

        {$move}
        const moved = await until(() => shown('tab', 'owner') && ! shown('tab', 'documents'));

        tab('tab', 'documents').click();
        await until(() => shown('tab', 'documents') && ! shown('tab', 'owner'));

        return { moved, value: panel('tab', 'documents').querySelector('input').value };
        SCRIPT)))->toBe(['moved' => true, 'value' => 'unsaved value']);
})->with([
    'named default' => ['documents', '', 'await host().$set("defaultSlug", "owner");'],
    'first available tab' => ['missing', 'await host().$set("hiddenTabs", ["owner"]);', 'await host().$set("hiddenTabs", []);'],
]);

test('a visited kept-alive tab that becomes the default shows in place of the old default', function (): void {
    Route::livewire('/browser/default-tabs/{defaultSlug}', DefaultTabHost::class)->middleware('web');

    $page = visit('/browser/default-tabs/notes');

    expect($page->script(tabsScript(<<<'SCRIPT'
        tab('tab', 'documents').click();
        await until(() => shown('tab', 'documents'));
        tab('tab', 'notes').click();
        await until(() => shown('tab', 'notes') && ! shown('tab', 'documents'));

        await Livewire.find(rootOf('tab').getAttribute('wire:id')).$set('defaultSlug', 'documents');

        return { moved: await until(() => shown('tab', 'documents') && ! shown('tab', 'notes')), search: location.search };
        SCRIPT)))->toBe(['moved' => true, 'search' => '']);
});

test('only the dot of the open tab has a ring', function (): void {
    Route::livewire('/browser/dotted-tabs', DottedTabsPage::class)->middleware('web');

    $page = visit('/browser/dotted-tabs');

    expect($page->script(tabsScript(<<<'SCRIPT'
        const ringed = () => ['owner', 'notes'].filter((slug) => / 0px 0px 0px 2px/.test(getComputedStyle(tab('tab', slug).querySelector('[data-tab-dot]')).boxShadow));
        const atOpen = ringed();

        tab('tab', 'notes').click();
        await until(() => shown('tab', 'notes'));

        return { atOpen, afterClick: ringed() };
        SCRIPT)))->toBe(['atOpen' => ['owner'], 'afterClick' => ['notes']]);
});

test('a tab set without the trait shows only the default panel on an empty tab and only the chosen panel after a change', function (): void {
    Route::livewire('/browser/manual-tabs', ManualTabsPage::class)->middleware('web');

    $page = visit('/browser/manual-tabs');

    expect($page->script(browserScript(<<<'SCRIPT'
        const shownPanels = () => [...document.querySelectorAll('[data-tab-panel]')].filter((panel) => panel.checkVisibility()).map((panel) => panel.dataset.tabPanel);
        await tick();
        const atOpen = shownPanels();

        await Livewire.find(document.querySelector('[data-tab-content]').closest('[wire\\:id]').getAttribute('wire:id')).$set('tab', 'owner');
        await until(() => shownPanels().length === 1 && shownPanels()[0] === 'owner');

        return { atOpen, afterChange: shownPanels() };
        SCRIPT)))->toBe(['atOpen' => ['documents'], 'afterChange' => ['owner']]);
});

function phoneBarScript(string $body): string
{
    $helpers = <<<'SCRIPT'
        const scroller = (key) => {
            const bar = document.querySelector(`[data-tabs-key="${key}"]`);

            return bar.closest('ui-tabs-scroll-area') ?? bar;
        };
        const fadeStart = (key) => {
            const area = scroller(key);
            const maskImage = getComputedStyle(area).maskImage;

            if (maskImage === 'none') {
                return area.clientWidth;
            }

            const mask = maskImage.match(/max\(100% - ([\d.]+)px, ([\d.]+)%\)/);

            if (! mask) {
                throw new Error(`The fade mask has an unknown notation: ${maskImage}`);
            }

            return Math.max(area.clientWidth - Number(mask[1]), area.clientWidth * Number(mask[2]) / 100);
        };
        const clearOfFade = (key, slug) => {
            const view = scroller(key).getBoundingClientRect();
            const box = tab(key, slug).getBoundingClientRect();

            return box.left >= view.left - 1 && box.right <= view.left + fadeStart(key) + 1;
        };
        const tabUnderFade = async (key) => {
            await document.fonts.ready;

            return [...document.querySelectorAll(`[data-tabs-key="${key}"] [data-tab]`)].find((item) => ! clearOfFade(key, item.dataset.tab)).dataset.tab;
        };
        const pageStill = () => window.scrollX === 0 && window.scrollY === 0 && document.documentElement.scrollWidth <= window.innerWidth;
        SCRIPT;

    return tabsScript("{$helpers}\n{$body}");
}

function visitManyTabsOnPhone(string $bar, string $path = ''): AwaitableWebpage
{
    Route::livewire('/browser/many-tabs/{bar}', ManyTabsPage::class)->middleware('web');

    $page = visit("/browser/many-tabs/{$bar}")->resize(360, 720);

    return $path === '' ? $page : $page->navigate($path);
}

test('a tab bar with many tabs scrolls inside a phone screen and keeps the page as wide as the screen', function (string $bar): void {
    $page = visitManyTabsOnPhone($bar);

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        return { scrolls: scroller('tab').scrollWidth > scroller('tab').clientWidth, pageStill: pageStill() };
        SCRIPT)))->toBe(['scrolls' => true, 'pageStill' => true]);

    $page->assertNoJavaScriptErrors();
})->with(['underline', 'segmented', 'pills', 'navbar']);

test('a deep link to a late tab scrolls the tab clear of the fade without a page scroll', function (string $bar): void {
    $page = visitManyTabsOnPhone($bar, "/browser/many-tabs/{$bar}?tab=tab-7");

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        return { clear: await until(() => clearOfFade('tab', 'tab-7')), pageStill: pageStill() };
        SCRIPT)))->toBe(['clear' => true, 'pageStill' => true]);

    $page->assertNoJavaScriptErrors();
})->with(['underline', 'segmented', 'pills', 'navbar']);

test('a click on a tab under the fade scrolls the tab clear of the fade without a page scroll', function (): void {
    $page = visitManyTabsOnPhone('underline');

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        const slug = await tabUnderFade('tab');
        tab('tab', slug).click();
        const clearAtOnce = clearOfFade('tab', slug);
        await until(() => shown('tab', slug));

        return { clearAtOnce, clear: clearOfFade('tab', slug), pageStill: pageStill() };
        SCRIPT)))->toBe(['clearAtOnce' => true, 'clear' => true, 'pageStill' => true]);

    $page->assertNoJavaScriptErrors();
});

test('a tab that the server selects scrolls clear of the fade', function (): void {
    $page = visitManyTabsOnPhone('underline');

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        document.querySelector('[data-open-last]').click();

        return { clear: await until(() => shown('tab', 'tab-8') && clearOfFade('tab', 'tab-8')), pageStill: pageStill() };
        SCRIPT)))->toBe(['clear' => true, 'pageStill' => true]);

    $page->assertNoJavaScriptErrors();
});

test('back scrolls the tab of the earlier step clear of the fade', function (): void {
    $page = visitManyTabsOnPhone('underline');

    $page->script(phoneBarScript(<<<'SCRIPT'
        tab('tab', 'tab-2').click();
        await until(() => shown('tab', 'tab-2'));
        scroller('tab').scrollLeft = scroller('tab').scrollWidth;
        await tick();
        SCRIPT));

    $page->back();

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        return { clear: await until(() => shown('tab', 'tab-1') && clearOfFade('tab', 'tab-1')), pageStill: pageStill() };
        SCRIPT)))->toBe(['clear' => true, 'pageStill' => true]);

    $page->assertNoJavaScriptErrors();
});

test('a failed switch scrolls the current tab back clear of the fade', function (): void {
    $page = visitManyTabsOnPhone('underline');

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        scroller('tab').scrollLeft = scroller('tab').scrollWidth;
        await tick();
        window.fetch = () => Promise.reject(new TypeError('Failed to fetch'));

        tab('tab', 'tab-8').click();

        return await until(() => tab('tab', 'tab-1').getAttribute('aria-selected') === 'true' && clearOfFade('tab', 'tab-1'));
        SCRIPT)))->toBeTrue();
});

test('a tab bar that fits keeps no fade after its component renders again', function (string $render): void {
    Route::livewire('/browser/many-tabs/{bar}', ManyTabsPage::class)->middleware('web');

    $page = visit('/browser/many-tabs/underline')->resize(1280, 720)->navigate('/browser/many-tabs/underline');

    expect($page->script(phoneBarScript(<<<SCRIPT
        const masks = [];
        Livewire.hook('morphed', () => requestAnimationFrame(() => masks.push(getComputedStyle(scroller('tab')).maskImage)));
        const fadedAtOpen = getComputedStyle(scroller('tab')).maskImage !== 'none';

        {$render}
        await until(() => masks.length > 0);
        await tick();

        return { fadedAtOpen, masks: [...new Set(masks)], mask: getComputedStyle(scroller('tab')).maskImage };
        SCRIPT)))->toBe(['fadedAtOpen' => false, 'masks' => ['none'], 'mask' => 'none']);

    $page->assertNoJavaScriptErrors();
})->with([
    'a switch' => ["tab('tab', 'tab-2').click();"],
    'a refresh' => ['Livewire.find(rootOf("tab").getAttribute("wire:id")).$refresh();'],
]);

test('the last tab stays clear of the fade after the server answers', function (string $open): void {
    $page = visitManyTabsOnPhone('underline');

    expect($page->script(phoneBarScript(<<<SCRIPT
        {$open}
        await until(() => shown('tab', 'tab-8'));
        await tick();

        return { clear: clearOfFade('tab', 'tab-8'), pageStill: pageStill() };
        SCRIPT)))->toBe(['clear' => true, 'pageStill' => true]);

    $page->assertNoJavaScriptErrors();
})->with([
    'a click' => ["tab('tab', 'tab-8').click();"],
    'a server switch' => ["document.querySelector('[data-open-last]').click();"],
]);

test('arrow keys scroll a focused tab under the fade clear of the fade', function (): void {
    $page = visitManyTabsOnPhone('underline');

    $slug = $page->script(phoneBarScript(<<<'SCRIPT'
        return await tabUnderFade('tab');
        SCRIPT));

    $page->keys('[data-open-last]', 'Shift+Tab')
        ->keys(':focus', array_fill(0, (int) str($slug)->after('tab-')->toString() - 1, 'ArrowRight'));

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        return { focused: document.activeElement.dataset.tab, clear: await until(() => clearOfFade('tab', document.activeElement.dataset.tab)), pageStill: pageStill() };
        SCRIPT)))->toBe(['focused' => $slug, 'clear' => true, 'pageStill' => true]);

    $page->assertNoJavaScriptErrors();
});

test('tab key focus on a navbar item out of view scrolls the item into view', function (): void {
    $page = visitManyTabsOnPhone('navbar');

    $page->keys('[data-open-last]', 'Shift+Tab');

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        return { focused: document.activeElement.dataset.tab, clear: await until(() => clearOfFade('tab', 'tab-8')), pageStill: pageStill() };
        SCRIPT)))->toBe(['focused' => 'tab-8', 'clear' => true, 'pageStill' => true]);

    $page->assertNoJavaScriptErrors();
});

test('a mouse press on a tab under the fade leaves the bar where it is until the click', function (): void {
    $page = visitManyTabsOnPhone('underline');

    $start = $page->script(phoneBarScript(<<<'SCRIPT'
        await document.fonts.ready;
        const area = scroller('tab');
        area.scrollLeft += tab('tab', 'tab-4').getBoundingClientRect().right - area.getBoundingClientRect().left - (area.clientWidth - 40);
        await tick();
        document.addEventListener('click', () => { window.scrollAtClick ??= area.scrollLeft; }, { capture: true });

        return area.scrollLeft;
        SCRIPT));

    $page->click('[data-tab="tab-4"]');

    expect($page->script('() => window.scrollAtClick'))->toBe($start);
});

test('a render of the component keeps the bar where the user scrolled it', function (): void {
    $page = visitManyTabsOnPhone('underline', '/browser/many-tabs/underline?tab=tab-7');

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        await until(() => clearOfFade('tab', 'tab-7'));
        scroller('tab').scrollLeft = 0;
        await tick();

        await Livewire.find(rootOf('tab').getAttribute('wire:id')).$refresh();
        await tick();

        return scroller('tab').scrollLeft;
        SCRIPT)))->toBe(0);
});

test('a bar in a dialog that opens later scrolls its tab clear of the fade', function (): void {
    $page = visitManyTabsOnPhone('dialog', '/browser/many-tabs/dialog?tab=tab-7');

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        await tick();
        document.querySelector('dialog').showModal();

        return await until(() => clearOfFade('tab', 'tab-7'));
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('a tab that grows after the bar scrolls stays clear of the fade', function (): void {
    $page = visitManyTabsOnPhone('underline', '/browser/many-tabs/underline?tab=tab-7');

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        await until(() => clearOfFade('tab', 'tab-7'));
        tab('tab', 'tab-6').append(' with a much longer label');

        return await until(() => clearOfFade('tab', 'tab-7'));
        SCRIPT)))->toBeTrue();
});

test('a deep-linked tab stays clear of the fade when the web font loads after the bar scrolls', function (): void {
    Route::get('/browser/late-font', function (): BinaryFileResponse {
        delay(1);

        return response()->file(resource_path('fonts/letter/sans/regular.woff2'), ['Content-Type' => 'font/woff2', 'Cache-Control' => 'no-store']);
    });
    Route::livewire('/browser/late-font-tabs', LateFontTabsPage::class)->middleware('web');

    $page = visitManyTabsOnPhone('underline', '/browser/late-font-tabs?tab=tab-7');

    expect($page->script(phoneBarScript(<<<'SCRIPT'
        await document.fonts.ready;
        await tick();
        const face = [...document.fonts].find((candidate) => candidate.family.includes('Late Tabs Font'));

        return { loaded: face?.status === 'loaded', clear: clearOfFade('tab', 'tab-7') };
        SCRIPT)))->toBe(['loaded' => true, 'clear' => true]);

    $page->assertNoJavaScriptErrors();
});
