import assert from 'node:assert/strict';
import test from 'node:test';

import { formatHtml, highlightHtml, highlightLines, registerPageEditorComponents } from '../../resources/js/admin/page-editor.js';
import { pageEditorExtensions } from '../../resources/js/admin/page-editor-runtime.js';

test('image insertion ignores non-local and uncaptioned sources', () => {
    let factory;
    registerPageEditorComponents({ data(name, callback) { if (name === 'agPageEditor') factory = callback; } });
    const state = factory('');
    const images = [];
    state.editor = { chain: () => ({ focus: () => ({ setImage: (image) => ({ run: () => images.push(image) }) }) }) };
    state.insertImage('https://other.example/image.png', 'External');
    state.insertImage('/storage/pages/' + 'a'.repeat(40) + '.png', '');
    state.insertImage('/storage/pages/' + 'a'.repeat(40) + '.png', 'Diagram');
    assert.deepEqual(images, [{ src: '/storage/pages/' + 'a'.repeat(40) + '.png', alt: 'Diagram' }]);
});

test('a same-origin signed Livewire preview is inserted without allowing external previews', () => {
    let factory;
    registerPageEditorComponents({ data(name, callback) { if (name === 'agPageEditor') factory = callback; } });
    const state = factory('');
    const images = [];
    state.editor = { chain: () => ({ focus: () => ({ setImage: (image) => ({ run: () => images.push(image) }) }) }) };
    const previousWindow = globalThis.window;
    try {
        globalThis.window = { location: { origin: 'https://store.example' } };
        state.insertImage('https://evil.example/livewire-be2c024c/preview-file/chart?expires=1&signature=abc', 'External');
        state.insertImage('https://store.example/livewire-be2c024c/preview-file/chart?expires=1&signature=abc', 'Chart');
    } finally {
        globalThis.window = previousWindow;
    }
    assert.deepEqual(images, [{ src: 'https://store.example/livewire-be2c024c/preview-file/chart?expires=1&signature=abc', alt: 'Chart' }]);
});

test('image insertion in HTML mode preserves unsaved source edits and escapes alt text', () => {
    let factory;
    registerPageEditorComponents({ data(name, callback) { if (name === 'agPageEditor') factory = callback; } });
    const state = factory('<p>old visual content</p>');
    const updates = [];
    let visualInsertion = 0;
    state.mode = 'html';
    state.content = '<p>new unsaved source</p>';
    state.$wire = { set(key, value) { updates.push([key, value]); } };
    state.editor = { chain: () => ({ focus: () => ({ setImage: () => ({ run: () => { visualInsertion++; state.content = '<p>old visual content</p>'; } }) }) }) };

    state.insertImage('/storage/pages/' + 'a'.repeat(40) + '.png', 'A "quoted" image');

    assert.equal(visualInsertion, 0);
    assert.equal(state.content, '<p>new unsaved source</p><img src="/storage/pages/' + 'a'.repeat(40) + '.png" alt="A &quot;quoted&quot; image">');
    assert.deepEqual(updates, [['body', state.content]]);
});

test('signed preview insertion in HTML mode keeps unsaved source and escapes its URL and alt', () => {
    let factory;
    registerPageEditorComponents({ data(name, callback) { if (name === 'agPageEditor') factory = callback; } });
    const state = factory('old');
    state.mode = 'html';
    state.content = '<p>unsaved</p>';
    const updates = [];
    state.$wire = { set(key, value) { updates.push([key, value]); } };
    const previousWindow = globalThis.window;
    try {
        globalThis.window = { location: { origin: 'https://store.example' } };
        state.insertImage('https://store.example/livewire-be2c024c/preview-file/chart?expires=1&signature=abc', 'A "chart"');
    } finally {
        globalThis.window = previousWindow;
    }
    assert.equal(state.content, '<p>unsaved</p><img src="https://store.example/livewire-be2c024c/preview-file/chart?expires=1&amp;signature=abc" alt="A &quot;chart&quot;">');
    assert.deepEqual(updates, [['body', state.content]]);
});

test('link control chooses current or new tab explicitly', () => {
    let factory;
    registerPageEditorComponents({ data(name, callback) { if (name === 'agPageEditor') factory = callback; } });
    const state = factory('');
    state.$root = { dataset: { linkPrompt: 'URL', linkNewTabPrompt: 'Open in new tab?' } };
    const links = [];
    state.editor = { chain: () => ({ focus: () => ({ setLink: (link) => ({ run: () => links.push(link) }) }) }) };
    const previousWindow = globalThis.window;
    try {
        globalThis.window = { prompt: () => 'https://example.test', confirm: () => false };
        state.setLink();
        globalThis.window.confirm = () => true;
        state.setLink();
    } finally {
        globalThis.window = previousWindow;
    }
    assert.deepEqual(links, [
        { href: 'https://example.test', target: null },
        { href: 'https://example.test', target: '_blank' },
    ]);
    assert.equal(pageEditorExtensions().find((extension) => extension.name === 'starterKit').options.link.HTMLAttributes.target, null);
});

test('the editor exposes body headings, inline code, underline and alignment but no code blocks', () => {
    const extensions = pageEditorExtensions();
    const starter = extensions.find((extension) => extension.name === 'starterKit');
    assert.deepEqual(starter.options.heading.levels, [2, 3, 4]);
    assert.notEqual(starter.options.code, false);
    assert.notEqual(starter.options.underline, false);
    assert.equal(starter.options.codeBlock, false);
    assert.ok(extensions.some((extension) => extension.name === 'image'));
    assert.ok(extensions.some((extension) => extension.name === 'pageTextAlign'));
});

function createState(initial = '') {
    let factory;
    registerPageEditorComponents({ data(name, callback) { if (name === 'agPageEditor') factory = callback; } });
    return factory(initial);
}

test('formatHtml puts every block on its own line, indents nested blocks and keeps inline marks inline', () => {
    const source = '<h2>Title</h2><p>Hello <strong>world</strong>, <a href="https://x.test" target="_blank">link</a><br>next</p>'
        + '<ul><li><p>One</p></li><li><p>Two</p></li></ul><blockquote><p>Quote</p></blockquote>'
        + '<img src="/storage/pages/a.png" alt="A"><p class="ag-align-center">Centered</p><!-- note --><hr>';
    const expected = [
        '<h2>Title</h2>',
        '<p>Hello <strong>world</strong>, <a href="https://x.test" target="_blank">link</a><br>next</p>',
        '<ul>',
        '  <li>',
        '    <p>One</p>',
        '  </li>',
        '  <li>',
        '    <p>Two</p>',
        '  </li>',
        '</ul>',
        '<blockquote>',
        '  <p>Quote</p>',
        '</blockquote>',
        '<img src="/storage/pages/a.png" alt="A">',
        '<p class="ag-align-center">Centered</p>',
        '<!-- note -->',
        '<hr>',
    ].join('\n');
    assert.equal(formatHtml(source), expected);
    assert.equal(formatHtml(expected), expected);
    assert.equal(formatHtml('  <p>\n  spaced   text\n</p>\n\n<p>b</p>  '), '<p>spaced text</p>\n<p>b</p>');
    assert.equal(formatHtml('plain <em>text</em> only'), 'plain <em>text</em> only');
    assert.equal(formatHtml(''), '');
});

test('highlightHtml colours tags, attribute names, values and comments while escaping every character', () => {
    const html = highlightHtml('<p class="x" hidden>a &lt;b&gt; <script>alert("1")</script></p><!-- c -->');
    assert.equal(html, [
        '<span class="ag-code__punct">&lt;</span><span class="ag-code__tag">p</span> ',
        '<span class="ag-code__attr">class</span><span class="ag-code__punct">=</span><span class="ag-code__value">&quot;x&quot;</span> ',
        '<span class="ag-code__attr">hidden</span><span class="ag-code__punct">&gt;</span>',
        'a &amp;lt;b&amp;gt; ',
        '<span class="ag-code__punct">&lt;</span><span class="ag-code__tag">script</span><span class="ag-code__punct">&gt;</span>',
        'alert(&quot;1&quot;)',
        '<span class="ag-code__punct">&lt;/</span><span class="ag-code__tag">script</span><span class="ag-code__punct">&gt;</span>',
        '<span class="ag-code__punct">&lt;/</span><span class="ag-code__tag">p</span><span class="ag-code__punct">&gt;</span>',
        '<span class="ag-code__comment">&lt;!-- c --&gt;</span>',
    ].join(''));
    assert.ok(!highlightHtml('<img src=x onerror="alert(1)">').includes('<img'));
    assert.equal(highlightHtml('a < b'), 'a &lt; b');
    assert.deepEqual(highlightLines('<p>a\nb</p>\n\n<!-- x\ny -->'), [
        '<span class="ag-code__punct">&lt;</span><span class="ag-code__tag">p</span><span class="ag-code__punct">&gt;</span>a',
        'b<span class="ag-code__punct">&lt;/</span><span class="ag-code__tag">p</span><span class="ag-code__punct">&gt;</span>',
        '',
        '<span class="ag-code__comment">&lt;!-- x</span>',
        '<span class="ag-code__comment">y --&gt;</span>',
    ]);
    assert.equal(highlightHtml('<br/>'), '<span class="ag-code__punct">&lt;</span><span class="ag-code__tag">br</span><span class="ag-code__punct">/&gt;</span>');
});

test('switching to HTML mode pretty-prints the visual content and syncs the formatted body', () => {
    const state = createState('');
    const updates = [];
    state.$wire = { set(key, value) { updates.push([key, value]); } };
    state.editor = { getHTML: () => '<p>One</p><ul><li><p>Two</p></li></ul>', commands: { setContent() {} } };
    state.setMode('html');
    assert.equal(state.mode, 'html');
    assert.equal(state.content, '<p>One</p>\n<ul>\n  <li>\n    <p>Two</p>\n  </li>\n</ul>');
    assert.deepEqual(updates, [['body', state.content]]);
    const painted = state.highlighted();
    assert.equal((painted.match(/<span class="ag-code-editor__line" data-line="\d+">/g) || []).length, 6);
    assert.ok(painted.includes('<span class="ag-code-editor__line" data-line="3">  <span class="ag-code__punct">&lt;</span><span class="ag-code__tag">li</span>'));
});

test('Tab inserts two spaces at the caret in HTML mode and Shift+Tab keeps moving focus', () => {
    const state = createState('');
    state.mode = 'html';
    state.content = '<p>ab</p>';
    state.$wire = { set() {} };
    state.$refs = { source: { selectionStart: 3, selectionEnd: 3, focus() {}, setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; } } };
    let prevented = 0;
    state.insertTab({ shiftKey: false, preventDefault: () => prevented++ });
    assert.equal(state.content, '<p>  ab</p>');
    assert.equal(prevented, 1);
    state.insertTab({ shiftKey: true, preventDefault: () => prevented++ });
    assert.equal(state.content, '<p>  ab</p>');
    assert.equal(prevented, 1);
});

test('a finished upload asks for the alt text and only then stages the image through Livewire', () => {
    const state = createState('');
    const calls = [];
    const input = { value: 'C:\fakepath\chart.png' };
    state.$root = { dataset: { imageInput: 'page-image', imageAltPrompt: 'Describe the image' } };
    state.$wire = { set(key, value, live) { calls.push(['set', key, value, live]); }, uploadImage() { calls.push(['uploadImage']); } };
    state.imageInput = () => input;
    const previousWindow = globalThis.window;
    try {
        globalThis.window = { prompt: () => null };
        state.imageUploaded();
        globalThis.window = { prompt: () => '   ' };
        state.imageUploaded();
        assert.deepEqual(calls, []);
        globalThis.window = { prompt: () => '  Sales chart ' };
        state.imageUploaded();
    } finally {
        globalThis.window = previousWindow;
    }
    assert.equal(input.value, '');
    assert.deepEqual(calls, [['set', 'imageAlt', 'Sales chart', false], ['uploadImage']]);
});
