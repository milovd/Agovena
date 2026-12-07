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

export function registerCustomizerComponents(Alpine) {
    // Menu item form in the customizer panel: the first field takes focus when it opens (autofocus is ignored after a morph).
    Alpine.data('agMenuItemForm', () => ({
        init() {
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
            this.handleRefresh = () => this.reloadPreview();
            this.handleSelected = (event) => this.post({ type: 'select', index: event.detail?.index });
            this.handleFocus = (event) => this.post({ type: 'focus', target: event.detail?.target });
            window.addEventListener('navigation-preview-focus', this.handleFocus);
            window.addEventListener('message', this.handleMessage);
            window.addEventListener('customizer-preview-refresh', this.handleRefresh);
            window.addEventListener('customizer-section-selected', this.handleSelected);
            this.$root.addEventListener('input', (event) => this.relay(event));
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

        // Text typed in the preview: the panel field follows at once, the server after a pause (or on commit).
        syncField(path, value, commit = false) {
            const field = [...this.$root.querySelectorAll('[data-preview]')].find((element) => element.dataset.preview === path);
            if (field && field.value !== value) {
                field.value = value;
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
