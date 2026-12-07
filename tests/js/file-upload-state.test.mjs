import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fileUploadState } from '../../resources/js/shared/file-upload.js';

function instance(files) {
    const input = Object.assign(Object.create(globalThis.HTMLInputElement?.prototype ?? {}), { type: 'file', files });
    const state = fileUploadState();
    state.$root = { querySelector: () => input, dataset: { filesSelectedLabel: ':count files' } };
    state.$nextTick = (callback) => callback();
    return { state, input };
}

test('file label is cleared when Livewire empties the input after a request', () => {
    const { state, input } = instance([{ name: 'shot.png' }]);
    let onCommit;
    const unsubscribe = () => { onCommit = null; };
    globalThis.window = { Livewire: { hook: (name, callback) => { assert.equal(name, 'commit'); onCommit = callback; return unsubscribe; } } };

    try {
        state.fileLabel = 'shot.png';
        state.init();

        input.files = [];
        let finish;
        onCommit({ succeed: (callback) => { finish = callback; } });
        finish();

        assert.equal(state.fileLabel, '');
        state.destroy();
        assert.equal(onCommit, null, 'the hook is released with the component');
    } finally {
        delete globalThis.window;
    }
});

test('file label keeps the chosen file while the input still holds it', () => {
    const { state } = instance([{ name: 'shot.png' }]);
    let onCommit;
    globalThis.window = { Livewire: { hook: (name, callback) => { onCommit = callback; return () => {}; } } };

    try {
        state.fileLabel = 'shot.png';
        state.init();
        let finish;
        onCommit({ succeed: (callback) => { finish = callback; } });
        finish();

        assert.equal(state.fileLabel, 'shot.png');
    } finally {
        delete globalThis.window;
    }
});

test('file label state works without Livewire on the page', () => {
    const { state } = instance([]);
    globalThis.window = {};
    try {
        assert.doesNotThrow(() => { state.init(); state.destroy(); });
    } finally {
        delete globalThis.window;
    }
});
