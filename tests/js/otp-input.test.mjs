import assert from 'node:assert/strict';
import { test } from 'node:test';
import { completeCode, digitsOf, OtpController, spread } from '../../resources/js/shared/otp-input.js';

function fakeBox() {
    const box = {
        value: '',
        attributes: {},
        focused: false,
        focus() {
            for (const other of box.all) {
                other.focused = false;
            }
            box.focused = true;
        },
        select() {},
        setAttribute(name, value) {
            box.attributes[name] = value;
        },
        removeAttribute(name) {
            delete box.attributes[name];
        },
    };

    return box;
}

function fakeOtp({ autoSubmit = true } = {}) {
    const boxes = Array.from({ length: 6 }, fakeBox);
    boxes.forEach((box) => {
        box.all = boxes;
    });
    const events = [];
    const field = {
        value: '',
        dispatchEvent(event) {
            events.push(event.type);
        },
    };
    const form = {
        submits: 0,
        requestSubmit() {
            form.submits += 1;
            controller.onSubmit();
        },
    };
    const summary = { dataset: { template: 'Code entered: :code' }, textContent: '' };
    const fieldset = { dataset: { otpAutoSubmit: autoSubmit ? 'true' : 'false' } };
    const controller = new OtpController({ fieldset, field, boxes, form, summary });

    const focused = () => boxes.findIndex((box) => box.focused);
    const values = () => boxes.map((box) => box.value).join('|');

    return { controller, boxes, field, form, summary, fieldset, events, focused, values };
}

test('digitsOf keeps only digits', () => {
    assert.equal(digitsOf('482 913'), '482913');
    assert.equal(digitsOf('482-913'), '482913');
    assert.equal(digitsOf(' a4b8 '), '48');
    assert.equal(digitsOf(null), '');
});

test('spread fills from the box that received the text and caps at the last box', () => {
    assert.deepEqual(spread(['', '', '', '', '', ''], 2, '57'), { values: ['', '', '5', '7', '', ''], focus: 4 });
    assert.deepEqual(spread(['', '', '', '', '', ''], 4, '5791'), { values: ['', '', '', '', '5', '7'], focus: 5 });
    assert.deepEqual(spread(['1', '', '', '', '', ''], 0, 'x'), { values: ['1', '', '', '', '', ''], focus: 0 });
});

test('a full code fills every box, wherever it lands', () => {
    assert.deepEqual(spread(['', '', '', '', '', ''], 3, '482913').values, ['4', '8', '2', '9', '1', '3']);
    assert.deepEqual(spread(['', '', '', '', '', ''], 5, '482 913 77').values, ['4', '8', '2', '9', '1', '3']);
});

test('completeCode only returns a code when every box holds one digit', () => {
    assert.equal(completeCode(['4', '8', '2', '9', '1', '3']), '482913');
    assert.equal(completeCode(['4', '8', '', '9', '1', '3']), null);
});

test('typing a digit fills the box and moves the focus to the next box', () => {
    const otp = fakeOtp();
    otp.boxes[0].focus();
    assert.equal(otp.controller.onKeydown(0, '4'), true);
    assert.equal(otp.values(), '4|||||');
    assert.equal(otp.focused(), 1);
    assert.equal(otp.field.value, '4');
    assert.deepEqual(otp.events, ['input']);
});

test('letters are not accepted and the default is not prevented for unrelated keys', () => {
    const otp = fakeOtp();
    assert.equal(otp.controller.onKeydown(0, 'a'), false);
    assert.equal(otp.controller.onKeydown(0, 'Tab'), false);
    otp.controller.onInput(0, 'a');
    assert.equal(otp.values(), '|||||');
});

test('backspace in an empty box goes back and clears the previous digit', () => {
    const otp = fakeOtp();
    otp.controller.onKeydown(0, '4');
    otp.controller.onKeydown(1, '8');
    assert.equal(otp.focused(), 2);
    assert.equal(otp.controller.onKeydown(2, 'Backspace'), true);
    assert.equal(otp.values(), '4|||||');
    assert.equal(otp.focused(), 1);
    assert.equal(otp.field.value, '4');
});

test('backspace in a filled box clears it and stays', () => {
    const otp = fakeOtp();
    otp.controller.onKeydown(0, '4');
    otp.controller.onKeydown(1, '8');
    otp.boxes[1].focus();
    otp.controller.onKeydown(1, 'Backspace');
    assert.equal(otp.values(), '4|||||');
    assert.equal(otp.focused(), 1);
});

test('arrow keys, Home and End move the focus', () => {
    const otp = fakeOtp();
    otp.controller.onKeydown(2, 'ArrowLeft');
    assert.equal(otp.focused(), 1);
    otp.controller.onKeydown(1, 'ArrowRight');
    assert.equal(otp.focused(), 2);
    otp.controller.onKeydown(2, 'End');
    assert.equal(otp.focused(), 5);
    otp.controller.onKeydown(5, 'Home');
    assert.equal(otp.focused(), 0);
});

test('pasting a code in any box fills every box and submits once', () => {
    for (const pasted of ['482913', '482 913', '482-913']) {
        const otp = fakeOtp();
        otp.controller.onPaste(3, pasted);
        assert.equal(otp.values(), '4|8|2|9|1|3', pasted);
        assert.equal(otp.field.value, '482913');
        assert.equal(otp.form.submits, 1);
        assert.equal(otp.focused(), 5);
        assert.equal(otp.summary.textContent, 'Code entered: 4 8 2 9 1 3');
    }
});

test('autofill of the whole code into the first box spreads it (input event without keydown)', () => {
    const otp = fakeOtp();
    otp.controller.onInput(0, '482913');
    assert.equal(otp.values(), '4|8|2|9|1|3');
    assert.equal(otp.form.submits, 1);
});

test('the sixth typed digit submits the form automatically, the same code only once', () => {
    const otp = fakeOtp();
    '48291'.split('').forEach((digit, i) => otp.controller.onKeydown(i, digit));
    assert.equal(otp.form.submits, 0, 'not before all six digits');
    otp.controller.onKeydown(5, '3');
    assert.equal(otp.form.submits, 1);
    otp.controller.onKeydown(5, '3');
    assert.equal(otp.form.submits, 1, 'the same complete code is not sent twice in a row');
});

test('without auto submit the code is only written to the field', () => {
    const otp = fakeOtp({ autoSubmit: false });
    otp.controller.onPaste(0, '482913');
    assert.equal(otp.field.value, '482913');
    assert.equal(otp.form.submits, 0);
});

test('a refused code marks every box, focuses the first and the next key clears the boxes', () => {
    const otp = fakeOtp();
    otp.controller.onPaste(0, '123456');
    otp.controller.refresh(true);
    assert.equal(otp.fieldset.dataset.otpInvalid, 'true');
    assert.ok(otp.boxes.every((box) => box.attributes['aria-invalid'] === 'true'));
    assert.equal(otp.focused(), 0);

    otp.controller.refresh(true);
    assert.equal(otp.values(), '1|2|3|4|5|6', 'a second morph with the same error changes nothing');

    otp.controller.onKeydown(0, '7');
    assert.equal(otp.values(), '7|||||');
    assert.equal(otp.fieldset.dataset.otpInvalid, 'false');
    assert.ok(otp.boxes.every((box) => !('aria-invalid' in box.attributes)));
    assert.equal(otp.focused(), 1);
    assert.equal(otp.field.value, '7');
});

test('after a refused code, pasting a new code replaces the old one and submits it', () => {
    const otp = fakeOtp();
    otp.controller.onPaste(0, '123456');
    otp.controller.refresh(true);
    otp.controller.onPaste(0, '654321');
    assert.equal(otp.values(), '6|5|4|3|2|1');
    assert.equal(otp.form.submits, 2);
});

test('the same refused code shows its error again after a manual submit', () => {
    const otp = fakeOtp();
    otp.controller.onPaste(0, '123456');
    otp.controller.refresh(true);
    otp.boxes[3].focus();
    otp.controller.onSubmit();
    otp.controller.refresh(true);
    assert.equal(otp.focused(), 0, 'focus returns to the first box for the second error');
});
