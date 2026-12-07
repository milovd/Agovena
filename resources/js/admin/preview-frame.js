/*
 * Admin preview bridge. Runs only inside the customizer's preview frame when it shows an Admin page
 * (the server sets data-ag-admin-preview for the editor's own draft). Admin links stay in the draft,
 * the customizer itself never loads in the frame, and nothing in the frame changes data.
 */
const SOURCE = 'agovena-preview';
const TOKEN_KEY = 'theme_preview';
const THEME_STORAGE_KEY = 'agovena.theme';

function hasLivewireAction(element) {
    for (let node = element; node instanceof Element && node !== document.body; node = node.parentElement) {
        if ([...node.attributes].some((attribute) => attribute.name.startsWith('wire:click'))) {
            return true;
        }
    }

    return false;
}

/**
 * What a link click in the Admin preview does: Admin pages load inside the draft, store pages
 * switch the customizer back to the store preview, anything else (other sites, downloads,
 * the customizer itself) stays put.
 */
export function adminPreviewLinkAction(url, origin, blocked = false) {
    if (url.origin !== origin) {
        return { action: 'block' };
    }
    const isAdmin = url.pathname === '/admin' || url.pathname.startsWith('/admin/');
    if (!isAdmin) {
        return { action: 'area', area: 'store' };
    }

    return blocked ? { action: 'block' } : { action: 'navigate' };
}

function stop(event) {
    event.preventDefault();
    event.stopImmediatePropagation();
}

export function initAdminPreviewFrame() {
    const root = document.documentElement;
    if (!root.hasAttribute('data-ag-admin-preview') || window.parent === window) {
        return;
    }

    const origin = window.location.origin;
    const token = new URLSearchParams(window.location.search).get(TOKEN_KEY) || '';
    const blocked = (root.dataset.agPreviewBlocked || '').split(/\s+/).filter(Boolean);
    const isBlocked = (path) => blocked.some((prefix) => path === prefix || path.startsWith(`${prefix}/`));

    // Capture phase on the document runs before Livewire's own listeners on the elements.
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }
        if (hasLivewireAction(target)) {
            stop(event);
            return;
        }
        const link = target.closest('a[href]');
        if (!link) {
            return;
        }
        const url = new URL(link.href, window.location.href);
        if (url.origin === origin && url.pathname === window.location.pathname && url.hash) {
            return;
        }
        stop(event);
        const next = adminPreviewLinkAction(url, origin, isBlocked(url.pathname) || link.hasAttribute('download'));
        if (next.action === 'area') {
            // "View store" and other store links: the customizer switches back to its store preview.
            window.parent.postMessage({ source: SOURCE, type: 'area', area: next.area }, origin);
        }
        if (next.action !== 'navigate') {
            return;
        }
        // A full load (not wire:navigate) keeps the draft colours, which live in the page head.
        url.searchParams.set(TOKEN_KEY, token);
        window.location.assign(url.toString());
    }, true);

    document.addEventListener('submit', stop, true);
    for (const type of ['input', 'change']) {
        document.addEventListener(type, (event) => {
            const target = event.target instanceof Element ? event.target : null;
            if (target && [...target.attributes].some((attribute) => attribute.name.startsWith('wire:model'))) {
                event.stopImmediatePropagation();
            }
        }, true);
    }

    // Light or dark follows the customizer page, which shares this origin's storage.
    window.addEventListener('storage', (event) => {
        if (event.key === THEME_STORAGE_KEY && (event.newValue === 'dark' || event.newValue === 'light')) {
            root.setAttribute('data-theme', event.newValue);
        }
    });

    window.parent.postMessage({ source: SOURCE, type: 'ready', path: window.location.pathname }, origin);
}
