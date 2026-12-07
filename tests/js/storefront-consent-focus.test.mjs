import assert from 'node:assert/strict';
import { test } from 'node:test';
import { focusTarget } from '../../resources/js/storefront/consent.js';

const first = { name: 'first' };
const middle = { name: 'middle' };
const last = { name: 'last' };
const focusable = [first, middle, last];
const inside = (element) => focusable.includes(element);

test('Tab on the last control wraps to the first', () => {
    assert.equal(focusTarget({ focusable, active: last, shiftKey: false, contains: inside }), first);
});

test('Shift+Tab on the first control wraps to the last', () => {
    assert.equal(focusTarget({ focusable, active: first, shiftKey: true, contains: inside }), last);
});

test('Tab between controls inside the dialog is left to the browser', () => {
    assert.equal(focusTarget({ focusable, active: middle, shiftKey: false, contains: inside }), null);
    assert.equal(focusTarget({ focusable, active: middle, shiftKey: true, contains: inside }), null);
});

test('focus that escaped the dialog is pulled back to the first control on Tab and the last on Shift+Tab', () => {
    const body = { name: 'body' };

    assert.equal(focusTarget({ focusable, active: body, shiftKey: false, contains: inside }), first);
    assert.equal(focusTarget({ focusable, active: body, shiftKey: true, contains: inside }), last);
});

test('a dialog without focusable controls leaves focus alone', () => {
    assert.equal(focusTarget({ focusable: [], active: null, shiftKey: false, contains: () => false }), null);
});
