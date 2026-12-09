import assert from 'node:assert/strict';
import { test } from 'node:test';
import { evaluatePassword, syncPasswordChecklist } from '../../resources/js/shared/password-checklist.js';

// The same cases as tests/Feature/Auth/PasswordPolicyTest.php, so the hint and the
// server rule (Password::min(10)->mixedCase()->numbers()->symbols()) agree.
const allMet = { length: true, uppercase: true, lowercase: true, number: true, symbol: true };

test('a password that meets the policy ticks every rule', () => {
    for (const value of ['Agovena-Pass-2026!', 'Abcdefg1!x', 'Abcdefg 1x', 'Ééééééé1!x']) {
        assert.deepEqual(evaluatePassword(value, 10), allMet, value);
    }
});

test('each rule fails on its own like the server rule', () => {
    assert.deepEqual(evaluatePassword('password123', 10), { ...allMet, uppercase: false, symbol: false });
    assert.equal(evaluatePassword('Abcdef1!x', 10).length, false, 'nine characters');
    assert.equal(evaluatePassword('abcdefgh1!', 10).uppercase, false);
    assert.equal(evaluatePassword('ABCDEFGH1!', 10).lowercase, false);
    assert.equal(evaluatePassword('Abcdefghi!', 10).number, false);
    assert.equal(evaluatePassword('Abcdefgh12', 10).symbol, false);
});

test('length counts characters, not UTF-16 code units or bytes', () => {
    assert.equal(evaluatePassword('Ééééééé1!', 10).length, false);
    // Four emoji are eight UTF-16 code units but four characters (mb_strlen counts four).
    assert.equal(evaluatePassword('😀😀😀😀Aa1!xy', 10).length, true);
    assert.equal(evaluatePassword('😀😀😀😀Aa1!x', 10).length, false);
});

test('unicode categories match Laravel: non-latin letters, digits and symbols count', () => {
    const result = evaluatePassword('Ωλ٣€', 1);
    assert.equal(result.uppercase, true, 'Greek capital is an uppercase letter');
    assert.equal(result.lowercase, true, 'Greek small is a lowercase letter');
    assert.equal(result.number, true, 'Arabic-Indic digit is a number');
    assert.equal(result.symbol, true, 'currency sign is a symbol');
});

test('an empty value meets nothing', () => {
    assert.deepEqual(evaluatePassword('', 10), { length: false, uppercase: false, lowercase: false, number: false, symbol: false });
});

function fakeChecklist(value) {
    const items = ['length', 'uppercase', 'lowercase', 'number', 'symbol'].map((rule) => {
        const state = { textContent: '' };
        return {
            dataset: { rule, met: 'false' },
            querySelector: (selector) => (selector === '[data-password-checklist-state]' ? state : null),
            state,
        };
    });
    const input = { value };
    const list = {
        dataset: { passwordChecklistFor: 'pw', passwordMin: '10', metLabel: 'Met', notMetLabel: 'Not met' },
        querySelectorAll: (selector) => (selector === '[data-rule]' ? items : []),
        ownerDocument: { getElementById: (id) => (id === 'pw' ? input : null) },
    };

    return { list, items, input };
}

test('syncing a checklist marks each row and writes the state text', () => {
    const { list, items } = fakeChecklist('Abcdefgh1');

    syncPasswordChecklist(list);

    assert.equal(list.dataset.enhanced, 'true');
    assert.deepEqual(items.map((item) => item.dataset.met), ['false', 'true', 'true', 'true', 'false']);
    assert.deepEqual(items.map((item) => item.state.textContent), ['Not met', 'Met', 'Met', 'Met', 'Not met']);
});

test('syncing only rewrites rows whose state changed, so screen readers hear only the change', () => {
    const { list, items, input } = fakeChecklist('Abcdefgh1');
    syncPasswordChecklist(list);
    const writes = [];
    items.forEach((item, index) => {
        let text = item.state.textContent;
        Object.defineProperty(item.state, 'textContent', {
            get: () => text,
            set: (next) => { writes.push(index); text = next; },
        });
    });

    input.value = 'Abcdefgh1!';
    syncPasswordChecklist(list);

    assert.deepEqual(writes, [0, 4]);
});

test('a checklist without its input is left alone', () => {
    const { list, items } = fakeChecklist('');
    list.dataset.passwordChecklistFor = 'missing';

    syncPasswordChecklist(list);

    assert.equal(list.dataset.enhanced, undefined);
    assert.deepEqual(items.map((item) => item.state.textContent), ['', '', '', '', '']);
});
