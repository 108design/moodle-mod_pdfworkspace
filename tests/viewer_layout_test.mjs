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
 * PDF viewer layout and discussion tests.
 * @package   mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {readFile} from 'node:fs/promises';

const js = await readFile(new URL('../amd/src/viewer_layout.js', import.meta.url));
const {buildBubble, panelWidth, pageScale, pickAt, moved, turnedSize, orientPage} = await import('data:text/javascript;base64,' + js.toString('base64'));
const portrait = {width: 600, height: 900};
const landscape = {width: 900, height: 600};

test('Automatic uses the actual orientation of each page, including rotation', () => {
    assert.equal(pageScale('auto', 1200, 600, portrait), 2);
    assert.equal(pageScale('auto', 1200, 600, landscape), 1);
    assert.equal(pageScale('auto', 450, 600, landscape), 0.5);
});
test('Whole page and page width respond to the available space', () => {
    assert.equal(pageScale('page', 1200, 450, portrait), 0.5);
    assert.equal(pageScale('width', 1200, 450, portrait), 2);
    assert.equal(pageScale('width', 300, 450, portrait), 0.5);
});
test('Manual zoom is independent of panel width and page size', () => {
    assert.equal(pageScale('1.25', 300, 450, portrait), 1.25);
    assert.equal(pageScale('1.25', 900, 600, landscape), 1.25);
});

test('Clicks allow four CSS pixels, independent of direction', () => {
    const start = {clientX: 20, clientY: 60};
    assert.equal(moved(start, {clientX: 16, clientY: 60}), false);
    assert.equal(moved(start, {clientX: 17, clientY: 63}), true);
});

test('Select front to back and wrap, preserving the intersection across a refit', () => {
    const ids = ['33', '18', '5'];
    const first = pickAt(null, ids, '1', 300, 225, 1.5);
    assert.equal(first.id, '33');
    const second = pickAt(first, ids, '1', 200, 150, 1);
    assert.equal(second.id, '18');
    const third = pickAt(second, ids, '1', 200, 152, 1);
    assert.equal(third.id, '5');
    assert.equal(pickAt(third, ids, '1', 200, 150, 1).id, '33');
    assert.equal(pickAt(first, ids, '1', 100, 150, 1).id, '33');
    assert.equal(pickAt(first, ids, '2', 200, 150, 1).id, '33');
    assert.equal(pickAt(first, [], '1', 300, 225, 1.5), null);
});

test('Each quarter turn retains the page dimensions and fits the rotated rectangle', () => {
    const surface = {style: {}};
    const page = {dataset: {}, style: {}, querySelector: () => surface};
    for (const [angle, x, y] of [[90, 900, 0], [180, 600, 900], [270, 0, 600], [0, 0, 0]]) {
        orientPage(page, portrait, angle);
        assert.equal(page.style.width, angle % 180 ? '900px' : '600px');
        assert.equal(page.style.height, angle % 180 ? '600px' : '900px');
        assert.equal(surface.style.transform, angle ? 'translate(' + x + 'px, ' + y + 'px) rotate(' + angle + 'deg)' : '');
        assert.equal(pageScale('auto', 1200, 600, turnedSize(portrait, angle)), angle % 180 ? 1 : 2);
    }
});

test('The notes panel keeps the original minimum and leaves room for the PDF', () => {
    for (const raw of [null, 'bad', -1, 25, 33]) { assert.equal(panelWidth(raw), 100 / 3); }
    assert.equal(panelWidth('45.5'), 45.5);
    assert.equal(panelWidth(85), 60);
});

test('Opening a note menu and restoring a filtered thread finish loading without a global root', async t => {
    // Minimal nodes for the disclosure, menu and Moodle-rendered comment fragments.
    const element = () => ({
        dataset: {}, textContent: '', children: [], isConnected: true,
        classList: {toggle() {}, add() {}},
        setAttribute(name, value) { this[name] = value; },
        removeAttribute(name) { delete this[name]; },
        append(...nodes) { this.children.push(...nodes); },
        prepend(node) { this.children.unshift(node); },
        replaceChildren(...nodes) { this.children = nodes; },
        querySelector() { return null; },
        querySelectorAll() { return []; },
        addEventListener() {}, focus() {},
    });
    const previous = globalThis.document;
    globalThis.document = {createElement: element};
    t.after(() => {
        if (previous === undefined) { delete globalThis.document; } else { globalThis.document = previous; }
    });
    for (const channel of ['public', 'private']) {
        const comments = [{uuid: 9, isquestion: true, askquestion: true}, {uuid: 10, isquestion: false, solved: 1}];
        const api = {
            expanded: new Set(), threads: new Set(), openedReplies: new Set(), label: key => key, canCreate: true,
            error: t.mock.fn(), bind: t.mock.fn(), compose: t.mock.fn(),
            fetch: async() => ({
                data: {comments},
                nodes: comments.map(() => ({
                    querySelector: selector => selector === '.dropdown-menu' ? null : element(),
                })),
            }),
        };
        for (const restored of [false, true]) {
            if (restored) { api.expanded.add(8); }
            const wrapper = element();
            buildBubble(wrapper, {id: 9, annotationid: 8, answercount: 1, askquestion: 1}, element(), channel, api);
            const [note, bar, answers] = wrapper.children;
            const [, , body, footer] = note.children;
            if (!restored) {
                assert.equal(body.hidden, true);
                assert.equal(api.bind.mock.callCount(), 0);
                assert.equal(footer.children.length, channel === 'private' ? 1 : 2);
                if (channel === 'public') { assert.equal(footer.children[0].dataset.status, 'notequestion'); }
            }
            const menu = note.children[0].children[1];
            await menu.onclick();
            assert.equal(api.error.mock.callCount(), 0);
            assert.equal(menu['aria-expanded'], 'true');
            assert.equal(footer.children.at(-1)['aria-label'], channel === 'private' ? 'addaddition' : 'answerButton');
            assert.equal(answers.hidden, true);
            await bar.children[0].onclick();
            assert.equal(answers.hidden, false);
            const response = answers.children[0];
            assert.equal(response.children[2].hidden, true);
            if (channel === 'public') { assert.equal(response.children[3].children[0].dataset.status, 'notecorrect'); }
            await footer.children.at(-1).onclick();
            assert.equal(api.compose.mock.calls.at(-1).arguments[1].comments, comments);
            assert.equal(body.hidden, !restored);
            note.children[0].children[0].onclick();
            assert.equal(answers.hidden, false);
            await bar.children[0].onclick();
            assert.equal(answers.hidden, true);
        }
        assert.equal(api.bind.mock.callCount(), 4);
    }
});
