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
 */
/**
 * Keep the optional reading version in sync with the current protected page.
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const panel = document.getElementById('pdfworkspace-reading');
if (panel) {
    const status = panel.querySelector('[role="status"]');
    const text = panel.querySelector('[data-reading-text]');
    const pageSelect = document.querySelector('#pdfworkspace-document-page select[name="page"]');
    let timer;
    let request;

    // The documents-only viewer submits Moodle's page selector on each change.
    const keepOpen = document.createElement('input');
    keepOpen.type = 'hidden';
    keepOpen.name = 'reading';
    keepOpen.value = '1';
    pageSelect?.form.append(keepOpen);

    const clear = () => {
        clearTimeout(timer);
        request?.abort();
        text.replaceChildren();
        text.removeAttribute('lang');
        status.textContent = '';
    };

    const loadPage = async(page, signal) => {
        const current = () => !signal.aborted && panel.open && Number(panel.dataset.page) === page;
        try {
            const url = new URL(panel.dataset.url);
            url.searchParams.set('page', String(page));
            const response = await fetch(url, {mode: 'same-origin', cache: 'no-store', signal});
            const data = response.ok ? await response.json() : null;
            if (!current()) {
                return;
            }
            if (data?.page !== page || !data.blocks?.length) {
                status.textContent = panel.dataset.missing;
                return;
            }
            const fragment = document.createDocumentFragment();
            for (const [role, value] of data.blocks) {
                const block = document.createElement(/^H[1-6]$/.test(role) ? role : 'p');
                block.textContent = value;
                fragment.append(block);
            }
            if (data.lang) {
                text.lang = data.lang;
            }
            text.replaceChildren(fragment);
            status.textContent = panel.dataset.label + ' ' + page;
        } catch {
            if (current()) {
                status.textContent = panel.dataset.missing;
            }
        }
    };

    const update = () => {
        clear();
        keepOpen.disabled = !panel.open;
        if (!panel.open) {
            return;
        }
        status.textContent = panel.dataset.loading;
        const page = Number(panel.dataset.page);
        if (page > 0) {
            request = new AbortController();
            // Skip pages crossed during rapid scrolling.
            timer = setTimeout(() => loadPage(page, request.signal), 120);
        }
    };

    new MutationObserver(update).observe(panel, {attributes: true, attributeFilter: ['data-page', 'open']});
    window.addEventListener('pagehide', clear);
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            update();
        }
    });
    update();
}
