/**
 * This file is part of Moodle - https://moodle.org/
 *
 * Moodle is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Moodle is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Moodle. If not, see <https://www.gnu.org/licenses/>.
 *
 * Document navigation, independent of the PDF and discussion viewers.
 * @module mod_pdfworkspace/document_navigation
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Enhance server-rendered links without changing their destinations or access checks. */
export const init = () => {
    document.querySelectorAll('[data-document-navigation]').forEach(root => {
        if (root.dataset.navigationReady) {
            return;
        }
        root.dataset.navigationReady = '1';
        const rail = root.querySelector('.pdfworkspace-documentrail');
        const tabs = root.querySelector('.pdfworkspace-documenttabs');
        const previous = root.querySelector('[data-document-scroll="previous"]');
        const next = root.querySelector('[data-document-scroll="next"]');
        const picker = root.querySelector('details');
        const trigger = picker.querySelector('summary');
        const panel = picker.querySelector('.pdfworkspace-documentpicker-panel');
        const list = picker.querySelector('.pdfworkspace-documentchoices');
        const search = picker.querySelector('[data-document-search]');
        const status = picker.querySelector('[data-document-search-status]');
        const empty = picker.querySelector('[data-document-no-results]');
        const choices = [...picker.querySelectorAll('[data-document-choice]')];
        const rtl = () => getComputedStyle(tabs).direction === 'rtl';
        const normalise = text => text.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase();
        const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const positionList = () => {
            if (!picker.open) {
                return;
            }
            const bounds = trigger.getBoundingClientRect();
            const above = bounds.top - 16;
            const below = window.innerHeight - bounds.bottom - 16;
            const upwards = below < 240 && above > below;
            picker.classList.toggle('pdfworkspace-documentpicker-upwards', upwards);
            const overhead = panel.offsetHeight - list.clientHeight;
            list.style.maxHeight = Math.max(80, Math.min(352, (upwards ? above : below) - overhead - 8)) + 'px';
        };

        const update = () => {
            const overflow = tabs.scrollWidth > rail.clientWidth + 1;
            previous.hidden = next.hidden = !overflow;
            if (!overflow) {
                return;
            }
            const visible = tabs.getBoundingClientRect();
            const first = tabs.firstElementChild.getBoundingClientRect();
            const last = tabs.lastElementChild.getBoundingClientRect();
            previous.disabled = rtl() ? first.right <= visible.right + 1 : first.left >= visible.left - 1;
            next.disabled = rtl() ? last.left >= visible.left - 1 : last.right <= visible.right + 1;
        };
        // Move only the horizontal strip: opening a document must not move the whole page.
        const reveal = tab => {
            if (!tab) {
                return;
            }
            const visible = tabs.getBoundingClientRect();
            const target = tab.getBoundingClientRect();
            let distance = 0;
            if (target.width > visible.width) {
                distance = rtl() ? target.right - visible.right : target.left - visible.left;
            } else if (target.left < visible.left) {
                distance = target.left - visible.left;
            } else if (target.right > visible.right) {
                distance = target.right - visible.right;
            }
            tabs.scrollBy({left: distance, behavior: 'auto'});
            update();
        };
        const filter = () => {
            const query = normalise(search.value.trim());
            let count = 0;
            choices.forEach(choice => {
                const text = choice.querySelector('[data-document-choice-title]').textContent;
                choice.hidden = !normalise(text + ' ' + choice.dataset.documentFilename).includes(query);
                count += choice.hidden ? 0 : 1;
            });
            empty.hidden = count !== 0;
            status.textContent = status.dataset.resultsTemplate.replace('{count}', count);
            positionList();
        };
        const syncTitles = () => {
            choices.forEach(choice => {
                const tab = tabs.querySelector('[data-document-id="' + choice.dataset.documentChoice + '"]');
                const link = tab.querySelector('.pdfworkspace-documenttab-link');
                if (link) {
                    choice.querySelector('[data-document-choice-title]').textContent = link.textContent;
                }
            });
            filter();
        };
        const close = (returnfocus = false) => {
            picker.open = false;
            if (returnfocus) {
                trigger.focus({preventScroll: true});
            }
        };
        previous.addEventListener('click', () => tabs.scrollBy({
            left: (rtl() ? 1 : -1) * Math.max(100, tabs.clientWidth * .8),
            behavior: reducedMotion() ? 'auto' : 'smooth',
        }));
        next.addEventListener('click', () => tabs.scrollBy({
            left: (rtl() ? -1 : 1) * Math.max(100, tabs.clientWidth * .8),
            behavior: reducedMotion() ? 'auto' : 'smooth',
        }));
        tabs.addEventListener('scroll', update, {passive: true});
        tabs.addEventListener('focusin', event => reveal(event.target.closest('[data-document-id]')));
        search.closest('label').hidden = false;
        search.hidden = status.hidden = false;
        search.addEventListener('input', filter);
        picker.addEventListener('toggle', () => {
            if (picker.open) {
                search.value = '';
                syncTitles();
                search.focus({preventScroll: true});
            }
        });
        picker.addEventListener('keydown', event => {
            if (!picker.open) {
                return;
            }
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(true);
                return;
            }
            const links = choices.filter(choice => !choice.hidden).map(choice => choice.querySelector('a'));
            const index = links.indexOf(document.activeElement);
            let target;
            if (event.key === 'ArrowDown') {
                target = links[index < 0 ? 0 : (index + 1) % links.length];
            } else if (event.key === 'ArrowUp') {
                target = links[index < 0 ? links.length - 1 : (index - 1 + links.length) % links.length];
            } else if (index >= 0 && event.key === 'Home') {
                target = links[0];
            } else if (index >= 0 && event.key === 'End') {
                target = links[links.length - 1];
            }
            if (target) {
                event.preventDefault();
                target.focus();
            }
        });
        document.addEventListener('click', event => {
            if (picker.open && !picker.contains(event.target)) {
                close();
            }
        });
        picker.addEventListener('focusout', event => {
            if (event.relatedTarget && !picker.contains(event.relatedTarget)) {
                close();
            }
        });
        let frame;
        const refresh = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                syncTitles();
                update();
                const focused = document.activeElement?.closest('[data-document-id]');
                reveal(focused && tabs.contains(focused) ? focused : tabs.querySelector('.is-active'));
                positionList();
            });
        };
        new MutationObserver(refresh).observe(tabs, {childList: true, subtree: true, characterData: true});
        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(refresh).observe(rail);
        }
        window.addEventListener('resize', refresh, {passive: true});
        document.addEventListener('scroll', positionList, {capture: true, passive: true});
        if (document.fonts) {
            document.fonts.ready.then(refresh);
        }
        refresh();
    });
};
