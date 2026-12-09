/*
 * Live password checklist (x-ag.password-checklist). Plain JavaScript, no Alpine, so it
 * also runs in the installer and stays CSP safe. It is only a hint: the server rule in
 * App\Agovena\Auth\PasswordPolicy (Password::min()->mixedCase()->numbers()->symbols())
 * decides. Each pattern mirrors Laravel's Password rule:
 *   min        mb_strlen       -> count code points with [...value]
 *   mixedCase  \p{Ll} and \p{Lu} (Laravel checks both in one pattern; split per row here)
 *   numbers    /\pN/u
 *   symbols    /\p{Z}|\p{S}|\p{P}/u
 */

const RULES = {
    length: (value, min) => [...value].length >= min,
    uppercase: (value) => /\p{Lu}/u.test(value),
    lowercase: (value) => /\p{Ll}/u.test(value),
    number: (value) => /\p{N}/u.test(value),
    symbol: (value) => /\p{Z}|\p{S}|\p{P}/u.test(value),
};

/**
 * @param {string} value
 * @param {number} minLength
 * @returns {{length: boolean, uppercase: boolean, lowercase: boolean, number: boolean, symbol: boolean}}
 */
export function evaluatePassword(value, minLength) {
    const text = typeof value === 'string' ? value : '';

    return Object.fromEntries(Object.entries(RULES).map(([key, check]) => [key, check(text, minLength)]));
}

/**
 * Updates one checklist from its input. Only rows whose state changed are rewritten,
 * so the polite live region announces just that row.
 */
export function syncPasswordChecklist(list) {
    const input = list.ownerDocument?.getElementById(list.dataset.passwordChecklistFor || '');
    if (!input) {
        return;
    }

    const minLength = Number.parseInt(list.dataset.passwordMin || '', 10) || 0;
    const result = evaluatePassword(input.value, minLength);
    list.dataset.enhanced = 'true';

    for (const item of list.querySelectorAll('[data-rule]')) {
        if (!(item.dataset.rule in result)) {
            continue;
        }

        const met = result[item.dataset.rule] ? 'true' : 'false';
        const state = item.querySelector('[data-password-checklist-state]');
        const label = met === 'true' ? list.dataset.metLabel : list.dataset.notMetLabel;

        if (item.dataset.met !== met) {
            item.dataset.met = met;
        }
        if (state && label && state.textContent !== label) {
            state.textContent = label;
        }
    }
}

function syncAll(root = document) {
    root.querySelectorAll('[data-password-checklist]').forEach((list) => syncPasswordChecklist(list));
}

function onInput(event) {
    const id = event.target instanceof HTMLInputElement ? event.target.id : '';
    if (!id) {
        return;
    }

    document.querySelectorAll('[data-password-checklist]').forEach((list) => {
        if (list.dataset.passwordChecklistFor === id) {
            syncPasswordChecklist(list);
        }
    });
}

let started = false;

/**
 * Wires the checklists once per page. Input events are delegated from the document, so
 * fields that Livewire adds or replaces later work without a new listener; after each
 * morph the rows are synced again because the server markup resets them.
 */
export function initPasswordChecklists() {
    if (started || typeof document === 'undefined') {
        return;
    }
    started = true;

    document.addEventListener('input', onInput);
    document.addEventListener('change', onInput);

    const hookLivewire = () => {
        window.Livewire?.hook?.('morphed', () => syncAll());
    };
    if (window.Livewire?.hook) {
        hookLivewire();
    } else {
        document.addEventListener('livewire:init', hookLivewire, { once: true });
    }
    document.addEventListener('livewire:navigated', () => syncAll());

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => syncAll(), { once: true });
    } else {
        syncAll();
    }
}
