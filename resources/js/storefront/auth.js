/*
 * Small helpers for the sign-in and security pages, in plain JavaScript (CSP safe, no Alpine)
 * and delegated from the document, so markup that Livewire replaces keeps working:
 *   [data-password-toggle="<input id>"]   shows or hides a password (aria-pressed, label swap)
 *   [data-password-match="<input id>"]    live "Passwords match" hint on a confirmation field
 *   [data-copy-text] / [data-copy-target]  copies a text or an element's text to the clipboard
 *   [data-download-text]                  saves a text as a .txt file (recovery codes)
 * The server stays the judge: the match hint never blocks a submit.
 */

function byId(id) {
    return id ? document.getElementById(id) : null;
}

function togglePassword(button) {
    const input = byId(button.dataset.passwordToggle);
    if (!(input instanceof HTMLInputElement)) {
        return;
    }
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.setAttribute('aria-pressed', show ? 'true' : 'false');
    const label = show ? button.dataset.hideLabel : button.dataset.showLabel;
    if (label) {
        button.setAttribute('aria-label', label);
        button.title = label;
    }
}

/** Returns 'empty', 'match' or 'mismatch' for a confirmation field. */
export function passwordMatchState(password, confirmation) {
    if (confirmation === '') {
        return 'empty';
    }

    return password === confirmation ? 'match' : 'mismatch';
}

function syncMatch(hint) {
    const confirmation = byId(hint.dataset.passwordMatchFor);
    const password = byId(hint.dataset.passwordMatch);
    if (!(confirmation instanceof HTMLInputElement) || !(password instanceof HTMLInputElement)) {
        return;
    }
    const state = passwordMatchState(password.value, confirmation.value);
    hint.dataset.state = state;
    const text = state === 'match' ? hint.dataset.matchLabel : state === 'mismatch' ? hint.dataset.mismatchLabel : '';
    const label = hint.querySelector('[data-password-match-label]') ?? hint;
    if (label.textContent !== text) {
        label.textContent = text;
    }
}

function syncMatches() {
    document.querySelectorAll('[data-password-match]').forEach(syncMatch);
}

async function copyText(button) {
    const target = byId(button.dataset.copyTarget);
    const text = button.dataset.copyText ?? target?.textContent?.trim() ?? '';
    if (text === '' || !navigator.clipboard?.writeText) {
        return;
    }
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        return;
    }
    const label = button.querySelector('[data-copy-label]');
    const done = button.dataset.copiedLabel;
    if (label && done) {
        const original = label.textContent;
        label.textContent = done;
        button.dataset.copied = 'true';
        window.setTimeout(() => {
            label.textContent = original;
            delete button.dataset.copied;
        }, 2000);
    }
}

function downloadText(button) {
    const target = byId(button.dataset.downloadTarget);
    const text = button.dataset.downloadText || target?.innerText || '';
    if (text.trim() === '') {
        return;
    }
    const url = URL.createObjectURL(new Blob([text.trim() + '\n'], { type: 'text/plain' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = button.dataset.downloadName || 'recovery-codes.txt';
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

let started = false;

export function initAuthHelpers() {
    if (started || typeof document === 'undefined') {
        return;
    }
    started = true;

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const toggle = target?.closest('[data-password-toggle]');
        if (toggle) {
            event.preventDefault();
            togglePassword(toggle);

            return;
        }
        const copy = target?.closest('[data-copy-target], [data-copy-text]');
        if (copy) {
            event.preventDefault();
            copyText(copy);

            return;
        }
        const download = target?.closest('[data-download-target], [data-download-text]');
        if (download) {
            event.preventDefault();
            downloadText(download);
        }
    });

    document.addEventListener('input', (event) => {
        if (event.target instanceof HTMLInputElement && event.target.type !== 'checkbox') {
            syncMatches();
        }
    });

    const hookLivewire = () => {
        window.Livewire?.hook?.('morphed', () => syncMatches());
    };
    if (window.Livewire?.hook) {
        hookLivewire();
    } else {
        document.addEventListener('livewire:init', hookLivewire, { once: true });
    }
}
