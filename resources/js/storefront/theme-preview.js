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

function previewStyles() {
    const style = document.createElement('style');
    style.textContent = `
        [data-ag-preview] .store-cookie-consent { display: none !important; }
        [data-ag-edit] { border-radius: 4px; cursor: text; transition: outline-color 120ms ease; outline: 1.5px dashed transparent; outline-offset: 3px; }
        [data-ag-edit]:hover { outline-color: rgb(21 94 239 / 0.55); }
        /* Outline only: a background or inset shadow would cover gradient text (background-clip: text). */
        [data-ag-edit]:focus { outline: 2px solid #155eef; }
        [data-ag-edit]:empty::before { content: attr(data-ag-placeholder); opacity: 0.45; }
        .ag-preview-target { outline: 2px solid transparent; outline-offset: 4px; border-radius: 12px; transition: outline-color 140ms ease; }
        .ag-preview-target.is-hovered { outline-color: rgb(21 94 239 / 0.35); }
        .ag-preview-target.is-selected { outline-color: #155eef; }
        .ag-preview-badge { position: absolute; z-index: 60; transform: translateY(-100%); margin-top: -6px; padding: 3px 8px; border-radius: 6px; background: #155eef; color: #fff; font: 600 11px/1.4 system-ui, sans-serif; letter-spacing: 0.01em; pointer-events: none; opacity: 0; transition: opacity 120ms ease; }
        .ag-preview-badge.is-visible { opacity: 1; }
    `;
    document.head.append(style);
}

/*
 * Store texts (lang strings) carry no markup of their own. The server lists the ones it rendered
 * on this page; each text node with exactly that text becomes an editable span for that key.
 */
function markStoreTexts() {
    let payload = null;
    try {
        payload = JSON.parse(document.getElementById('ag-preview-texts')?.textContent || 'null');
    } catch {
        return;
    }
    if (!payload || typeof payload.texts !== 'object' || typeof payload.locale !== 'string') {
        return;
    }
    // A text shown by two different keys is ambiguous: it stays editable in the panel only.
    const byText = new Map();
    const ambiguous = new Set();
    Object.entries(payload.texts).forEach(([key, text]) => {
        const clean = String(text).replace(/\s+/g, ' ').trim();
        if (clean.length < 2) {
            return;
        }
        if (byText.has(clean)) {
            ambiguous.add(clean);
        }
        byText.set(clean, `texts.${key}.${payload.locale}`);
    });
    ambiguous.forEach((text) => byText.delete(text));
    if (byText.size === 0) {
        return;
    }
    // Merchant content (menu labels, products) is edited elsewhere even when it equals a store text.
    const skip = 'script, style, noscript, template, textarea, select, option, [data-ag-edit], [contenteditable], [data-ag-content], svg';
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
        acceptNode: (node) => (node.parentElement && !node.parentElement.closest(skip) && byText.has(node.nodeValue.replace(/\s+/g, ' ').trim())
            ? NodeFilter.FILTER_ACCEPT
            : NodeFilter.FILTER_REJECT),
    });
    const nodes = [];
    while (walker.nextNode()) {
        nodes.push(walker.currentNode);
    }
    nodes.forEach((node) => {
        const text = node.nodeValue.replace(/\s+/g, ' ').trim();
        const span = document.createElement('span');
        span.dataset.agEdit = byText.get(text);
        span.dataset.agText = '';
        span.textContent = text;
        node.replaceWith(span);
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

    markStoreTexts();

    // Text the merchant may type straight into the page.
    const plaintext = (() => {
        const probe = document.createElement('div');
        probe.setAttribute('contenteditable', 'plaintext-only');
        return probe.contentEditable === 'plaintext-only';
    })();

    document.querySelectorAll('[data-ag-edit]').forEach((element) => {
        const path = element.dataset.agEdit;
        element.setAttribute('contenteditable', plaintext ? 'plaintext-only' : 'true');
        element.setAttribute('spellcheck', 'false');
        element.setAttribute('role', 'textbox');
        element.setAttribute('aria-multiline', MULTILINE.test(path) ? 'true' : 'false');

        element.addEventListener('input', () => send({ type: 'input', path, value: element.innerText.replace(/\n+$/, '') }));
        element.addEventListener('focus', () => {
            const section = element.closest('[data-ag-section]');
            if (section) {
                send({ type: 'select', index: Number(section.dataset.agSection), quiet: true });
            }
        });
        element.addEventListener('keydown', (event) => {
            event.stopPropagation();
            if (event.key === 'Escape' || (event.key === 'Enter' && !MULTILINE.test(path))) {
                event.preventDefault();
                element.blur();
            }
        });
        element.addEventListener('keyup', (event) => event.preventDefault());
        element.addEventListener('paste', (event) => {
            event.preventDefault();
            const text = (event.clipboardData?.getData('text/plain') || '').replace(/\r/g, '');
            document.execCommand('insertText', false, MULTILINE.test(path) ? text : text.replace(/\n+/g, ' '));
        });
    });

    // Editing text inside a link or a FAQ summary must not navigate or toggle.
    document.addEventListener('click', (event) => {
        const editable = event.target.closest('[data-ag-edit]');
        if (editable) {
            event.preventDefault();
            return;
        }
        const link = event.target.closest('a[href]');
        if (!link) {
            return;
        }
        const url = new URL(link.href, window.location.href);
        if (url.origin !== origin || url.pathname.startsWith('/admin')) {
            event.preventDefault();
            return;
        }
        if (url.pathname === window.location.pathname && url.hash) {
            return;
        }
        event.preventDefault();
        url.searchParams.set('theme_preview', new URLSearchParams(window.location.search).get('theme_preview') || '');
        sessionStorage.removeItem(SCROLL_KEY);
        window.location.assign(url.toString());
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
                // Store texts that are not on this page need no reload.
                if (!data.path.startsWith('texts.')) {
                    send({ type: 'missing', path: data.path });
                }
                return;
            }
            targets.forEach((element) => {
                if (document.activeElement !== element) {
                    element.textContent = data.value;
                }
            });
            placeBadge(selected);
        } else if (data.type === 'select') {
            select(Number(data.index), true);
        } else if (data.type === 'focus') {
            // Navigation editor: show the menu being edited.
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
