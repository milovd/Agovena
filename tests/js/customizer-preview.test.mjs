import assert from 'node:assert/strict';
import { test } from 'node:test';
import { cleanInlineText, isMultiline, previewLinkAction } from '../../resources/js/storefront/theme-preview.js';
import { adminPreviewLinkAction } from '../../resources/js/admin/preview-frame.js';
import { registerCustomizerComponents } from '../../resources/js/admin/customizer.js';

const BASE = 'http://shop.test/?theme_preview=abc';

test('a link to the Admin in the store preview switches the customizer to the Admin preview', () => {
    assert.deepEqual(previewLinkAction('/admin', BASE), { action: 'area', area: 'admin' });
    assert.deepEqual(previewLinkAction('http://shop.test/admin/orders', BASE), { action: 'area', area: 'admin' });
    assert.deepEqual(previewLinkAction('https://elsewhere.test/admin', BASE), { action: 'block' });
    assert.deepEqual(previewLinkAction('/#catalog', BASE), { action: 'native' });
    // Store pages stay inside the draft; a path that only starts with "admin" is a store page.
    assert.deepEqual(previewLinkAction('/administrator-guide', BASE), { action: 'navigate', url: 'http://shop.test/administrator-guide?theme_preview=abc' });
    assert.deepEqual(previewLinkAction('/products/tea', BASE), { action: 'navigate', url: 'http://shop.test/products/tea?theme_preview=abc' });
});

test('a store link in the Admin preview switches the customizer back to the store preview', () => {
    const origin = 'http://shop.test';
    assert.deepEqual(adminPreviewLinkAction(new URL('http://shop.test/'), origin), { action: 'area', area: 'store' });
    assert.deepEqual(adminPreviewLinkAction(new URL('http://shop.test/products/tea'), origin), { action: 'area', area: 'store' });
    assert.deepEqual(adminPreviewLinkAction(new URL('http://shop.test/admin/orders'), origin), { action: 'navigate' });
    assert.deepEqual(adminPreviewLinkAction(new URL('http://shop.test/admin/appearance/customize'), origin, true), { action: 'block' });
    assert.deepEqual(adminPreviewLinkAction(new URL('https://elsewhere.test/'), origin), { action: 'block' });
});

test('inline text is plain: single lines lose line breaks, long text is capped', () => {
    assert.equal(cleanInlineText('Free\nshipping \n today', false), 'Free shipping today');
    assert.equal(cleanInlineText('Line one\nLine two\n\n', true), 'Line one\nLine two');
    assert.equal(cleanInlineText('<b>Shop</b>', false), '<b>Shop</b>', 'markup stays literal text');
    assert.equal(cleanInlineText('abcdef', false, 4), 'abcd');
    assert.equal(isMultiline('sections.0.body.en'), true);
    assert.equal(isMultiline('sections.2.items.1.answer.nl'), true);
    assert.equal(isMultiline('sections.0.title.en'), false);
    assert.equal(isMultiline('uspItems.0.text.en'), false);
    assert.equal(isMultiline('menu.12.label.nl'), false);
});

function customizer() {
    const factories = new Map();
    registerCustomizerComponents({ data(name, factory) { factories.set(name, factory); } });
    const frameWindow = { postMessage() {} };
    const calls = [];
    const component = factories.get('agCustomizer')();
    component.frame = { contentWindow: frameWindow };
    component.$root = { dataset: { previewArea: 'store' }, querySelectorAll: () => [], querySelector: () => null, hasAttribute: () => false };
    component.$wire = { call: async (...args) => { calls.push(args); } };
    globalThis.window = { location: { origin: 'http://shop.test' }, matchMedia: () => ({ matches: false }) };

    return { component, frameWindow, calls };
}

test('the customizer only follows area messages from its own preview frame', () => {
    const { component, frameWindow, calls } = customizer();
    const message = (data, overrides = {}) => component.receive({ origin: 'http://shop.test', source: frameWindow, data: { source: 'agovena-preview', ...data }, ...overrides });

    message({ type: 'area', area: 'admin' });
    message({ type: 'area', area: 'admin' }, { origin: 'https://evil.test' });
    message({ type: 'area', area: 'admin' }, { source: {} });
    message({ type: 'area', area: 'settings' });
    component.$root.dataset.previewArea = 'admin';
    message({ type: 'area', area: 'admin' });
    message({ type: 'area', area: 'store' });

    assert.deepEqual(calls, [['setPreviewArea', 'admin'], ['setPreviewArea', 'store']]);
});

test('text typed in the preview reaches the server after a pause, or at once when committed', async () => {
    const { component, frameWindow, calls } = customizer();
    const message = (data) => component.receive({ origin: 'http://shop.test', source: frameWindow, data: { source: 'agovena-preview', ...data } });

    message({ type: 'commit', path: 'menu.4.label.nl', value: 'Winkel' });
    assert.deepEqual(calls, [['updateInlineText', 'menu.4.label.nl', 'Winkel']]);

    message({ type: 'input', path: 'sections.0.title.en', value: 'Hel' });
    message({ type: 'input', path: 'sections.0.title.en', value: 'Hello' });
    assert.equal(calls.length, 1, 'typing is debounced');
    await new Promise((resolve) => setTimeout(resolve, 400));
    assert.deepEqual(calls.at(-1), ['updateInlineText', 'sections.0.title.en', 'Hello']);
    assert.equal(calls.length, 2);
});
