/*
 * Theme customizer: links the settings panel to the same-origin preview frame.
 * Text typed in the panel appears in the frame immediately; text typed in the frame is sent
 * back to the panel and the server (menu labels are saved, theme text goes into the draft). Layout, color and toggle changes reload the frame after Livewire saved
 * the draft, keeping the scroll position.
 */
const PREVIEW_SOURCE = 'agovena-preview';
// The store is laid out at these widths and scaled down to fit the stage, like a real screen.
const DEVICE_WIDTHS = { desktop: 1280, tablet: 820, mobile: 390 };
const PANEL_SOURCE = 'agovena-customizer';
const PREVIEW_AREAS = ['store', 'admin'];
// Theme text lands in the draft after a pause; menu labels are written to the database only on commit.
const INLINE_TEXT_DELAY = 350;
// Tablet and phone mockups in design pixels; the whole device is scaled down to fit the stage.
const DEVICE_SPECS = {
    tablet: { width: 820, height: 1180, bezel: 22, statusbar: 0 },
    mobile: { width: 390, height: 844, bezel: 12, statusbar: 44 },
};

/**
 * Where a dragged row lands: the index whose midpoint the dragged row's centre has reached.
 * Reaching the first row's midpoint (or anything above it) places the row first, the last
 * row's midpoint (or below) places it last.
 */
export function dropIndex(mids, from, center) {
    let to = from;
    for (let i = from + 1; i < mids.length; i += 1) {
        if (center >= mids[i]) {
            to = i;
        }
    }
    for (let i = from - 1; i >= 0; i -= 1) {
        if (center <= mids[i]) {
            to = i;
        }
    }

    return to;
}

/** How far a row may be dragged: half a row past the first and last row, so both ends are reachable. */
export function clampDrag(dy, rects, from) {
    const self = rects[from];
    const min = rects[0].top - self.top - self.height / 2;
    const max = rects[rects.length - 1].bottom - self.bottom + self.height / 2;

    return Math.min(Math.max(dy, min), max);
}

export function registerCustomizerComponents(Alpine) {
    /*
     * Reorderable list (sections, menu items, benefits): drag a row by its handle with mouse, pen
     * or touch, or focus the handle and press ArrowUp / ArrowDown. The server action named in
     * data-sort-action receives (from, to); Livewire re-renders the list in its new order.
     */
    Alpine.data('agSortList', () => ({
        drag: null,

        init() {
            this.onDown = (event) => this.start(event);
            this.onKey = (event) => this.key(event);
            this.$root.addEventListener('pointerdown', this.onDown);
            this.$root.addEventListener('keydown', this.onKey);
        },

        destroy() {
            this.$root.removeEventListener('pointerdown', this.onDown);
            this.$root.removeEventListener('keydown', this.onKey);
        },

        items() {
            return [...this.$root.querySelectorAll('[data-sort-item]')];
        },

        start(event) {
            const handle = event.target.closest('[data-sort-handle]');
            if (!handle || event.button !== 0) {
                return;
            }
            // No text selection while dragging; the handle still takes focus for the arrow keys.
            event.preventDefault();
            handle.focus({ preventScroll: true });
            const items = this.items();
            const item = handle.closest('[data-sort-item]');
            const from = items.indexOf(item);
            if (from < 0) {
                return;
            }
            const rects = items.map((row) => row.getBoundingClientRect());
            const gap = rects.length > 1 ? Math.max(0, rects[1].top - rects[0].bottom) : 0;
            this.drag = { handle, item, items, rects, from, to: from, startY: event.clientY, step: rects[from].height + gap, pointer: event.pointerId };
            handle.setPointerCapture?.(event.pointerId);
            item.classList.add('is-dragging');
            this.$root.classList.add('is-sorting');
            this.onMove = (moveEvent) => this.move(moveEvent);
            this.onUp = () => this.end();
            handle.addEventListener('pointermove', this.onMove);
            handle.addEventListener('pointerup', this.onUp);
            handle.addEventListener('pointercancel', this.onUp);
        },

        move(event) {
            const drag = this.drag;
            if (!drag) {
                return;
            }
            const dy = clampDrag(event.clientY - drag.startY, drag.rects, drag.from);
            const mids = drag.rects.map((rect) => rect.top + rect.height / 2);
            drag.to = dropIndex(mids, drag.from, mids[drag.from] + dy);
            drag.item.style.transform = `translateY(${dy}px)`;
            drag.items.forEach((row, index) => {
                if (row === drag.item) {
                    return;
                }
                let shift = 0;
                if (drag.from < drag.to && index > drag.from && index <= drag.to) {
                    shift = -drag.step;
                } else if (drag.from > drag.to && index < drag.from && index >= drag.to) {
                    shift = drag.step;
                }
                row.style.transform = shift ? `translateY(${shift}px)` : '';
            });
        },

        end() {
            const drag = this.drag;
            if (!drag) {
                return;
            }
            drag.handle.removeEventListener('pointermove', this.onMove);
            drag.handle.removeEventListener('pointerup', this.onUp);
            drag.handle.removeEventListener('pointercancel', this.onUp);
            drag.items.forEach((row) => {
                row.style.transform = '';
            });
            drag.item.classList.remove('is-dragging');
            this.$root.classList.remove('is-sorting');
            this.drag = null;
            this.commit(drag.from, drag.to, drag.item);
        },

        key(event) {
            const handle = event.target.closest('[data-sort-handle]');
            if (!handle || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) {
                return;
            }
            event.preventDefault();
            const items = this.items();
            const item = handle.closest('[data-sort-item]');
            const from = items.indexOf(item);
            const to = from + (event.key === 'ArrowUp' ? -1 : 1);
            if (from < 0 || to < 0 || to >= items.length) {
                return;
            }
            this.commit(from, to, item, true);
        },

        async commit(from, to, item, refocus = false) {
            const action = this.$root.dataset.sortAction;
            if (from === to || !action) {
                return;
            }
            const label = item?.dataset.sortLabel || '';
            // A list inside a section passes that section first: moveListItem(section, from, to).
            const scope = this.$root.dataset.sortScope;
            await (scope !== undefined && scope !== '' ? this.$wire.call(action, Number(scope), from, to) : this.$wire.call(action, from, to));
            const status = this.$root.querySelector('[data-sort-status]');
            if (status) {
                status.textContent = (this.$root.dataset.sortMoved || '').replace(':name', label).replace(':position', String(to + 1));
            }
            if (refocus) {
                this.$nextTick(() => this.items()[to]?.querySelector('[data-sort-handle]')?.focus());
            }
        },
    }));

    // Menu item form in the customizer panel: the first field takes focus when it opens (autofocus is ignored after a morph).
    Alpine.data('agMenuItemForm', () => ({
        init() {
            // Opened from a label clicked in the preview: the merchant keeps typing there, so no focus jump.
            const preview = document.querySelector('.theme-editor__frame iframe');
            if (preview && document.activeElement === preview) {
                return;
            }
            this.$nextTick(() => this.$root.querySelector('[data-menu-focus]')?.focus({ preventScroll: true }));
        },
    }));

    Alpine.data('agCustomizer', () => ({
        loading: true,
        timers: {},
        // Narrow screens show either the settings or the preview, each at full height.
        pane: 'edit',

        showEdit() {
            this.pane = 'edit';
        },

        showPreview() {
            this.pane = 'preview';
            this.$nextTick(() => this.fit());
        },

        init() {
            this.frame = this.$refs.frame;
            this.handleMessage = (event) => this.receive(event);
            // One reload when several changes ask for it at once (a reorder also changes the layout).
            this.handleRefresh = () => this.debounce('refresh', () => this.reloadPreview(), 60);
            this.handleSelected = (event) => this.post({ type: 'select', index: event.detail?.index });
            this.handleFocus = (event) => this.post({ type: 'focus', target: event.detail?.target });
            window.addEventListener('navigation-preview-focus', this.handleFocus);
            window.addEventListener('message', this.handleMessage);
            window.addEventListener('customizer-preview-refresh', this.handleRefresh);
            window.addEventListener('customizer-section-selected', this.handleSelected);
            this.$root.addEventListener('input', (event) => this.relay(event));
            // A panel field with focus outlines its text in the preview.
            this.$root.addEventListener('focusin', (event) => {
                const path = event.target?.dataset?.preview;
                if (path) {
                    this.post({ type: 'highlight', path });
                }
            });
            this.$root.addEventListener('focusout', (event) => {
                if (event.target?.dataset?.preview) {
                    this.post({ type: 'highlight', path: null });
                }
            });
            // Livewire re-renders the panel after each request; the linked field keeps its highlight.
            this.unhookCommit = window.Livewire?.hook?.('commit', ({ succeed }) => {
                succeed(() => this.$nextTick(() => this.markLinked()));
            });
            this.frame?.addEventListener('load', () => {
                this.loading = false;
            });
            this.viewport = this.frame?.parentElement;
            this.device = this.$refs.device;
            this.stage = this.device?.parentElement;
            if (this.stage && 'ResizeObserver' in window) {
                this.resizer = new ResizeObserver(() => this.fit());
                this.resizer.observe(this.stage);
            }
            // The device buttons re-render the root's data-device; the device itself is left alone by Livewire.
            // The Store / Admin switch re-renders data-preview-url: the frame then loads that page.
            this.modeWatcher = new MutationObserver(() => {
                this.followPreviewUrl();
                this.fit();
            });
            // The device animates its size; measure again once it settled.
            this.device?.addEventListener('transitionend', (event) => {
                if (event.target === this.device) {
                    this.fit();
                }
            });
            this.modeWatcher.observe(this.$root, { attributes: true, attributeFilter: ['data-device', 'data-preview-url'] });
            this.previewUrl = this.$root.dataset.previewUrl;
            this.fit();
        },

        fit() {
            if (!this.frame || !this.viewport) {
                return;
            }
            const narrow = window.matchMedia('(max-width: 1100px)').matches;
            const mode = narrow ? 'fluid' : this.$root.dataset.device || 'desktop';
            if (this.device) {
                this.device.dataset.mode = mode;
            }
            const spec = DEVICE_SPECS[mode];
            if (spec && this.device && this.stage) {
                this.fitDevice(spec);

                return;
            }
            for (const element of [this.device, this.viewport]) {
                element?.style.removeProperty('width');
                element?.style.removeProperty('height');
            }
            this.device?.style.removeProperty('--s');
            const available = this.viewport.clientWidth;
            const height = this.viewport.clientHeight;
            // On a phone or tablet the preview shows the store at the screen's own width.
            const target = narrow
                ? Math.max(DEVICE_WIDTHS.mobile, available)
                : DEVICE_WIDTHS[this.$root.dataset.device] || DEVICE_WIDTHS.desktop;
            const scale = available > 0 && available < target ? available / target : 1;
            const width = scale < 1 ? target : available;
            this.frame.style.width = `${width}px`;
            this.frame.style.height = `${height / scale}px`;
            this.frame.style.transform = scale < 1 ? `scale(${scale})` : '';
        },

        // Like Safari on an iPhone: the status bar takes the colour of the top of the page.
        tintStatusbar() {
            const doc = this.frame?.contentDocument;
            if (!doc?.body || !this.device) {
                return;
            }
            let element = doc.elementFromPoint(Math.min(40, doc.documentElement.clientWidth / 2), 1);
            let color = 'rgb(255, 255, 255)';
            while (element) {
                const background = doc.defaultView.getComputedStyle(element).backgroundColor;
                const parts = background.match(/[\d.]+/g)?.map(Number) || [];
                if (parts.length >= 3 && (parts.length < 4 || parts[3] > 0.5)) {
                    color = background;
                    break;
                }
                element = element.parentElement;
            }
            const [r, g, b] = (color.match(/[\d.]+/g) || [255, 255, 255]).map(Number);
            const light = (0.299 * r + 0.587 * g + 0.114 * b) > 150;
            this.device.style.setProperty('--status-bg', color);
            this.device.style.setProperty('--status-fg', light ? '#0b0b0c' : '#ffffff');
        },

        fitDevice(spec) {
            const style = getComputedStyle(this.stage);
            const hint = this.stage.querySelector('.theme-editor__hint');
            const hintHeight = hint && hint.offsetParent ? hint.offsetHeight + (parseFloat(style.rowGap) || 0) : 0;
            const availableWidth = this.stage.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            const availableHeight = this.stage.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom) - hintHeight;
            const outerWidth = spec.width + spec.bezel * 2;
            const outerHeight = spec.height + spec.bezel * 2;
            const scale = Math.max(0.1, Math.min(1, availableWidth / outerWidth, availableHeight / outerHeight));
            const screenHeight = spec.height - spec.statusbar;

            this.device.style.setProperty('--s', String(scale));
            this.device.style.width = `${outerWidth * scale}px`;
            this.device.style.height = `${outerHeight * scale}px`;
            this.viewport.style.width = `${spec.width * scale}px`;
            this.viewport.style.height = `${screenHeight * scale}px`;
            this.frame.style.width = `${spec.width}px`;
            this.frame.style.height = `${screenHeight}px`;
            this.frame.style.transform = scale < 1 ? `scale(${scale})` : '';
        },

        destroy() {
            this.unhookCommit?.();
            this.resizer?.disconnect();
            this.modeWatcher?.disconnect();
            window.removeEventListener('message', this.handleMessage);
            window.removeEventListener('customizer-preview-refresh', this.handleRefresh);
            window.removeEventListener('customizer-section-selected', this.handleSelected);
            window.removeEventListener('navigation-preview-focus', this.handleFocus);
        },

        post(message) {
            this.frame?.contentWindow?.postMessage({ source: PANEL_SOURCE, ...message }, window.location.origin);
        },

        relay(event) {
            const path = event.target?.dataset?.preview;
            if (path) {
                this.post({ type: 'text', path, value: event.target.value });
            }
        },

        receive(event) {
            if (event.origin !== window.location.origin || event.source !== this.frame?.contentWindow || event.data?.source !== PREVIEW_SOURCE) {
                return;
            }
            const data = event.data;
            if (data.type === 'ready') {
                this.loading = false;
                this.tintStatusbar();
                const selected = this.$root.dataset.selectedSection;
                if (selected !== undefined && selected !== '') {
                    this.post({ type: 'select', index: Number(selected) });
                }
                if (this.$root.dataset.focus) {
                    this.post({ type: 'focus', target: this.$root.dataset.focus });
                }
            } else if ((data.type === 'input' || data.type === 'commit') && typeof data.path === 'string') {
                this.syncField(data.path, String(data.value ?? ''), data.type === 'commit');
            } else if (data.type === 'editing' && typeof data.path === 'string') {
                this.revealField(data.path);
            } else if (data.type === 'edited') {
                this.linkedPath = null;
                this.markLinked();
            } else if (data.type === 'area' && PREVIEW_AREAS.includes(data.area)) {
                // A link in the preview to the other area (Profile > Admin, View store) switches the preview instead.
                if (data.area !== this.$root.dataset.previewArea) {
                    this.$wire.call('setPreviewArea', data.area);
                }
            } else if (data.type === 'select' && Number.isInteger(data.index)) {
                if (!data.quiet && window.matchMedia('(max-width: 1100px)').matches) {
                    this.pane = 'edit';
                }
                if (String(data.index) !== this.$root.dataset.selectedSection) {
                    this.$wire.call('selectSection', data.index);
                }
            } else if (data.type === 'locale' && typeof data.locale === 'string') {
                // Only the customizer knows the languages it edits; the server ignores unknown ones.
                if (this.$root.querySelector('[data-locale-menu]')) {
                    this.$wire.call('switchLocale', data.locale);
                }
            } else if (data.type === 'missing') {
                // Text that was empty has no element yet: save the draft first, then reload.
                this.debounce('reload', async () => {
                    await this.$wire.$refresh();
                    this.reloadPreview();
                }, 500);
            }
        },

        field(path) {
            return [...this.$root.querySelectorAll('[data-preview]')].find((element) => element.dataset.preview === path) || null;
        },

        // Text focused in the preview: open the section or tab that edits it, then show its field.
        async revealField(path) {
            this.linkedPath = path;
            if (!this.field(path)) {
                await this.$wire.call('reveal', path);
                // A menu label opens its item in the menu editor, a child component that renders a moment later.
                for (let tries = 0; tries < 20 && !this.field(path) && this.linkedPath === path; tries++) {
                    await new Promise((resolve) => setTimeout(resolve, 100));
                }
            }
            // Phones and tablets keep the preview pane in view; the field is ready when Edit is opened.
            this.$nextTick(() => this.markLinked(!window.matchMedia('(max-width: 1100px)').matches));
        },

        // The panel field of the text being typed in the preview: highlighted, and scrolled into view once.
        markLinked(scroll = false) {
            this.$root.querySelectorAll('.is-preview-linked').forEach((element) => element.classList.remove('is-preview-linked'));
            const field = this.linkedPath ? this.field(this.linkedPath) : null;
            if (!field) {
                return;
            }
            const wrapper = field.closest('.ag-field') || field;
            wrapper.classList.add('is-preview-linked');
            if (scroll) {
                wrapper.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
            }
        },

        // Text typed in the preview: the panel field follows at once, the server after a pause (or on commit).
        syncField(path, value, commit = false) {
            const field = this.field(path);
            if (field && field.value !== value) {
                field.value = value;
            }
            if (this.linkedPath !== path) {
                this.linkedPath = path;
                this.markLinked(true);
            }
            const send = async () => {
                await this.$wire.call('updateInlineText', path, value);
                // An emptied text falls back to the theme or base text, which only a fresh render shows.
                if (commit && value.trim() === '') {
                    this.reloadPreview();
                }
            };
            if (commit) {
                clearTimeout(this.timers[path]);
                delete this.timers[path];
                send();
                return;
            }
            // Menu labels are stored and audited at once, so they wait for Enter or leaving the text.
            if (path.startsWith('menu.')) {
                return;
            }
            this.debounce(path, send, INLINE_TEXT_DELAY);
        },

        debounce(key, callback, wait) {
            clearTimeout(this.timers[key]);
            this.timers[key] = setTimeout(callback, wait);
        },

        followPreviewUrl() {
            const url = this.$root.dataset.previewUrl;
            if (!this.frame || !url || url === this.previewUrl) {
                return;
            }
            this.previewUrl = url;
            this.loading = true;
            this.frame.src = url;
        },

        reloadPreview() {
            if (!this.frame?.contentWindow) {
                return;
            }
            this.loading = true;
            try {
                this.frame.contentWindow.location.reload();
            } catch {
                this.frame.src = this.frame.src;
            }
        },
    }));
}
