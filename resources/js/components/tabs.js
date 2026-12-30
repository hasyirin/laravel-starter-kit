function markSelected(item, selected) {
    if (item.hasAttribute('data-flux-tab')) {
        item.toggleAttribute('data-selected', selected);
        item.setAttribute('aria-selected', String(selected));
    } else {
        item.toggleAttribute('data-current', selected);

        if (selected) {
            item.setAttribute('aria-current', 'page');
        } else {
            item.removeAttribute('aria-current');
        }
    }
}

function isSelected(item) {
    return item.getAttribute('aria-selected') === 'true' || item.getAttribute('aria-current') === 'page';
}

function ownElements(componentRoot, selector) {
    return [...componentRoot.querySelectorAll(selector)].filter((element) => element.closest('[wire\\:id]') === componentRoot);
}

function hasPanel(componentRoot, slug) {
    return ownElements(componentRoot, '[data-tab-panel]').some((panel) => panel.dataset.tabPanel === slug);
}

function isModifiedClick(event) {
    return event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey;
}

function reveal(root, slug) {
    const item = [...root.querySelectorAll('[data-tab]')].find((element) => element.dataset.tab === slug);
    const area = root.closest('ui-tabs-scroll-area') ?? root;

    if (!item || area.scrollWidth <= area.clientWidth) {
        return;
    }

    const fade = area.localName === 'ui-tabs-scroll-area' ? 6 * parseFloat(getComputedStyle(document.documentElement).fontSize) : 0;
    const clearWidth = area.clientWidth - fade;
    const box = item.getBoundingClientRect();
    const left = box.left - area.getBoundingClientRect().left;
    const right = left + box.width;

    if (left >= 0 && right <= clearWidth) {
        return;
    }

    const centered = (left + right - area.clientWidth) / 2;

    area.scrollLeft += Math.min(Math.max(centered, right - clearWidth), left);
}

export default function tabs() {
    return {
        init() {
            const root = this.$root;
            let latestClick = 0;
            let dimTimer;
            const linkOf = (event) => event.target.closest?.('[data-tab][href]');
            const revealCurrent = () => reveal(root, this.$wire.tab || root.dataset.tabsDefault);

            // Back and forward set the property before the morph moves the mark, so reveal the watched slug, not the marked tab.
            this.$wire.$watch('tab', (slug) => reveal(root, slug || root.dataset.tabsDefault));

            const area = root.closest('ui-tabs-scroll-area');

            // A bar that appears later, a web font, and a new badge all change sizes, so each size change reveals again.
            this.resizeObserver = new ResizeObserver(revealCurrent);
            [area ?? root, root, ...root.querySelectorAll('[data-tab]')].forEach((element) => this.resizeObserver.observe(element));

            // Flux keeps the fade position in an inline style, and a morph removes it.
            this.styleObserver = new MutationObserver(() => {
                if (!area.style.getPropertyValue('--flux-scroll-percentage')) {
                    area.updateScrollVariable();
                }
            });

            if (area) {
                this.styleObserver.observe(area, { attributeFilter: ['style'] });
            }

            // A mouse press must not move the bar under the pointer, so only keyboard focus reveals. Flux moves the focus on arrow keys without :focus-visible, but marks it with data-focus.
            root.addEventListener('focusin', (event) => {
                const item = event.target.closest?.('[data-tab]');

                if (item?.matches(':focus-visible, [data-focus]')) {
                    reveal(root, item.dataset.tab);
                }
            });

            // Other components can change the URL without this bar rendering again.
            const refreshHref = (event) => {
                const item = linkOf(event);

                if (!item) {
                    return;
                }

                const { tabsKey: key, tabsDefault: defaultSlug } = root.dataset;
                const url = new URL(window.location.href);

                if (item.dataset.tab === defaultSlug) {
                    url.searchParams.delete(key);
                } else {
                    url.searchParams.set(key, item.dataset.tab);
                }

                item.href = url.toString();
            };

            ['pointerenter', 'focusin', 'pointerdown'].forEach((type) => root.addEventListener(type, refreshHref, true));

            root.addEventListener('click', (event) => {
                const item = linkOf(event);

                if (!item || isModifiedClick(event)) {
                    return;
                }

                event.preventDefault();

                const slug = item.dataset.tab;
                const defaultSlug = root.dataset.tabsDefault;

                reveal(root, slug);

                if (isSelected(item)) {
                    return;
                }

                const click = ++latestClick;
                const contents = ownElements(this.$wire.$el, '[data-tab-content]');
                const setPending = (pending) => contents.forEach((content) => content.toggleAttribute('data-tabs-pending', pending));

                root.querySelectorAll('[data-tab]').forEach((other) => markSelected(other, other === item));
                contents.forEach((content) => content.setAttribute('data-tabs-animate', ''));
                // The new fade length would replay a first paint fade that began less than that length ago on the panel that still shows.
                ownElements(this.$wire.$el, '[data-tab-panel]').forEach((panel) => panel.getAnimations().forEach((animation) => animation.cancel()));
                clearTimeout(dimTimer);
                setPending(false);

                // A rendered panel shows at once. Otherwise the current panel stays, and dims only when the server is slow.
                if (hasPanel(this.$wire.$el, slug)) {
                    this.$wire.tab = slug === defaultSlug ? '' : slug;
                } else {
                    dimTimer = setTimeout(() => setPending(true), 200);
                }

                // The server answers clicks in order, so the last click wins. A failed request gives the mark back to the current tab.
                this.$wire.switchTab(slug).finally(() => {
                    if (click === latestClick) {
                        clearTimeout(dimTimer);
                        setPending(false);

                        const current = this.$wire.tab || root.dataset.tabsDefault;

                        root.querySelectorAll('[data-tab]').forEach((other) => markSelected(other, other.dataset.tab === current));
                        reveal(root, current);
                    }
                });
            });
        },

        destroy() {
            this.resizeObserver.disconnect();
            this.styleObserver.disconnect();
        },
    };
}
