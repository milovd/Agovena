/*
 * Invoice design page, laid out like the theme customizer: a settings panel with tabs beside a
 * dotted stage that shows the preview as an A4 sheet, scaled so the whole page fits.
 * The Admin runs the Alpine CSP build, so the frame is read here instead of through directives on it,
 * and Livewire morphs the frame's srcdoc on every change, so the old page stays until the new one paints.
 * Picking a template or colour marks the card at once; the server round trip only updates the sheet.
 */
const A4_WIDTH = 794;
const A4_HEIGHT = 1123;
const PANEL_TABS = ['template', 'color', 'details', 'content'];

export function registerInvoiceComponents(Alpine) {
    Alpine.data('agInvoiceDesign', () => ({
        // Narrow screens show either the settings or the preview, each at full height.
        pane: 'edit',
        tab: PANEL_TABS[0],
        errors: '',
        observer: null,
        // Desktop: the editor fills the screen below whatever sits above it (notices included).
        editorHeight: null,

        init() {
            this.handleResize = () => this.measureHeight();
            window.addEventListener('resize', this.handleResize);
            this.$nextTick(() => this.measureHeight());
            const form = this.$root.querySelector('form');
            if (form && 'MutationObserver' in window) {
                this.observer = new MutationObserver(() => this.revealErrors());
                this.observer.observe(form, { childList: true, subtree: true });
            }
        },

        destroy() {
            this.observer?.disconnect();
            window.removeEventListener('resize', this.handleResize);
        },

        get editorStyle() {
            return this.editorHeight ? { '--editor-height': this.editorHeight + 'px' } : {};
        },

        measureHeight() {
            if (!window.matchMedia('(min-width: 1101px)').matches) {
                this.editorHeight = null;

                return;
            }
            const top = this.$root.getBoundingClientRect().top + window.scrollY;
            const main = this.$root.closest('main');
            const bottom = main ? parseFloat(window.getComputedStyle(main).paddingBottom) || 0 : 0;
            this.editorHeight = Math.floor(window.innerHeight - top - bottom);
        },

        // Template and colour cards: selected on click, before Livewire answers.
        pick(event) {
            const card = event?.currentTarget;
            const group = card?.closest('[role="radiogroup"]');
            if (!group) {
                return;
            }
            group.querySelectorAll('[role="radio"]').forEach((option) => {
                const selected = option === card;
                option.setAttribute('aria-checked', selected ? 'true' : 'false');
                option.classList.toggle('is-selected', selected && option.classList.contains('invoice-design__template'));
                option.classList.toggle('is-active', selected && option.classList.contains('theme-editor__look'));
            });
        },

        showEdit() {
            this.pane = 'edit';
        },

        showPreview() {
            this.pane = 'preview';
        },

        // The stage bar sits outside the preview component; the preview listens on the window.
        enlargePreview() {
            window.dispatchEvent(new CustomEvent('invoice-preview-enlarge'));
        },

        selectTab(event) {
            const tab = event?.currentTarget?.dataset?.tab;
            if (PANEL_TABS.includes(tab)) {
                this.tab = tab;
                if (this.$refs.scroll) {
                    this.$refs.scroll.scrollTop = 0;
                }
            }
        },

        // A validation error on a hidden tab would go unnoticed: open the first tab that has a new one.
        revealErrors() {
            const sections = [...this.$root.querySelectorAll('[data-section]')]
                .filter((section) => section.querySelector('.ag-field__error'))
                .map((section) => section.dataset.section);
            const signature = sections.join(',');
            if (signature === this.errors) {
                return;
            }
            this.errors = signature;
            if (sections.length > 0 && !sections.includes(this.tab)) {
                this.tab = sections[0];
                this.pane = 'edit';
            }
        },
    }));

    Alpine.data('agInvoicePreview', () => ({
        scale: 1,
        height: A4_HEIGHT,
        observer: null,
        // Enlarged: the sheet floats centred over the Admin at the largest size the window allows.
        enlarged: false,

        init() {
            this.observer = new ResizeObserver(() => this.fit());
            this.observer.observe(this.$el);
            this.handleResize = () => this.fit();
            window.addEventListener('resize', this.handleResize);
            // Load does not bubble; capture it so a replaced frame is measured too.
            this.$el.addEventListener('load', () => this.measure(), true);
            this.fit();
            this.measure();
        },

        destroy() {
            this.observer?.disconnect();
            window.removeEventListener('resize', this.handleResize);
            this.shrink();
        },

        enlarge() {
            this.enlarged = true;
            document.documentElement.classList.add('is-invoice-enlarged');
            this.$nextTick(() => this.fit());
        },

        shrink() {
            if (!this.enlarged) {
                return;
            }
            this.enlarged = false;
            document.documentElement.classList.remove('is-invoice-enlarged');
            this.$nextTick(() => this.fit());
        },

        get paperStyle() {
            return {
                width: Math.floor(A4_WIDTH * this.scale) + 'px',
                height: Math.ceil(this.height * this.scale) + 'px',
                '--sheet-scale': String(this.scale),
                '--sheet-height': this.height + 'px',
            };
        },

        frame() {
            return this.$el.querySelector('iframe');
        },

        // The whole A4 page fits the stage; a longer document continues below and the stage scrolls.
        fit() {
            const style = window.getComputedStyle(this.$el);
            const width = this.$el.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            const height = this.$el.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
            if (width <= 0 || height <= 0) {
                return;
            }
            const byWidth = width / A4_WIDTH;
            // On a phone the page uses the full width; the sheet would be unreadably small otherwise.
            // Enlarged, the canvas covers the window, so the sheet grows to the window height.
            const byHeight = width < 560 ? byWidth : height / A4_HEIGHT;
            this.scale = Math.max(0.2, Math.min(this.enlarged ? 1.5 : 1, byWidth, byHeight));
        },

        measure() {
            const doc = this.frame()?.contentDocument;
            if (doc?.documentElement) {
                this.height = Math.max(A4_HEIGHT, doc.documentElement.scrollHeight);
            }
        },
    }));
}
