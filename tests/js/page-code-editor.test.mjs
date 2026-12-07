import assert from 'node:assert/strict';
import { test } from 'node:test';
import { EditorState } from '@codemirror/state';
import { ensureSyntaxTree, foldEffect, foldable, foldedRanges, unfoldEffect } from '@codemirror/language';
import { codeEditorExtensions, minimalChange } from '../../resources/js/admin/page-code-editor.js';
import { formatHtml, isSingleLineHtml, registerPageEditorComponents, sameMarkup, sourceForHtmlMode } from '../../resources/js/admin/page-editor.js';

function sourceState(doc) {
    const state = EditorState.create({ doc, extensions: codeEditorExtensions() });
    ensureSyntaxTree(state, state.doc.length, 5000);
    return state;
}

/** Text of every foldable region keyed by the line it folds from. */
function foldRegions(state) {
    const regions = {};
    for (let number = 1; number <= state.doc.lines; number++) {
        const line = state.doc.line(number);
        const range = foldable(state, line.from, line.to);
        if (range) regions[number] = state.sliceDoc(range.from, range.to);
    }
    return regions;
}

const SOURCE = [
    '<h2>About us</h2>',
    '<ul>',
    '  <li>',
    '    <p>One</p>',
    '  </li>',
    '</ul>',
    '<p class="ag-align-center">A very long paragraph that stays on one line in the editor, however wide the text gets.</p>',
    '<!-- note',
    'continues -->',
].join('\n');

test('the code editor keeps every stored line as its own line, exactly as written', () => {
    const state = sourceState(SOURCE);
    const stored = SOURCE.split('\n');
    assert.equal(state.doc.lines, stored.length);
    stored.forEach((text, index) => assert.equal(state.doc.line(index + 1).text, text));
    assert.equal(state.doc.toString(), SOURCE);

    const single = sourceState('<p>One</p><p>Two</p><p>Three</p>');
    assert.equal(single.doc.lines, 1, 'a single stored line is never split');
});

test('multi-line elements and comments fold from the opening tag to the matching closing tag', () => {
    const regions = foldRegions(sourceState(SOURCE));
    assert.deepEqual(Object.keys(regions).map(Number), [2, 3, 8]);
    assert.equal(regions[2], '\n  <li>\n    <p>One</p>\n  </li>\n');
    assert.equal(regions[3], '\n    <p>One</p>\n  ');
    assert.equal(regions[8], ' note\ncontinues ');
});

test('single-line elements offer no fold and folding never changes the document', () => {
    const state = sourceState(SOURCE);
    assert.equal(foldable(state, state.doc.line(1).from, state.doc.line(1).to), null);
    assert.equal(foldable(state, state.doc.line(7).from, state.doc.line(7).to), null);

    const list = state.doc.line(2);
    const range = foldable(state, list.from, list.to);
    const folded = state.update({ effects: foldEffect.of(range) }).state;
    assert.equal(foldedRanges(folded).size, 1);
    assert.equal(folded.doc.toString(), SOURCE);

    const unfolded = folded.update({ effects: unfoldEffect.of(range) }).state;
    assert.equal(foldedRanges(unfolded).size, 0);
});

test('minimal changes only touch the edited span', () => {
    assert.deepEqual(minimalChange('<p>Hello</p>', '<p>Hello <u></u></p>'), { from: 8, to: 8, insert: ' <u></u>' });
    assert.deepEqual(minimalChange('abc', 'abc'), { from: 3, to: 3, insert: '' });
    assert.deepEqual(minimalChange('aXa', 'aa'), { from: 1, to: 2, insert: '' });
});

test('HTML mode pretty-prints single-line visual output and leaves hand formatted source alone', () => {
    const visual = '<h2>Title</h2><p>Body</p>';
    assert.equal(isSingleLineHtml(visual), true);
    assert.equal(sourceForHtmlMode(visual), '<h2>Title</h2>\n<p>Body</p>');

    const handFormatted = '<h2>Title</h2>\n\n<p>\n    Body\n</p>';
    assert.equal(sourceForHtmlMode(handFormatted), handFormatted);
    assert.equal(sameMarkup(handFormatted, visual), true);
    assert.equal(sourceForHtmlMode(visual, { source: handFormatted, visual }), handFormatted);
    assert.equal(sourceForHtmlMode('<h2>Title</h2><p>Changed</p>', { source: handFormatted, visual }), '<h2>Title</h2>\n<p>Changed</p>');
    assert.equal(formatHtml(formatHtml(visual)), formatHtml(visual));
});

function mountEditor(initial, getHTML) {
    let factory;
    registerPageEditorComponents({ data(_name, callback) { factory = callback; } });
    const component = factory();
    const updates = [];
    component.content = initial;
    component.$wire = { set(key, value) { updates.push([key, value]); } };
    component.editor = { getHTML, commands: { setContent() {} } };
    return { component, updates };
}

test('a hand formatted body survives a round trip through the visual editor', () => {
    const handFormatted = '<h2>Title</h2>\n\n<p>Body</p>';
    const { component } = mountEditor(handFormatted, () => '<h2>Title</h2><p>Body</p>');
    component.rememberSource(component.content);

    component.setMode('html');
    assert.equal(component.content, handFormatted);

    component.setMode('visual');
    assert.equal(component.content, handFormatted, 'unchanged markup keeps the stored layout');

    component.editor.getHTML = () => '<h2>Title</h2><p>Body, edited</p>';
    component.setMode('html');
    assert.equal(component.content, '<h2>Title</h2>\n<p>Body, edited</p>');
});

test('leaving HTML mode stores the visual markup when the visual editor changed it', () => {
    const { component, updates } = mountEditor('', () => '<p>Kept</p>');
    component.mode = 'html';
    component.content = '<p>Kept</p>\n<marquee>dropped</marquee>';
    component.setMode('visual');
    assert.equal(component.content, '<p>Kept</p>');
    assert.deepEqual(updates.at(-1), ['body', '<p>Kept</p>']);
});
