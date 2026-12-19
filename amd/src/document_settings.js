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
 * File documentation for amd/src/document_settings.js.
 *
 * @package   mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import Config from 'core/config';
import {deleteCancel, exception} from 'core/notification';

/**
 * Obtain confirmation for this checkbox without changing the activity yet.
 *
 * @param {HTMLInputElement} checkbox The removal checkbox.
 * @param {HTMLInputElement} token The corresponding native form field.
 * @param {object} settings Labels and the course module ID.
 */
const confirmRemoval = async(checkbox, token, settings) => {
    const body = document.createElement('p');
    body.textContent = settings.warning.replace('{filename}', () => checkbox.dataset.documentFilename);
    await deleteCancel(settings.title, body.outerHTML, settings.confirm, async() => {
        checkbox.disabled = true;
        try {
            const response = await fetch(Config.wwwroot + '/mod/pdfworkspace/delete_document.php', {
                method: 'POST',
                body: new URLSearchParams({
                    sesskey: Config.sesskey,
                    id: settings.cmid,
                    document: checkbox.dataset.documentRemovalId,
                }),
            });
            const result = await response.json();
            if (!response.ok || !result.confirmation) {
                throw new Error(result.message || result.error || response.statusText);
            }
            token.value = result.confirmation;
            checkbox.checked = true;
            checkbox.dispatchEvent(new Event('change', {bubbles: true}));
        } catch (error) {
            exception(error);
        } finally {
            checkbox.disabled = false;
            if (checkbox.checked) {
                document.querySelector('[data-pdfworkspace-undo="' + checkbox.name.replace('removedocument_', '') + '"]')?.focus();
            }
        }
    }, null, {triggerElement: checkbox.closest('.pdfworkspace-document-setting')?.querySelector('[data-file-remove]') || checkbox});
};

/**
 * Enable the batch selection when the existing upload field contains new files.
 */
export function initProtectedUploads() {
    const row = document.querySelector('[data-pdfworkspace-protected-uploads]');
    const mode = row?.querySelector('select');
    const field = document.getElementById('fitem_id_files');
    const selection = row?.closest('form')?.elements.namedItem('protecteduploads');
    const picker = field?.querySelector('.filemanager');
    if (!mode || !selection || !picker) {
        return;
    }
    mode.value = selection.value;
    if (row.dataset.pdfworkspaceProtectedUploads !== '1') {
        return;
    }
    mode.addEventListener('change', () => {
        selection.value = mode.value;
    });
    const update = () => {
        mode.disabled = picker.classList.contains('fm-updating')
            || !picker.querySelector('.fp-content .fp-file .fp-filename');
    };
    const observer = new MutationObserver(update);
    observer.observe(picker, {childList: true, subtree: true, attributes: true, attributeFilter: ['class']});
    update();
}

/**
 * Apply the usual confirmation and remove state for a saved PDF.
 *
 * @param {HTMLElement} row
 * @param {HTMLInputElement} remove
 * @param {?HTMLInputElement} include
 * @param {object} settings
 * @param {Function} onChange Update the draft list and its removal notice.
 */
function initRemoval(row, remove, include, settings, onChange) {
    const token = remove.dataset.documentRemovalId
        ? remove.form.elements.namedItem('confirmremovedocument_' + remove.dataset.documentRemovalId) : null;
    const update = () => {
        row.classList.toggle('pdfworkspace-document-removing', remove.checked);
        row.hidden = remove.checked;
        if (include) {
            include.disabled = remove.checked;
        }
    };
    remove.addEventListener('change', () => {
        if (token && !remove.checked) {
            token.value = '';
        }
        if (token && remove.checked && !token.value) {
            remove.checked = false;
            confirmRemoval(remove, token, settings).catch(exception);
        }
        update();
        onChange(row, remove.checked);
    });
    if (token && !token.value) {
        remove.checked = false;
    }
    update();
}

let initialised = false;
export function init(settings) {
    if (initialised) return;
    initialised = true;
        const region = document.getElementById('id_existingdocuments');
        const labels = region?.querySelector('.pdfworkspace-order-labels');
        if (!region || !labels) { return; }
        const allRows = () => Array.from(region.querySelectorAll('.pdfworkspace-document-setting'));
        const rows = () => allRows().filter(row => !row.hidden);
        const pending = region.querySelector('[data-pdfworkspace-removals]');
        const pendingList = pending?.querySelector('[data-pdfworkspace-removal-list]');
        const updatePending = () => {
            if (!pending || !pendingList) { return; }
            pendingList.replaceChildren();
            const removed = allRows().filter(row => row.querySelector('input[type="checkbox"][name^="removedocument_"]').checked);
            pending.hidden = !removed.length;
            for (const row of removed) {
                const remove = row.querySelector('input[type="checkbox"][name^="removedocument_"]');
                const item = document.createElement('li');
                item.className = 'my-1';
                const title = row.querySelector('.pdfworkspace-document-filename').textContent.trim();
                const undo = document.createElement('button');
                undo.type = 'button';
                undo.className = 'pdfworkspace-order-action ml-2 ms-2';
                undo.dataset.pdfworkspaceUndo = remove.name.replace('removedocument_', '');
                undo.title = settings.undo;
                const restore = document.createElement('i');
                restore.className = 'fa fa-undo';
                restore.setAttribute('aria-hidden', 'true');
                undo.append(restore);
                undo.setAttribute('aria-label', settings.undo + ': ' + title);
                undo.addEventListener('click', () => {
                    remove.checked = false;
                    remove.dispatchEvent(new Event('change', {bubbles: true}));
                    row.querySelector('[data-file-remove]').focus();
                });
                item.append(document.createTextNode(title), undo);
                pendingList.append(item);
            }
        };
        let dragging = null;
        function update(announce) {
            rows().forEach((row, index, all) => {
                row.querySelector('input[name^="exportorder_"]').value = index + 1;
                row.querySelector('[data-direction="up"]').disabled = index === 0;
                row.querySelector('[data-direction="down"]').disabled = index === all.length - 1;
            });
            if (announce) {
                labels.textContent = labels.dataset.order + ': ' +
                    rows().map(row => row.querySelector('.pdfworkspace-document-filename').textContent).join(' → ');
            }
        }
        for (const input of region.querySelectorAll('input[name^="exportorder_"]')) {
            const row = input.closest('[data-groupname^="documentrow_"]');
            const filename = row?.querySelector('.pdfworkspace-document-filename');
            const name = row?.querySelector('.pdfworkspace-document-info') || filename;
            const group = name?.parentElement;
            if (!row || !group) { continue; }
            row.classList.add('pdfworkspace-document-setting');
            const holder = input.closest('.fitem') === row ? input : input.closest('.fitem');
            const controls = document.createElement('span');
            controls.className = 'pdfworkspace-order-controls';
            controls.setAttribute('role', 'group');
            controls.setAttribute('aria-label', settings.actions + ': ' + filename.textContent.trim());
            holder.replaceWith(controls);
            input.type = 'hidden';
            controls.append(input);
            for (const [direction, icon, title] of [
                ['up', 'arrow-up', labels.dataset.up], ['down', 'arrow-down', labels.dataset.down],
                ['drag', 'arrows', labels.dataset.drag],
            ]) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'pdfworkspace-order-action' + (direction === 'drag' ? ' pdfworkspace-drag' : '');
                button.title = title;
                button.setAttribute('aria-label', title + ': ' + row.querySelector('.pdfworkspace-document-filename').textContent);
                button.dataset.direction = direction;
                const glyph = document.createElement('i');
                glyph.className = 'fa fa-' + icon;
                glyph.setAttribute('aria-hidden', 'true');
                button.append(glyph);
                controls.append(button);
                if (direction === 'drag') {
                    button.draggable = true;
                    button.addEventListener('dragstart', event => {
                        dragging = row;
                        event.dataTransfer.effectAllowed = 'move';
                        event.dataTransfer.setData('text/plain', input.name);
                        row.classList.add('pdfworkspace-document-dragging');
                    });
                    button.addEventListener('dragend', () => {
                        row.classList.remove('pdfworkspace-document-dragging');
                        dragging = null;
                        update(true);
                    });
                } else {
                    button.addEventListener('click', () => {
                        const all = rows();
                        const index = all.indexOf(row);
                        const other = all[index + (direction === 'up' ? -1 : 1)];
                        if (other) {
                            other.parentElement.insertBefore(row, direction === 'up' ? other : other.nextSibling);
                            update(true);
                            const opposite = direction === 'up' ? 'down' : 'up';
                            (button.disabled ? row.querySelector('[data-direction="' + opposite + '"]') : button).focus();
                        }
                    });
                }
            }
            row.addEventListener('dragover', event => {
                if (dragging && dragging !== row) {
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'move';
                }
            });
            row.addEventListener('drop', event => {
                if (!dragging || dragging === row) { return; }
                event.preventDefault();
                const box = row.getBoundingClientRect();
                const after = event.clientY > box.top + box.height / 2;
                row.parentElement.insertBefore(dragging, after ? row.nextSibling : row);
                update(true);
            });
            const remove = row.querySelector('input[type="checkbox"][name^="removedocument_"]');
            const include = row.querySelector('input[type="checkbox"][name^="exportincluded_"]');
            const grid = document.createElement('div');
            grid.className = 'pdfworkspace-document-row';
            group.prepend(grid);
            // Keep the native fields for validation and no-JavaScript fallback.
            const checkboxCell = field => field.closest('label, .form-check') || field;
            grid.append(name, include ? checkboxCell(include) : document.createElement('span'), controls);
            const nativeRemoval = checkboxCell(remove);
            nativeRemoval.hidden = true;
            controls.append(nativeRemoval);
            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'pdfworkspace-order-action text-danger';
            removeButton.disabled = remove.disabled;
            removeButton.title = remove.title;
            removeButton.dataset.fileRemove = '';
            removeButton.setAttribute('aria-label', settings.remove + ': ' + filename.textContent.trim());
            const trash = document.createElement('i');
            trash.className = 'fa fa-trash';
            trash.setAttribute('aria-hidden', 'true');
            removeButton.append(trash);
            removeButton.addEventListener('click', () => {
                remove.checked = true;
                remove.dispatchEvent(new Event('change', {bubbles: true}));
            });
            controls.append(removeButton);
            initRemoval(row, remove, include, settings, (changed, removed) => {
                update(true);
                updatePending();
                if (removed) {
                    const id = remove.name.replace('removedocument_', '');
                    queueMicrotask(() => pendingList?.querySelector('[data-pdfworkspace-undo="' + id + '"]')?.focus());
                }
            });
        }
        if (rows().length) { update(false); }
        updatePending();
}
