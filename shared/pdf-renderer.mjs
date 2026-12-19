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
 * PDF Workspace integration with bundled PDF.js.
 * @package   mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Keep the Mozilla distribution unmodified and all document assets on this site.
import {getDocument, GlobalWorkerOptions, PasswordResponses, TextLayer, version} from './pdfjs/pdf.mjs';

import {requestPassword, PasswordCancelledError} from './password-dialog.mjs';
export {isPasswordCancelled, showPasswordCancelled} from './password-dialog.mjs';

const assets = new URL('./pdfjs/', import.meta.url);
GlobalWorkerOptions.workerSrc = new URL('pdf.worker.mjs', assets).href;
export {version};

export function loadDocument(url) {
    const task = getDocument({
        url,
        cMapUrl: new URL('cmaps/', assets).href,
        cMapPacked: true,
        standardFontDataUrl: new URL('standard_fonts/', assets).href,
        wasmUrl: new URL('wasm/', assets).href,
        iccUrl: new URL('iccs/', assets).href,
        // Embedded PDF JavaScript is not needed for annotation.
        isEvalSupported: false,
    });
    const controller = new AbortController();
    let cancelled = false;
    let destroyed = false;
    const destroy = () => {
        if (!destroyed) {
            destroyed = true;
            void task.destroy().catch(() => {});
        }
    };
    let rejectCancellation;
    const cancellation = new Promise((resolve, reject) => { rejectCancellation = reject; });
    const cancel = () => {
        if (cancelled) {
            return;
        }
        cancelled = true;
        controller.abort();
        rejectCancellation(new PasswordCancelledError());
        destroy();
    };
    task.onPassword = (updatePassword, reason) => {
        requestPassword({incorrect: reason === PasswordResponses.INCORRECT_PASSWORD, signal: controller.signal})
            .then(password => {
                if (!cancelled) {
                    updatePassword(password);
                }
            }, cancel);
    };
    window.addEventListener('pagehide', cancel, {once: true});
    return Promise.race([task.promise, cancellation]).then(pdf => {
        // A loaded viewer may enter the browser back/forward cache. Keep that document usable.
        window.removeEventListener('pagehide', cancel);
        return pdf;
    }, error => {
        window.removeEventListener('pagehide', cancel);
        controller.abort();
        destroy();
        throw error;
    });
}

/**
 * Supply on-demand JPEG pages to the regular canvas and annotation layer.
 *
 * @param {string[]} urls Authenticated, activity-scoped page URLs
 * @returns {{numPages: number, getPage: function}}
 */
export function loadPageImages(urls) {
    const pages = new Map();
    return {
        numPages: urls.length,
        getPage(number) {
            if (!pages.has(number)) {
                const image = new Image();
                image.src = urls[number - 1];
                const page = image.decode().then(() => {
                    // Use the same logical width at every zoom and on every device.
                    const width = 595;
                    const height = width * image.naturalHeight / image.naturalWidth;
                    return {
                        imageOnly: true,
                        rotate: 0,
                        getViewport({scale, rotation = 0}) {
                            const sideways = rotation % 180 !== 0;
                            return {
                                width: (sideways ? height : width) * scale,
                                height: (sideways ? width : height) * scale,
                                userUnit: 1, scale, rotation,
                            };
                        },
                        render({canvasContext, viewport, transform}) {
                            const promise = Promise.resolve().then(() => {
                                canvasContext.save();
                                canvasContext.setTransform(...transform);
                                canvasContext.translate(viewport.width / 2, viewport.height / 2);
                                canvasContext.rotate(viewport.rotation * Math.PI / 180);
                                const w = width * viewport.scale;
                                const h = height * viewport.scale;
                                canvasContext.drawImage(image, -w / 2, -h / 2, w, h);
                                canvasContext.restore();
                            });
                            return {promise};
                        },
                    };
                });
                pages.set(number, page);
                page.catch(() => pages.delete(number));
            }
            return pages.get(number);
        },
    };
}

export async function renderTextLayer(page, container, viewport) {
    if (page.imageOnly) {
        return;
    }
    const structure = page.getStructTree?.().catch(() => null);
    const stream = page.streamTextContent({includeMarkedContent: true});
    const layer = new TextLayer({
        textContentSource: stream.pipeThrough(new TransformStream({
            transform(chunk, controller) {
                if (chunk.lang) {
                    container.lang = chunk.lang;
                }
                controller.enqueue(chunk);
            },
        })),
        container,
        viewport,
    });
    await layer.render();
    const tree = await structure;
    if (tree) {
        applyStructure(container, tree);
    }
}

const roles = new Map(Object.entries({
    P: 'paragraph', L: 'list', LI: 'listitem', Table: 'table', TR: 'row', TH: 'columnheader',
    TD: 'cell', THead: 'rowgroup', TBody: 'rowgroup', TFoot: 'rowgroup', BlockQuote: 'blockquote',
    Code: 'code', Figure: 'figure', Note: 'note', Sect: 'group', H: 'heading',
}));

// Keep PDF.js's positioned spans as the single source of text. Move whole marked runs
// into layout-neutral wrappers in logical order only after validating their references.
function applyStructure(container, tree) {
    const runs = new Map();
    for (const run of container.querySelectorAll('.markedContent[id]')) {
        const id = run.id;
        run.removeAttribute('id');
        if (run.closest('[aria-hidden="true"]')) {
            continue;
        }
        // Ambiguous or nested runs must remain in their original text layer.
        if (runs.has(id) || run.querySelector('.markedContent[id]')) {
            return;
        }
        runs.set(id, run);
    }
    const moves = new Map();
    let remaining = 20000;
    let valid = true;
    const build = (node, parent, depth) => {
        if (!valid || --remaining < 0 || depth > 64) {
            valid = false;
            return;
        }
        if (!node || typeof node !== 'object' || (node.children && !Array.isArray(node.children))) {
            valid = false;
            return;
        }
        if (node.type === 'content') {
            const run = runs.get(node.id);
            if (run && !moves.has(run)) {
                const slot = document.createComment('PDF content');
                parent.append(slot);
                moves.set(run, slot);
            }
            return;
        }
        const wrapper = document.createElement('span');
        wrapper.className = 'markedContent';
        const heading = /^H([1-6])$/.exec(node.role);
        if (heading) {
            wrapper.setAttribute('role', 'heading');
            wrapper.setAttribute('aria-level', heading[1]);
        } else if (roles.has(node.role)) {
            wrapper.setAttribute('role', node.role === 'TH' && node.scope === 'Row' ? 'rowheader' : roles.get(node.role));
        }
        if (node.lang) {
            wrapper.lang = node.lang;
        }
        for (const child of node.children || []) {
            build(child, wrapper, depth + 1);
            if (!valid) {
                return;
            }
        }
        if (node.alt && ['Figure', 'Formula'].includes(node.role)) {
            wrapper.setAttribute('role', 'img');
            wrapper.setAttribute('aria-label', node.alt);
        }
        if (wrapper.hasChildNodes() || wrapper.hasAttribute('aria-label')) {
            parent.append(wrapper);
        }
    };
    const fragment = document.createDocumentFragment();
    build(tree, fragment, 0);
    if (!valid) {
        return;
    }
    for (const [run, slot] of moves) {
        slot.replaceWith(run);
    }
    container.append(fragment);
}
