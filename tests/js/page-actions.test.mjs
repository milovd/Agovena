import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initPageActions } from '../../resources/js/shared/page-actions.js';

function fakeDocument() {
    const listeners = new Map();

    return {
        listeners,
        addEventListener: (type, handler) => listeners.set(type, [...(listeners.get(type) ?? []), handler]),
        dispatch: (type, target) => (listeners.get(type) ?? []).forEach((handler) => handler({ target })),
    };
}

function element(attributes, extra = {}) {
    const node = {
        ...extra,
        closest: (selector) => {
            const attribute = selector.match(/\[([a-z-]+)\]/)?.[1];
            return attribute && attributes.includes(attribute) ? node : null;
        },
    };

    return node;
}

test('a print button prints without an inline onclick handler', () => {
    const doc = fakeDocument();
    let printed = 0;
    initPageActions(doc, { print: () => { printed += 1; } });

    const button = element(['data-ag-print']);
    doc.dispatch('click', button);
    doc.dispatch('click', element([]));

    assert.equal(printed, 1);
});

test('a select with data-ag-autosubmit submits its form through requestSubmit', () => {
    const doc = fakeDocument();
    initPageActions(doc, { print: () => {} });
    const submitted = [];
    const form = { requestSubmit: () => submitted.push('requestSubmit'), submit: () => submitted.push('submit') };
    const select = element(['data-ag-autosubmit'], { form });

    doc.dispatch('change', select);
    doc.dispatch('change', element([], { form }));

    assert.deepEqual(submitted, ['requestSubmit']);
});

test('initialising twice binds the listeners once', () => {
    const doc = fakeDocument();
    let printed = 0;
    initPageActions(doc, { print: () => { printed += 1; } });
    initPageActions(doc, { print: () => { printed += 1; } });

    const button = element(['data-ag-print']);
    doc.dispatch('click', button);

    assert.equal(printed, 1);
});
