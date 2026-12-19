// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle. If not, see <https://www.gnu.org/licenses/>.

/**
 * Refresh technical findings in place, keeping forms and keyboard focus stable.
 * @module mod_pdfworkspace/management
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import Config from 'core/config';
import * as Templates from 'core/templates';
import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import {exception} from 'core/notification';

/**
 * Initialise the management page. No check is started by reading its status.
 * @param {Object} settings Labels, module identity and the one-shot upload receipt.
 */
export const init = async(settings) => {
    let modal;
    let receiptStatus;
    let lastSummary = '';
    if (settings.receipt) {
        const body = document.createElement('div');
        const message = document.createElement('p');
        message.textContent = settings.body;
        receiptStatus = document.createElement('p');
        receiptStatus.setAttribute('role', 'status');
        const link = document.createElement('a');
        link.className = 'btn btn-primary';
        link.href = settings.url;
        link.textContent = settings.results;
        body.append(message, receiptStatus, link);
        modal = await Modal.create({title: settings.title, body: body.outerHTML, removeOnClose: true,
            returnElement: document.querySelector('[data-pdfworkspace-upload-results]')});
        modal.getRoot().on(ModalEvents.hidden, () => {
            receiptStatus = null;
            queueMicrotask(() => document.querySelector('[data-pdfworkspace-upload-results]')?.focus());
        });
        modal.show();
    }
    const filter = document.getElementById('pdfworkspace-check-filter');
    const applyFilter = () => {
        document.querySelectorAll('[data-pdfworkspace-check-document]').forEach(card => {
            card.hidden = filter && filter.value !== 'all' && card.dataset.checkGroup !== filter.value;
        });
    };
    filter?.addEventListener('change', applyFilter);
    const expires = Date.now() + 10 * 60 * 1000;
    let stopped = false;
    let timer;
    let controller;
    const refresh = async() => {
        if (stopped || Date.now() >= expires) {
            return;
        }
        if (document.hidden) {
            timer = setTimeout(refresh, 4000);
            return;
        }
        controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            const params = new URLSearchParams({id: settings.cmid, sesskey: Config.sesskey});
            if (settings.receipt) {
                settings.documents?.forEach(id => params.append('receiptids[]', id));
                settings.protected?.forEach(id => params.append('protectedids[]', id));
            }
            const response = await fetch(Config.wwwroot + '/mod/pdfworkspace/check_status.php?' + params,
                {signal: controller.signal, credentials: 'same-origin', cache: 'no-store'});
            if (!response.ok) {
                throw new Error(settings.error);
            }
            const result = await response.json();
            if (stopped) {
                return;
            }
            for (const badge of document.querySelectorAll('[data-pdfworkspace-check-badge]')) {
                badge.textContent = result.badge;
            }
            if (result.summary !== lastSummary) {
                document.querySelectorAll('[data-pdfworkspace-check-summary]').forEach(node => {
                    node.textContent = result.summary;
                });
                // Native modals clone their supplied body. Use the actual mounted status node.
                if (receiptStatus && modal) {
                    modal.getBody().find('[role="status"]').text(result.receipt || result.summary);
                }
                lastSummary = result.summary;
            }
            if (receiptStatus && modal) {
                modal.getBody().find('[role="status"]').text(result.receipt || result.summary);
            }
            for (const doc of result.documents) {
                const card = document.querySelector('[data-pdfworkspace-check-document="' + doc.id + '"]');
                if (!card) {
                    const region = document.querySelector('[data-pdfworkspace-check-results]');
                    if (region && !region.querySelector('[data-new-documents]')) {
                        const notice = document.createElement('a');
                        notice.className = 'btn btn-secondary mb-3';
                        notice.dataset.newDocuments = '';
                        notice.href = window.location.href;
                        notice.textContent = settings.newdocuments;
                        region.prepend(notice);
                    }
                    continue;
                }
                if (card.dataset.checkVersion !== doc.version) {
                    continue;
                }
                card.dataset.checkGroup = doc.group;
                card.querySelector('[data-check-status]').textContent = doc.statuslabel;
                card.querySelector('[data-check-pages]').textContent = doc.pages;
                const action = card.querySelector('[data-check-action]');
                action.disabled = !doc.cancheck;
                action.textContent = doc.actionlabel;
                const findings = card.querySelector('[data-check-findings]');
                const fingerprint = JSON.stringify(doc.issues);
                if (findings.dataset.fingerprint !== fingerprint) {
                    const rendered = await Templates.renderForPromise('mod_pdfworkspace/accessibility_findings',
                        {issues: doc.issues});
                    if (stopped || card.dataset.checkVersion !== doc.version) {
                        return;
                    }
                    await Templates.replaceNodeContents(findings, rendered.html, rendered.js);
                    findings.dataset.fingerprint = fingerprint;
                }
            }
            applyFilter();
            if (result.pending) {
                timer = setTimeout(refresh, 4000);
            }
        } catch (error) {
            if (!stopped) {
                document.querySelectorAll('[data-pdfworkspace-check-summary]').forEach(node => {
                    node.textContent = settings.error;
                });
                if (receiptStatus && modal) {
                    modal.getBody().find('[role="status"]').text(settings.error);
                }
            }
        } finally {
            clearTimeout(timeout);
        }
    };
    window.addEventListener('pagehide', () => {
        stopped = true;
        clearTimeout(timer);
        controller?.abort();
    }, {once: true});
    refresh().catch(exception);
};
