// Flux shows the tooltip of a sidebar item only in the collapsed sidebar. app.css also shows it for a label that this marks as cut.
// A label can change its width, for example when a parent opens or a badge shows, so each hover and each focus measures it again.
export default function cutLabels() {
    const mark = ({ target }) => {
        const tooltip = target.closest('ui-tooltip');

        if (!tooltip) {
            return;
        }

        const label = tooltip.querySelector('[data-navigation-label]');

        if (!label) {
            return;
        }

        tooltip.toggleAttribute('data-label-cut', label.scrollWidth > label.clientWidth);
    };

    document.addEventListener('pointerover', mark, true);
    document.addEventListener('focusin', mark, true);
}
