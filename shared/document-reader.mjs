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
 * Document-only PDF viewer; deliberately has no annotation or discussion dependencies.
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {loadDocument, renderTextLayer, isPasswordCancelled, showPasswordCancelled}
    from './pdf-renderer.mjs?v=20261218-structure';

for (const root of document.querySelectorAll('[data-pdfworkspace-reader]')) {
    const select = root.querySelector('select');
    const status = root.querySelector('[role="status"]');
    const surface = root.querySelector('[data-reader-page]');
    let task;
    let rendering = false;
    let requested = true;
    let pdf;
    const loadingMessage = status.textContent;
    const fail = error => {
        if (isPasswordCancelled(error)) {
            status.textContent = '';
            showPasswordCancelled(surface, load);
            return;
        }
        status.textContent = root.dataset.error;
        console.error('PDF Workspace document reader', error);
    };
    const render = async () => {
        requested = true;
        if (rendering || !pdf) {
            return;
        }
        rendering = true;
        try {
            while (requested) {
                requested = false;
                const page = await pdf.getPage(Number(select.value));
                const scale = Math.max(0.1, surface.clientWidth / page.getViewport({scale: 1}).width);
                const viewport = page.getViewport({scale});
                const density = Math.min(window.devicePixelRatio || 1, 2);
                const canvas = document.createElement('canvas');
                canvas.setAttribute('aria-hidden', 'true');
                surface.setAttribute('role', 'group');
                surface.setAttribute('aria-label', select.labels[0].textContent + ' ' + select.value);
                canvas.width = Math.ceil(viewport.width * density);
                canvas.height = Math.ceil(viewport.height * density);
                canvas.style.width = '100%';
                canvas.style.height = 'auto';
                canvas.style.display = 'block';
                const layer = document.createElement('div');
                layer.className = 'textLayer';
                surface.style.setProperty('--scale-factor', scale);
                surface.style.setProperty('--total-scale-factor', scale);
                surface.replaceChildren(canvas, layer);
                task = page.render({canvasContext: canvas.getContext('2d'), viewport,
                    transform: density === 1 ? undefined : [density, 0, 0, density, 0, 0]});
                await task.promise;
                await renderTextLayer(page, layer, viewport);
                status.textContent = '';
            }
        } catch (error) {
            fail(error);
        } finally {
            rendering = false;
        }
    };
    select.addEventListener('change', render);
    const load = async () => {
        status.textContent = loadingMessage;
        try {
            pdf = await loadDocument(root.dataset.pdfworkspaceReader);
            for (let page = 1; page <= pdf.numPages; page++) {
                select.add(new Option(String(page), String(page)));
            }
            select.disabled = false;
            let lastWidth = 0;
            new ResizeObserver(entries => {
                const width = Math.floor(entries[0].contentRect.width);
                if (width > 0 && width !== lastWidth) {
                    lastWidth = width;
                    render();
                }
            }).observe(surface);
            await render();
        } catch (error) {
            fail(error);
        }
    };
    await load();
}
