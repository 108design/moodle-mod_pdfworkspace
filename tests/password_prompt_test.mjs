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
 * @package   mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';
import test from 'node:test';
const source = readFileSync(new URL('../shared/pdf-renderer.mjs', import.meta.url), 'utf8');
const start = source.indexOf('export function loadDocument(url) {');
const end = source.indexOf('/**', start);
assert.ok(start >= 0 && end > start);
function fixture() {
    let resolve, reject;
    const task = {promise: new Promise((a,b) => {resolve=a; reject=b;}), destroys:0,
        destroy() {this.destroys++; return Promise.resolve();}};
    const prompts = [], updates = [], window = new EventTarget();
    let options;
    class PasswordCancelledError extends Error {constructor() {super('cancelled'); this.name='PDFPasswordCancelledError';}}
    const load = runInNewContext(source.slice(start,end).replace('export function','function') + ';loadDocument', {
        getDocument: value => {options=value; return task;},
        requestPassword: value => new Promise((a,b) => {prompts.push({...value,resolve:a,reject:b});}),
        PasswordResponses: {INCORRECT_PASSWORD:2}, PasswordCancelledError,
        AbortController, Promise, window, URL, assets: new URL('http://127.0.0.1/shared/pdfjs/'),
    });
    return {task,prompts,updates,window,resolve,reject,load,options:()=>options,
        ask: reason => task.onPassword(value => updates.push(value),reason)};
}
const tick = () => new Promise(resolve => setImmediate(resolve));
test('ordinary PDF opens without a prompt or password option', async () => {
    const f=fixture(), promise=f.load('http://127.0.0.1/plain.pdf'), pdf={numPages:2};
    f.resolve(pdf); assert.equal(await promise,pdf); assert.equal(f.prompts.length,0);
    assert.equal(f.options().url,'http://127.0.0.1/plain.pdf'); assert.equal('password' in f.options(),false);
});
test('opening password is passed only to the PDF.js callback, retaining spaces', async () => {
    const f=fixture(), promise=f.load('/encrypted.pdf');f.ask(1);
    assert.equal(f.prompts[0].incorrect,false);f.prompts[0].resolve('  dummy secret  ');await tick();
    assert.deepEqual(f.updates,['  dummy secret  ']);f.resolve({numPages:1});await promise;
    assert.equal('password' in f.options(),false);
});
test('wrong password receives a fresh retry prompt', async () => {
    const f=fixture(), promise=f.load('/encrypted.pdf');f.ask(1);f.prompts[0].resolve('wrong');await tick();
    f.ask(2);assert.equal(f.prompts[1].incorrect,true);f.prompts[1].resolve('correct');await tick();
    assert.deepEqual(f.updates,['wrong','correct']);f.resolve({numPages:1});await promise;
});
test('cancel settles the caller and destroys the loading task exactly once', async () => {
    const f=fixture(), promise=f.load('/encrypted.pdf');f.ask(1);f.prompts[0].reject(new Error('cancel'));
    await assert.rejects(promise,{name:'PDFPasswordCancelledError'});assert.equal(f.task.destroys,1);
    assert.equal(f.prompts[0].signal.aborted,true);
});
test('leaving the page cancels pending entry and ignores a late password result', async () => {
    const f=fixture(), promise=f.load('/encrypted.pdf');f.ask(1);f.window.dispatchEvent(new Event('pagehide'));
    await assert.rejects(promise,{name:'PDFPasswordCancelledError'});f.prompts[0].resolve('late');await tick();
    assert.deepEqual(f.updates,[]);assert.equal(f.task.destroys,1);
});
test('unrelated PDF or network errors remain distinct from cancellation', async () => {
    const f=fixture(), promise=f.load('/missing.pdf'), error=new Error('not found');f.reject(error);
    await assert.rejects(promise,value=>value===error);assert.equal(f.task.destroys,1);assert.equal(f.prompts.length,0);
});
test('loaded PDF stays usable across browser back/forward cache navigation', async () => {
    const f=fixture(), promise=f.load('/plain.pdf');f.resolve({numPages:1});await promise;
    assert.equal(f.task.destroys,0);f.window.dispatchEvent(new Event('pagehide'));await tick();
    assert.equal(f.task.destroys,0);
});
