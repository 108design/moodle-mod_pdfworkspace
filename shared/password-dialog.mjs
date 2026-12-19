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
/*
 * PDF Workspace: browser-only PDF opening passwords.
 * @package mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

let sequence = 0;

/** Values are registered by view.php before either viewer starts. */
const text = key => globalThis.M.str.pdfworkspace['pdfpassword_' + key];

/** A deliberate cancellation is different from a broken PDF or a failed file request. */
export class PasswordCancelledError extends Error {
    constructor() {
        super(text('cancelled'));
        this.name = 'PDFPasswordCancelledError';
    }
}

export const isPasswordCancelled = error => error?.name === 'PDFPasswordCancelledError';

/** Prompt only in the current document; no storage, form action or network request. */
export function requestPassword({incorrect = false, signal} = {}) {
    return new Promise((resolve, reject) => {
        if (signal?.aborted) {
            reject(new PasswordCancelledError());
            return;
        }
        const previousFocus = document.activeElement;
        const id = 'pdfworkspace-password-' + ++sequence;
        const dialog = document.createElement('dialog');
        dialog.className = 'pdfworkspace-password-dialog';
        dialog.setAttribute('aria-labelledby', id + '-title');
        dialog.setAttribute('aria-describedby', id + '-description');
        const form = document.createElement('form');
        form.className = 'modal-content';
        form.autocomplete = 'off';
        const header = document.createElement('div');
        header.className = 'modal-header';
        const title = document.createElement('h2');
        title.className = 'modal-title h5';
        title.id = id + '-title';
        title.textContent = text('title');
        header.append(title);
        const body = document.createElement('div');
        body.className = 'modal-body';
        const description = document.createElement('p');
        description.id = id + '-description';
        description.textContent = text('description');
        const label = document.createElement('label');
        label.htmlFor = id + '-input';
        label.textContent = text('label');
        const input = document.createElement('input');
        input.id = id + '-input';
        input.type = 'password';
        input.className = 'form-control';
        input.required = true;
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.setAttribute('autocapitalize', 'none');
        const help = document.createElement('small');
        help.id = id + '-help';
        help.className = 'form-text text-muted';
        help.textContent = text('help');
        const error = document.createElement('p');
        error.id = id + '-error';
        error.className = 'text-danger mt-2 mb-0';
        error.setAttribute('role', 'alert');
        error.textContent = incorrect ? text('incorrect') : '';
        error.hidden = !incorrect;
        input.setAttribute('aria-describedby', help.id + (incorrect ? ' ' + error.id : ''));
        input.setAttribute('aria-invalid', incorrect ? 'true' : 'false');
        body.append(description, label, input, help, error);
        const footer = document.createElement('div');
        footer.className = 'modal-footer';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn btn-secondary';
        cancel.textContent = text('cancel');
        const open = document.createElement('button');
        open.type = 'submit';
        open.className = 'btn btn-primary';
        open.textContent = text('open');
        footer.append(cancel, open);
        form.append(header, body, footer);
        dialog.append(form);
        let settled = false;
        const finish = (accepted, value) => {
            if (settled) {
                return;
            }
            settled = true;
            input.value = '';
            signal?.removeEventListener('abort', abort);
            dialog.remove();
            if (previousFocus?.isConnected) {
                previousFocus.focus({preventScroll: true});
            }
            if (accepted) {
                resolve(value);
            } else {
                reject(new PasswordCancelledError());
            }
        };
        const abort = () => finish(false);
        cancel.addEventListener('click', abort);
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            abort();
        });
        dialog.addEventListener('close', abort);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (input.value.length > 0) {
                // Spaces can be significant in a PDF password.
                finish(true, input.value);
            }
        });
        signal?.addEventListener('abort', abort, {once: true});
        try {
            document.body.append(dialog);
            dialog.showModal();
            input.focus();
        } catch (error) {
            input.value = '';
            dialog.remove();
            signal?.removeEventListener('abort', abort);
            reject(error);
        }
    });
}

/** Keep cancellation recoverable without a page reload or an error notification. */
export function showPasswordCancelled(container, retry) {
    const message = document.createElement('div');
    message.className = 'alert alert-info pdfworkspace-password-cancelled';
    const status = document.createElement('span');
    status.textContent = text('cancelled');
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-secondary';
    button.textContent = text('retry');
    button.addEventListener('click', () => {
        message.remove();
        retry();
    }, {once: true});
    message.append(status, button);
    container.replaceChildren(message);
    button.focus({preventScroll: true});
}
