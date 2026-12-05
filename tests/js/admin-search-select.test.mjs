import assert from 'node:assert/strict';
import { test } from 'node:test';
import { registerSearchSelect } from '../../resources/js/admin/search-select.js';

function instance(dataset = {}) {
    const factories = new Map();
    registerSearchSelect({ data(name, factory) { factories.set(name, factory); } });
    const calls = [];
    const input = { focus() { calls.push(['focus']); } };
    const select = factories.get('agSearchSelect')();
    select.$el = {
        dataset,
        querySelector(selector) {
            return selector === '.ag-search-select__panel input[type="search"]' ? input : null;
        },
    };
    select.$wire = {
        call: (...args) => { calls.push(args); return Promise.resolve(); },
        set(...args) { calls.push(['set', ...args]); },
    };
    select.$nextTick = (callback) => callback();
    select.init();
    return { select, calls };
}

test('search select opens locally before loading Livewire results and closes on Escape', async () => {
    const { select, calls } = instance({ field: 'customer', open: '0' });
    assert.equal(select.open, false);
    assert.deepEqual(calls, [], 'hidden search must not steal focus on mount');
    // Alpine's $el in a child button handler points at that button, not the x-data root.
    select.$el = { dataset: {}, querySelector: () => null };
    const previousFrame = globalThis.requestAnimationFrame;
    globalThis.requestAnimationFrame = (callback) => callback();
    try {
        select.toggle();
        await Promise.resolve();
    } finally {
        globalThis.requestAnimationFrame = previousFrame;
    }
    assert.equal(select.open, true);
    assert.deepEqual(calls, [['openPicker', 'customer'], ['focus'], ['focus']]);
    select.close();
    assert.equal(select.open, false);
    assert.deepEqual(calls.at(-1), ['closePicker']);
});

test('choosing a result closes the local popup while Livewire saves the selection', () => {
    const { select, calls } = instance({ field: 'customer', open: '1' });
    assert.equal(select.open, true);
    select.choose();
    assert.equal(select.open, false);
    assert.deepEqual(calls, [['focus']]);
});

test('legacy invoice lookup still clears its Livewire search model on close', () => {
    const { select, calls } = instance({ closeModel: 'invoiceSearch', openSelector: '.admin-order__invoice-results' });
    select.$el.querySelector = (selector) => selector === '.admin-order__invoice-results' ? {} : null;
    select.close();
    assert.deepEqual(calls, [['set', 'invoiceSearch', '']]);
});
