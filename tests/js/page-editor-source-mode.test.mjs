import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    alignSource,
    blockSource,
    listSource,
    registerPageEditorComponents,
    sourceBlockAt,
    wrapSource,
} from '../../resources/js/admin/page-editor.js';

function mountSourceEditor(content) {
    let factory;
    registerPageEditorComponents({ data(_name, callback) { factory = callback; } });
    const component = factory();
    const updates = [];
    component.mode = 'html';
    component.content = content;
    component.$wire = { set(key, value) { updates.push([key, value]); } };
    return { component, updates };
}

test('wrapping keeps the selected text selected inside the new tags', () => {
    const result = wrapSource('<p>Hello world</p>', 9, 14, '<strong>', '</strong>');
    assert.equal(result.text, '<p>Hello <strong>world</strong></p>');
    assert.equal(result.text.slice(result.start, result.end), 'world');
});

test('alignment rewrites the class of the block around the caret and keeps other attributes', () => {
    const centered = alignSource('<h2>Title</h2><p>Body</p>', 6, 6, 'center');
    assert.equal(centered.text, '<h2 class="ag-align-center">Title</h2><p>Body</p>');

    const right = alignSource(centered.text, 30, 30, 'right');
    assert.equal(right.text, '<h2 class="ag-align-right">Title</h2><p>Body</p>');

    const left = alignSource(right.text, 30, 30, 'left');
    assert.equal(left.text, '<h2>Title</h2><p>Body</p>');

    const later = alignSource('<h2>Title</h2><p>Body</p>', 19, 19, 'right');
    assert.equal(later.text, '<h2>Title</h2><p class="ag-align-right">Body</p>');
});

test('alignment outside a block wraps the selection in an aligned paragraph', () => {
    const result = alignSource('loose text', 0, 10, 'center');
    assert.equal(result.text, '<p class="ag-align-center">loose text</p>');
});

test('block format swaps the enclosing tag and keeps its alignment class', () => {
    const result = blockSource('<p class="ag-align-center">Intro</p>', 30, 30, 'h3');
    assert.equal(result.text, '<h3 class="ag-align-center">Intro</h3>');
    assert.equal(sourceBlockAt(result.text, 30).tag, 'h3');
});

test('lists turn each selected line into an item', () => {
    const result = listSource('one\ntwo', 0, 7, true);
    assert.equal(result.text, '<ol>\n  <li>one</li>\n  <li>two</li>\n</ol>');
});

test('HTML mode toolbar edits the shared body and syncs it to Livewire', () => {
    const { component, updates } = mountSourceEditor('<p>Hello</p>');
    component.sourceCaret = 5;
    component.setAlign('center');
    assert.equal(component.content, '<p class="ag-align-center">Hello</p>');

    component.sourceCaret = component.content.length;
    component.format('underline');
    assert.ok(component.content.endsWith('<u></u>'));
    assert.deepEqual(updates.at(-1), ['body', component.content]);
});

test('visual mode alignment and formatting go through the Tiptap editor', () => {
    let factory;
    registerPageEditorComponents({ data(_name, callback) { factory = callback; } });
    const component = factory();
    const calls = [];
    const chain = new Proxy({}, {
        get(_target, key) {
            if (key === 'run') return () => calls.push('run');
            return (...args) => { calls.push([key, ...args]); return chain; };
        },
    });
    component.editor = { chain: () => chain };
    component.setAlign('right');
    component.format('blockquote');
    component.setBlock('h2');
    assert.deepEqual(calls, [
        ['focus'], ['setPageTextAlign', 'right'], 'run',
        ['focus'], ['toggleBlockquote'], 'run',
        ['focus'], ['setHeading', { level: 2 }], 'run',
    ]);
});
