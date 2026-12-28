function items(root) {
    return [...root.querySelectorAll('[data-card-list-items] > li')];
}

// A screen reader can skip a live region that gets the same text again, so every second message ends with a no-break space.
function announce(root) {
    const status = root.querySelector('[data-card-list-status]');
    const text = status.dataset.loaded;

    status.textContent = status.textContent === text ? `${text}\u00a0` : text;
}

export default function cardList() {
    let media;
    let follow;
    let observer;
    let expected = null;

    return {
        choice: null,
        wide: false,

        init() {
            const root = this.$root;

            media = window.matchMedia('(min-width: 48rem)');
            follow = (event) => {
                this.wide = event.matches;
            };
            this.wide = media.matches;
            media.addEventListener('change', follow);

            observer = new MutationObserver(() => {
                if (expected === null) {
                    return;
                }

                const first = items(root)[expected];

                expected = null;

                if (!first) {
                    return;
                }

                first.focus();
                announce(root);
            });
            observer.observe(root, { childList: true, subtree: true });
        },

        destroy() {
            media.removeEventListener('change', follow);
            observer.disconnect();
        },

        pressed(view) {
            if (this.choice !== null) {
                return this.choice === view;
            }

            return view === (this.wide ? 'rows' : 'grid');
        },

        choose(view) {
            this.choice = view;
        },

        expectMore() {
            expected = items(this.$root).length;
        },
    };
}
