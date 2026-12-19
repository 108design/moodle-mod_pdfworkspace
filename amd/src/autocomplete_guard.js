// This file is part of Moodle - https://moodle.org/
/**
 * Avoid native autocomplete navigation without an enabled suggestion.
 *
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license 108design Software License; see LICENSE.md
 */

let installed = false;

/**
 * Keep the native search/selection handlers, except their invalid arrow navigation.
 * Delegation also covers fields inserted by a native dynamic form after page load.
 */
export const init = () => {
    if (installed) {
        return;
    }
    installed = true;
    document.addEventListener('keydown', event => {
        const key = event.key || ({38: 'ArrowUp', 40: 'ArrowDown'}[event.keyCode]);
        if (key !== 'ArrowUp' && key !== 'ArrowDown') {
            return;
        }
        const input = event.target;
        if (!(input instanceof Element) || !input.matches(
            '.form-autocomplete-input input[aria-owns][role="combobox"], ' +
            '.form-autocomplete-input input[aria-owns][role="textbox"]'
        )) {
            return;
        }
        // A closed Down opens/refetches suggestions through Moodle's own handler.
        if (key === 'ArrowDown' && input.getAttribute('aria-expanded') !== 'true') {
            return;
        }
        const owned = (input.getAttribute('aria-owns') || '').split(/\s+/);
        const suggestions = owned.map(id => document.getElementById(id)).find(
            node => node?.classList.contains('form-autocomplete-suggestions')
        );
        // Match Core's actual candidate and disabled tests, including its no-results row.
        const candidates = suggestions ? Array.from(suggestions.children).filter(
            node => !node.hasAttribute('aria-hidden')
        ) : [];
        if (candidates.some(node => !node.getAttribute('aria-disabled'))) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);
};
