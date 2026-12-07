/*
 * Customizer preview bridge. Runs only inside the Admin customizer frame (the page carries
 * data-ag-preview, which the server sets for the editor's own draft). It makes marked text
 * editable in place, lets the editor pick a section by clicking it, and keeps navigation
 * inside the draft. Messages are exchanged with the parent window on the same origin only.
 */
const SCROLL_KEY = 'agovena:customizer-preview-scroll';
const SOURCE = 'agovena-preview';
// Paths end with the language code, e.g. sections.0.body.en.
const MULTILINE = /\.(body|answer|lede|text)(\.[a-z_-]+)?$/i;
// Benefits bar texts and menu labels are single lines even where the field is called "text".
const SINGLE_LINE = /^(uspItems|menu)\./;

function previewStyles() {
    const style = document.createElement('style');
    style.textContent = `
        [data-ag-preview] .store-cookie-consent { display: none !important; }
        [data-ag-edit] { border-radius: 4px; cursor: text; transition: outline-color 120ms ease; outline: 1.5px dashed transparent; outline-offset: 3px; }
        [data-ag-edit]:hover { outline-color: rgb(21 94 239 / 0.55); }
        /* Outline only: a background or inset shadow would cover gradient text (background-clip: text). */
        [data-ag-edit]:focus { outline: 2px solid #155eef; }
        .ag-preview-target { outline: 2px solid transparent; outline-offset: 4px; border-radius: 12px; transition: outline-color 140ms ease; }
        .ag-preview-target.is-hovered { outline-color: rgb(21 94 239 / 0.35); }
        .ag-preview-target.is-selected { outline-color: #155eef; }
        .ag-preview-badge { position: absolute; z-index: 60; transform: translateY(-100%); margin-top: -6px; padding: 3px 8px; border-radius: 6px; background: #155eef; color: #fff; font: 600 11px/1.4 system-ui, sans-serif; letter-spacing: 0.01em; pointer-events: none; opacity: 0; transition: opacity 120ms ease; }
        .ag-preview-badge.is-visible { opacity: 1; }
    `;
    document.head.append(style);
}

export function isMultiline(path) {
    return MULTILINE.test(path) && !SINGLE_LINE.test(path);
}

/** Plain text as the editor stores it: single lines lose their line breaks, and the length is capped. */
export function cleanInlineText(text, multiline, maxLength = 0) {
    let value = String(text ?? '').replace(/\r/g, '').replace(/\u00a0/g, ' ');
    value = multiline ? value.replace(/\n+$/, '') : value.replace(/\s*\n+\s*/g, ' ');

    return maxLength > 0 ? value.slice(0, maxLength) : value;
}

/**
 * What a link click in the store preview does: a link to the Admin switches the customizer to its
 * Admin preview, other sites are blocked, and store pages load inside the draft.
 */
export function previewLinkAction(href, base) {
    const url = new URL(href, base);
    const current = new URL(base);
    if (url.origin !== current.origin) {
        return { action: 'block' };
    }
    if (url.pathname === '/admin' || url.pathname.startsWith('/admin/')) {
        return { action: 'area', area: 'admin' };
    }
    if (url.pathname === current.pathname && url.hash) {
        return { action: 'native' };
    }
    url.searchParams.set('theme_preview', current.searchParams.get('theme_preview') || '');

    return { action: 'navigate', url: url.toString() };
}

function makeEditable(element, send, plaintext) {
    const path = element.dataset.agEdit;
    const multiline = isMultiline(path);
    const maxLength = Number(element.dataset.agMax || 0);
    const read = () => cleanInlineText(multiline ? element.innerText : element.textContent, multiline, maxLength);
    // Every copy of the same text (desktop and drawer menu) follows what is typed.
    const mirror = (value) => document.querySelectorAll('[data-ag-edit]').forEach((other) => {
        if (other !== element && other.dataset.agEdit === path) {
            other.textContent = value;
        }
    });
    let original = null;

    element.setAttribute('contenteditable', plaintext ? 'plaintext-only' : 'true');
    element.setAttribute('spellcheck', 'false');
    element.setAttribute('role', 'textbox');
    element.setAttribute('aria-multiline', multiline ? 'true' : 'false');

    element.addEventListener('input', () => {
        const value = read();
        mirror(value);
        send({ type: 'input', path, value });
    });
    element.addEventListener('beforeinput', (event) => {
        if (maxLength > 0 && event.inputType.startsWith('insert') && element.textContent.length >= maxLength && window.getSelection()?.isCollapsed) {
            event.preventDefault();
        }
    });
    element.addEventListener('focus', () => {
        original = element.textContent;
        const section = element.closest('[data-ag-section]');
        if (section) {
            send({ type: 'select', index: Number(section.dataset.agSection), quiet: true });
        }
    });
    element.addEventListener('blur', () => {
        if (original !== null && element.textContent !== original) {
            send({ type: 'commit', path, value: read() });
        }
        original = null;
    });
    element.addEventListener('keydown', (event) => {
        event.stopPropagation();
        if (event.key === 'Escape') {
            // Escape puts back the text from before this edit.
            event.preventDefault();
            if (original !== null && element.textContent !== original) {
                element.textContent = original;
                mirror(original);
                send({ type: 'commit', path, value: read() });
            }
            original = null;
            element.blur();
        } else if (event.key === 'Enter' && !multiline) {
            event.preventDefault();
            element.blur();
        }
    });
    element.addEventListener('keyup', (event) => event.preventDefault());
    element.addEventListener('paste', (event) => {
        event.preventDefault();
        const text = (event.clipboardData?.getData('text/plain') || '').replace(/\r/g, '');
        document.execCommand('insertText', false, multiline ? text : text.replace(/\n+/g, ' '));
    });
}

export function initThemePreview() {
    if (!document.documentElement.hasAttribute('data-ag-preview') || window.parent === window) {
        return;
    }

    const origin = window.location.origin;
    const send = (message) => window.parent.postMessage({ source: SOURCE, ...message }, origin);
    previewStyles();

    // The store's own language menu edits that language in the customizer instead of leaving the preview.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        const locale = form instanceof HTMLFormElement ? form.querySelector('input[name="locale"]')?.value : null;
        if (!locale || !form.action.endsWith('/preferences/locale')) {
            return;
        }
        event.preventDefault();
        send({ type: 'locale', locale });
    }, true);

    const saved = Number(sessionStorage.getItem(SCROLL_KEY) || 0);
    if (saved > 0) {
        window.scrollTo(0, saved);
    }
    let scrollTimer = null;
    window.addEventListener('scroll', () => {
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(() => sessionStorage.setItem(SCROLL_KEY, String(Math.round(window.scrollY))), 120);
    }, { passive: true });

    // Sections: the wrapper has no box, so its first element carries the outline.
    const badge = document.createElement('div');
    badge.className = 'ag-preview-badge';
    document.body.append(badge);
    const sections = [...document.querySelectorAll('[data-ag-section]')].map((wrapper) => ({
        index: Number(wrapper.dataset.agSection),
        label: wrapper.dataset.agSectionLabel || '',
        target: wrapper.firstElementChild,
    })).filter((section) => section.target);

    const placeBadge = (section) => {
        if (!section) {
            badge.classList.remove('is-visible');
            return;
        }
        const rect = section.target.getBoundingClientRect();
        badge.textContent = section.label;
        badge.style.left = `${Math.max(8, rect.left + window.scrollX)}px`;
        badge.style.top = `${rect.top + window.scrollY - 4}px`;
        badge.classList.add('is-visible');
    };

    let selected = null;
    const select = (index, scroll) => {
        sections.forEach((section) => section.target.classList.toggle('is-selected', section.index === index));
        selected = sections.find((section) => section.index === index) || null;
        placeBadge(selected);
        if (scroll && selected) {
            selected.target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    sections.forEach((section) => {
        section.target.classList.add('ag-preview-target');
        section.target.addEventListener('mouseenter', () => {
            section.target.classList.add('is-hovered');
            placeBadge(section);
        });
        section.target.addEventListener('mouseleave', () => {
            section.target.classList.remove('is-hovered');
            placeBadge(selected);
        });
        section.target.addEventListener('click', (event) => {
            if (event.target.closest('[data-ag-edit]')) {
                return;
            }
            send({ type: 'select', index: section.index });
        }, true);
    });

    // Text the merchant may type straight into the page.
    const plaintext = (() => {
        const probe = document.createElement('div');
        probe.setAttribute('contenteditable', 'plaintext-only');
        return probe.contentEditable === 'plaintext-only';
    })();
    document.querySelectorAll('[data-ag-edit]').forEach((element) => makeEditable(element, send, plaintext));

    // Editing text inside a link or a FAQ summary must not navigate or toggle.
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-ag-edit]')) {
            event.preventDefault();
            return;
        }
        const link = event.target.closest('a[href]');
        if (!link) {
            return;
        }
        const next = previewLinkAction(link.href, window.location.href);
        if (next.action === 'native') {
            return;
        }
        event.preventDefault();
        if (next.action === 'area') {
            // The Admin link in the account menu: the customizer switches to its Admin preview.
            send({ type: 'area', area: next.area });
        } else if (next.action === 'navigate') {
            sessionStorage.removeItem(SCROLL_KEY);
            window.location.assign(next.url);
        }
    }, true);

    // The preview never changes data: carts, logins and searches stay on the live store.
    document.addEventListener('submit', (event) => event.preventDefault(), true);

    window.addEventListener('message', (event) => {
        if (event.origin !== origin || event.source !== window.parent || event.data?.source !== 'agovena-customizer') {
            return;
        }
        const data = event.data;
        if (data.type === 'text') {
            const targets = [...document.querySelectorAll('[data-ag-edit]')].filter((element) => element.dataset.agEdit === data.path);
            if (targets.length === 0) {
                send({ type: 'missing', path: data.path });
                return;
            }
            targets.forEach((element) => {
                if (document.activeElement !== element) {
                    element.textContent = data.value;
                }
            });
            placeBadge(selected);
        } else if (data.type === 'select') {
            // Never scroll away from a text that is being typed in.
            select(Number(data.index), !document.activeElement?.closest?.('[data-ag-edit]'));
        } else if (data.type === 'focus') {
            // Menu editor: show the menu being edited.
            const area = data.target === 'footer' ? document.querySelector('footer') : document.querySelector('header');
            document.querySelectorAll('.ag-preview-area').forEach((element) => element.classList.remove('ag-preview-area', 'is-selected'));
            if (area) {
                area.classList.add('ag-preview-target', 'ag-preview-area', 'is-selected');
                if (data.target === 'footer') {
                    area.scrollIntoView({ behavior: 'smooth', block: 'end' });
                } else {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            }
        }
    });

    window.addEventListener('resize', () => placeBadge(selected));
    send({ type: 'ready', path: window.location.pathname });
}
