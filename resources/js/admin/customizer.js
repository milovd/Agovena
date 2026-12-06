/*
 * Theme customizer: links the settings panel to the same-origin preview frame.
 * Text typed in the panel appears in the frame immediately; text typed in the frame is sent
 * back to the panel. Layout, color and toggle changes reload the frame after Livewire saved
 * the draft, keeping the scroll position.
 */
const PREVIEW_SOURCE = 'agovena-preview';
// The store is laid out at these widths and scaled down to fit the stage, like a real screen.
const DEVICE_WIDTHS = { desktop: 1280, tablet: 820, mobile: 390 };
const PANEL_SOURCE = 'agovena-customizer';

export function registerCustomizerComponents(Alpine) {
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
            if (this.viewport && 'ResizeObserver' in window) {
                this.resizer = new ResizeObserver(() => this.fit());
                this.resizer.observe(this.viewport);
            }
            this.fit();
        },

        fit() {
            if (!this.frame || !this.viewport) {
                return;
            }
            const available = this.viewport.clientWidth;
            const height = this.viewport.clientHeight;
            // On a phone or tablet the preview shows the store at the screen's own width.
            const narrow = window.matchMedia('(max-width: 1100px)').matches;
            const target = narrow
                ? Math.max(DEVICE_WIDTHS.mobile, available)
                : DEVICE_WIDTHS[this.$root.dataset.device] || DEVICE_WIDTHS.desktop;
            const scale = available > 0 && available < target ? available / target : 1;
            const width = scale < 1 ? target : available;
            this.frame.style.width = `${width}px`;
            this.frame.style.height = `${height / scale}px`;
            this.frame.style.transform = scale < 1 ? `scale(${scale})` : '';
        },

        destroy() {
            this.resizer?.disconnect();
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
                const selected = this.$root.dataset.selectedSection;
                if (selected !== undefined && selected !== '') {
                    this.post({ type: 'select', index: Number(selected) });
                }
                if (this.$root.dataset.focus) {
                    this.post({ type: 'focus', target: this.$root.dataset.focus });
                }
            } else if (data.type === 'input' && typeof data.path === 'string') {
                this.syncField(data.path, String(data.value ?? ''));
            } else if (data.type === 'select' && Number.isInteger(data.index)) {
                if (!data.quiet && window.matchMedia('(max-width: 1100px)').matches) {
                    this.pane = 'edit';
                }
                if (String(data.index) !== this.$root.dataset.selectedSection) {
                    this.$wire.call('selectSection', data.index);
                }
            } else if (data.type === 'locale' && typeof data.locale === 'string') {
                // Only the customizer knows the languages it edits; the server ignores unknown ones.
                if (this.$root.querySelector('[data-locale-select]')) {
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

        syncField(path, value) {
            const field = [...this.$root.querySelectorAll('[data-preview]')].find((element) => element.dataset.preview === path);
            if (field && field.value !== value) {
                field.value = value;
            }
            this.debounce(path, () => this.$wire.set(path, value), 350);
        },

        debounce(key, callback, wait) {
            clearTimeout(this.timers[key]);
            this.timers[key] = setTimeout(callback, wait);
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
