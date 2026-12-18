/*
 * One-time code boxes (x-ag.otp-input). Plain JavaScript, no Alpine, so it stays CSP safe and
 * works in any Theme that renders the component.
 *
 * Without JavaScript the component is one normal code field. This script hides that field (it
 * keeps the value and its wire:model) and shows one box per digit:
 *   - only digits; after each digit the focus moves to the next box;
 *   - Backspace in an empty box goes back and clears the previous digit; arrows move the focus;
 *   - pasting or autofill in any box ("482913", "482 913", "482-913") fills every box;
 *   - with data-otp-auto-submit the form is submitted once all boxes are filled. The submit
 *     button stays, so keyboard, screen reader and no-JavaScript users submit as before.
 *   - after a refused code (the error element named in data-otp-error appears) every box is
 *     marked invalid, the focus goes back to the first box and the next key clears the boxes.
 * The server stays the only judge of the code; this only shapes the input.
 */

/** Keeps the digits of a typed, pasted or autofilled text. */
export function digitsOf(text) {
    return String(text ?? '').replace(/\D+/g, '');
}

/**
 * Spreads digits over the boxes from `start`, like a paste or autofill. A full code (as many
 * digits as boxes) always fills from the first box, wherever it was pasted.
 *
 * @param {string[]} values current box values
 * @param {number} start box that received the text
 * @param {string} text typed or pasted text
 * @returns {{values: string[], focus: number}} new values and the box to focus
 */
export function spread(values, start, text) {
    const length = values.length;
    const digits = digitsOf(text);
    const next = values.slice();

    if (digits === '') {
        return { values: next, focus: start };
    }

    const from = digits.length >= length ? 0 : start;
    const used = digits.slice(0, length - from);
    for (let i = 0; i < used.length; i++) {
        next[from + i] = used[i];
    }

    const end = from + used.length;

    return { values: next, focus: Math.min(end, length - 1) };
}

/** The code the boxes form, only when every box holds a digit. */
export function completeCode(values) {
    return values.every((value) => /^\d$/.test(value)) ? values.join('') : null;
}

/**
 * Controller for one component. Works on plain objects with `value`, `focus()` and
 * `dataset`, so it is testable without a browser.
 */
export class OtpController {
    /**
     * @param {{fieldset: object, field: object, boxes: object[], form?: object|null, summary?: object|null, onInvalidChange?: Function}} parts
     */
    constructor({ fieldset, field, boxes, form = null, summary = null }) {
        this.fieldset = fieldset;
        this.field = field;
        this.boxes = boxes;
        this.form = form;
        this.summary = summary;
        this.clearOnNextKey = false;
        this.errorShown = false;
        this.lastSubmitted = null;
        this.autoSubmit = fieldset?.dataset?.otpAutoSubmit === 'true';
    }

    values() {
        return this.boxes.map((box) => String(box.value ?? ''));
    }

    write(values) {
        values.forEach((value, i) => {
            if (this.boxes[i].value !== value) {
                this.boxes[i].value = value;
            }
        });
        this.sync();
    }

    /** Copies the boxes into the real field and tells Livewire (wire:model listens for input). */
    sync() {
        const code = this.values().join('');
        if (this.field.value !== code) {
            this.field.value = code;
            this.field.dispatchEvent?.(new Event('input', { bubbles: true }));
        }
        if (this.summary) {
            const template = this.summary.dataset?.template || ':code';
            this.summary.textContent = code === '' ? '' : template.replace(':code', code.split('').join(' '));
        }
    }

    focus(index) {
        const box = this.boxes[Math.max(0, Math.min(index, this.boxes.length - 1))];
        box.focus?.();
        box.select?.();
    }

    /** Clears every box once after an error, before the new key lands. */
    clearIfRefused() {
        if (!this.clearOnNextKey) {
            return false;
        }
        this.clearOnNextKey = false;
        this.setInvalid(false);
        this.write(this.boxes.map(() => ''));

        return true;
    }

    /** Input that skipped keydown: mobile keyboards, autofill of the whole code, IME. */
    onInput(index, rawValue) {
        const digits = digitsOf(rawValue);
        this.clearIfRefused();
        const values = this.values();
        values[index] = '';
        if (digits === '') {
            this.write(values);

            return;
        }
        const { values: next, focus } = spread(values, index, digits);
        this.write(next);
        this.focus(focus);
        this.maybeSubmit();
    }

    onPaste(index, text) {
        this.clearIfRefused();
        const { values, focus } = spread(this.values(), index, text);
        this.write(values);
        this.focus(focus);
        this.maybeSubmit();
    }

    /** @returns {boolean} true when the key was handled (the caller prevents the default). */
    onKeydown(index, key) {
        if (key === 'Backspace') {
            if (this.clearIfRefused()) {
                this.focus(0);

                return true;
            }
            const values = this.values();
            if (values[index] !== '') {
                values[index] = '';
                this.write(values);

                return true;
            }
            if (index > 0) {
                values[index - 1] = '';
                this.write(values);
                this.focus(index - 1);
            }

            return true;
        }
        if (key === 'Delete') {
            const values = this.values();
            values[index] = '';
            this.write(values);

            return true;
        }
        if (key === 'ArrowLeft') {
            this.focus(index - 1);

            return true;
        }
        if (key === 'ArrowRight') {
            this.focus(index + 1);

            return true;
        }
        if (key === 'Home') {
            this.focus(0);

            return true;
        }
        if (key === 'End') {
            this.focus(this.boxes.length - 1);

            return true;
        }
        if (/^\d$/.test(key)) {
            if (this.clearIfRefused()) {
                this.write([key, ...this.boxes.slice(1).map(() => '')]);
                this.focus(1);
                this.maybeSubmit();

                return true;
            }
            // Typing over a filled box replaces it instead of being blocked by maxlength.
            const values = this.values();
            values[index] = key;
            this.write(values);
            this.focus(index + 1 < this.boxes.length ? index + 1 : index);
            this.maybeSubmit();

            return true;
        }

        return false;
    }

    maybeSubmit() {
        const code = completeCode(this.values());
        if (!this.autoSubmit || code === null || code === this.lastSubmitted || !this.form) {
            return;
        }
        this.lastSubmitted = code;
        if (typeof this.form.requestSubmit === 'function') {
            this.form.requestSubmit();
        }
    }

    /** Called after every Livewire update: a fresh error marks the boxes and refocuses the first. */
    refresh(hasError) {
        if (hasError && !this.errorShown) {
            this.errorShown = true;
            this.clearOnNextKey = true;
            this.setInvalid(true);
            this.focus(0);
        } else if (!hasError) {
            this.errorShown = false;
            this.clearOnNextKey = false;
            this.setInvalid(false);
        }
    }

    /** Every submit (button, Enter or automatic) may bring the same error back, which then shows again. */
    onSubmit() {
        this.lastSubmitted = completeCode(this.values());
        this.errorShown = false;
        this.clearOnNextKey = false;
    }

    setInvalid(invalid) {
        for (const box of this.boxes) {
            if (invalid) {
                box.setAttribute?.('aria-invalid', 'true');
            } else {
                box.removeAttribute?.('aria-invalid');
            }
        }
        if (this.fieldset.dataset) {
            this.fieldset.dataset.otpInvalid = invalid ? 'true' : 'false';
        }
    }
}

const controllers = new WeakMap();

function errorPresent(fieldset) {
    const id = fieldset.dataset.otpError || '';

    return id !== '' && fieldset.ownerDocument.getElementById(id) !== null;
}

/** Turns one rendered component into boxes. Safe to call twice. */
export function enhanceOtpInput(fieldset) {
    if (controllers.has(fieldset)) {
        return controllers.get(fieldset);
    }

    const field = fieldset.querySelector('[data-otp-field]');
    const group = fieldset.querySelector('[data-otp-digits]');
    const boxes = Array.from(fieldset.querySelectorAll('[data-otp-digit]'));
    if (!field || !group || boxes.length === 0) {
        return null;
    }

    const controller = new OtpController({
        fieldset,
        field,
        boxes,
        form: fieldset.closest('form'),
        summary: fieldset.querySelector('[data-otp-summary]'),
    });
    controllers.set(fieldset, controller);

    // The boxes take over: the field keeps the value for Livewire but leaves the tab order.
    // A hidden required field would block the submit without a visible message, so each box is required instead.
    field.hidden = true;
    field.tabIndex = -1;
    boxes.forEach((box) => {
        box.required = field.required;
    });
    field.required = false;
    group.hidden = false;
    fieldset.dataset.otpEnhanced = 'true';
    const start = digitsOf(field.value).slice(0, boxes.length).split('');
    controller.write(boxes.map((_, i) => start[i] ?? ''));

    boxes.forEach((box, index) => {
        box.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }
            if (controller.onKeydown(index, event.key)) {
                event.preventDefault();
            }
        });
        // Autofill, IME and mobile keyboards that skip keydown land here.
        box.addEventListener('input', () => controller.onInput(index, box.value));
        box.addEventListener('paste', (event) => {
            event.preventDefault();
            controller.onPaste(index, event.clipboardData?.getData('text') || '');
        });
        box.addEventListener('focus', () => box.select());
    });

    controller.form?.addEventListener('submit', () => controller.onSubmit());
    if (errorPresent(fieldset)) {
        controller.refresh(true);
    }

    return controller;
}

function refreshAll(root = document) {
    root.querySelectorAll('[data-otp-input]').forEach((fieldset) => {
        const controller = enhanceOtpInput(fieldset);
        controller?.refresh(errorPresent(fieldset));
    });
}

let started = false;

/** Wires every component on the page, also ones Livewire adds later (recovery code toggle). */
export function initOtpInputs() {
    if (started || typeof document === 'undefined') {
        return;
    }
    started = true;

    const hookLivewire = () => {
        window.Livewire?.hook?.('morphed', () => refreshAll());
    };
    if (window.Livewire?.hook) {
        hookLivewire();
    } else {
        document.addEventListener('livewire:init', hookLivewire, { once: true });
    }
    document.addEventListener('livewire:navigated', () => refreshAll());

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => refreshAll(), { once: true });
    } else {
        refreshAll();
    }
}
