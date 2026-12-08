import assert from 'node:assert/strict';
import { test } from 'node:test';
import { registerPageEditorComponents } from '../../resources/js/admin/page-editor.js';

const STORED = '/storage/pages/' + 'a'.repeat(40) + '.png';

function mountImageEditor() {
    let factory;
    registerPageEditorComponents({ data(name, callback) { if (name === 'agPageEditor') factory = callback; } });
    const component = factory();
    const log = [];
    const input = { value: 'C:\\fakepath\\chart.png', files: [new Blob(['png'], { type: 'image/png' })] };
    component.$root = { dataset: { imageInput: 'page-image' } };
    component.$nextTick = (callback) => callback();
    component.$refs = {
        imageAlt: { focus() { log.push('focus-alt'); } },
        imageDialog: { querySelectorAll: () => [] },
    };
    component.$wire = {
        set(key, value, live) { log.push(['set', key, value, live]); },
        uploadImage() { log.push(['uploadImage']); },
        discardImage() { log.push(['discardImage']); },
        cancelUpload(name) { log.push(['cancelUpload', name]); },
    };
    component.imageInput = () => input;
    component.editor = {
        commands: { focus() { log.push('focus-editor'); } },
        chain: () => ({ focus: () => ({ setImage: (image) => ({ run: () => log.push(['setImage', image]) }) }) }),
    };
    return { component, log, input };
}

function withPromptTrap(callback) {
    const previousWindow = globalThis.window;
    globalThis.window = {
        location: { origin: 'https://store.example' },
        prompt: () => { throw new Error('window.prompt must not be used for the image description'); },
    };
    try {
        return callback();
    } finally {
        globalThis.window = previousWindow;
    }
}

test('choosing an image opens the dialog with a local preview and an upload in progress, without window.prompt', () => {
    const { component, log } = mountImageEditor();
    withPromptTrap(() => component.imageUploadStarted());

    assert.equal(component.imageDialog, true);
    assert.equal(component.imageUploading, true);
    assert.match(component.imagePreview, /^blob:/);
    assert.equal(component.imageProgress, 0);
    assert.deepEqual(log, ['focus-alt'], 'the description field takes focus when the dialog opens');
    component.imageUploadProgress({ detail: { progress: 42 } });
    assert.equal(component.imageProgress, 42);
    component.closeImageDialog();
});

test('Insert waits for the upload and refuses an empty description with a visible error and focus on the field', () => {
    const { component, log } = mountImageEditor();
    withPromptTrap(() => {
        component.imageUploadStarted();
        log.length = 0;
        component.imageAlt = 'Sales chart';
        component.confirmImage();
        assert.deepEqual(log, [], 'nothing is sent while the file is still uploading');

        component.imageUploaded();
        assert.equal(component.imageUploading, false);
        component.imageAlt = '   ';
        component.confirmImage();
        assert.equal(component.imageAltInvalid, true);
        assert.deepEqual(log, ['focus-alt']);
        assert.equal(component.imageDialog, true, 'an empty description no longer cancels silently');

        component.altInput();
        assert.equal(component.imageAltInvalid, false);
    });
    component.closeImageDialog();
});

test('Insert sends the trimmed description to Livewire and the dispatched upload closes the dialog and inserts the image', () => {
    const { component, log, input } = mountImageEditor();
    withPromptTrap(() => {
        component.imageUploadStarted();
        component.imageUploaded();
        log.length = 0;
        assert.equal(input.value, '', 'the native file input is cleared once Livewire holds the upload');
        component.imageAlt = '  Sales chart ';
        component.confirmImage();
        assert.deepEqual(log, [['set', 'imageAlt', 'Sales chart', false], ['uploadImage']]);
        assert.equal(component.imageDialog, true, 'the dialog stays open until the server accepted the image');

        log.length = 0;
        component.insertImage(STORED, 'Sales chart');
    });
    assert.deepEqual(log, [['setImage', { src: STORED, alt: 'Sales chart' }], 'focus-editor']);
    assert.equal(component.imageDialog, false);
    assert.equal(component.imageAlt, '');
    assert.equal(component.imagePreview, '');
});

test('Cancel during an upload cancels it, after the upload it discards the staged file, and both return focus to the editor', () => {
    const { component, log } = mountImageEditor();
    component.imageUploadStarted();
    log.length = 0;
    component.cancelImage();
    assert.deepEqual(log, [['cancelUpload', 'image'], 'focus-editor']);
    assert.equal(component.imageDialog, false);

    log.length = 0;
    component.imageUploadStarted();
    component.imageUploaded();
    log.length = 0;
    component.cancelImage();
    assert.deepEqual(log, [['discardImage'], 'focus-editor']);
    assert.equal(component.imageDialog, false);
});

test('a failed upload keeps the dialog open in an error state that can be dismissed', () => {
    const { component, log } = mountImageEditor();
    component.imageUploadStarted();
    component.imageUploadFailed();
    log.length = 0;
    assert.equal(component.imageDialog, true);
    assert.equal(component.imageUploading, false);
    assert.equal(component.imageFailed, true);
    component.cancelImage();
    assert.deepEqual(log, [['discardImage'], 'focus-editor']);
    assert.equal(component.imageFailed, false);
});

test('Tab cycles inside the dialog in both directions', () => {
    const { component } = mountImageEditor();
    const [first, middle, last] = ['a', 'b', 'c'].map((name) => ({ name, focused: 0, focus() { this.focused += 1; } }));
    component.$refs.imageDialog.querySelectorAll = () => [first, middle, last];
    const previousDocument = globalThis.document;
    try {
        let prevented = 0;
        const press = (shiftKey) => component.trapImageFocus({ key: 'Tab', shiftKey, preventDefault() { prevented += 1; } });

        globalThis.document = { activeElement: last };
        press(false);
        assert.equal(first.focused, 1);
        globalThis.document = { activeElement: first };
        press(true);
        assert.equal(last.focused, 1);
        globalThis.document = { activeElement: middle };
        press(false);
        assert.equal(prevented, 2, 'only the edges are wrapped, the browser handles the middle');
        assert.equal(middle.focused, 0);
    } finally {
        globalThis.document = previousDocument;
    }
});

test('an image the server rejected cannot be inserted and the next file starts clean', () => {
    const { component, log } = mountImageEditor();
    component.imageUploadStarted();
    component.imageUploaded();
    component.rejectImage();
    assert.equal(component.imageRejected, true);
    component.imageAlt = 'Vector';
    log.length = 0;
    component.confirmImage();
    assert.deepEqual(log, [], 'the refused file is never sent for insertion');

    component.imageUploadStarted();
    assert.equal(component.imageRejected, false);
});

test('a file over the size limit is refused before Livewire starts uploading it', () => {
    const { component, log, input } = mountImageEditor();
    component.$root.dataset.imageMaxBytes = '4194304';
    const huge = Object.defineProperty(new Blob(['png'], { type: 'image/png' }), 'size', { value: 13 * 1024 * 1024 });
    input.files = [huge];
    let stopped = 0;

    component.imageChosen({ target: input, stopPropagation() { stopped += 1; } });

    assert.equal(stopped, 1, 'the change event never reaches the Livewire upload listener');
    assert.equal(component.imageDialog, true);
    assert.equal(component.imageUploading, false);
    assert.equal(component.imageTooLarge, true);
    assert.equal(component.imageRejected, true);
    assert.equal(input.value, '', 'the same file can be chosen again after it is replaced');
    component.confirmImage();
    assert.deepEqual(log.filter((entry) => Array.isArray(entry)), [], 'nothing is sent to Livewire');
});

test('a file within the limit, and events from other inputs, pass through untouched', () => {
    const { component, input } = mountImageEditor();
    component.$root.dataset.imageMaxBytes = '4194304';
    let stopped = 0;
    const event = (target) => ({ target, stopPropagation() { stopped += 1; } });

    input.files = [{ size: 1024, type: 'image/png' }];
    component.imageChosen(event(input));
    input.files = [{ size: 13 * 1024 * 1024, type: 'image/png' }];
    component.imageChosen(event({ files: input.files }));

    assert.equal(stopped, 0);
    assert.equal(component.imageDialog, false);
});
