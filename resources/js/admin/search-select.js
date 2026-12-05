/*
 * The order search select opens locally before Livewire loads its results.
 * The invoice search keeps its server-rendered panel and close model.
 *
 * Root element data attributes:
 *   data-field          Livewire picker field (for example customer)
 *   data-open           server-side picker state after a Livewire update
 *   data-close-method   Livewire method that closes a legacy panel
 *   data-close-model    Livewire property to clear instead (for example invoiceSearch)
 *   data-open-selector  selector inside a legacy panel while it is open
 */
export function registerSearchSelect(Alpine) {
    Alpine.data('agSearchSelect', () => ({
        open: false,
        root: null,
        init() {
            this.root = this.$el;
            if (this.root.dataset.field) {
                this.open = this.root.dataset.open === '1';
            }
            if (this.isOpen()) {
                this.focusSearch();
            }
        },
        focusSearch() {
            this.root.querySelector('.ag-search-select__panel input[type="search"]')?.focus();
        },
        isOpen() {
            return this.root.dataset.field
                ? this.open
                : this.root.querySelector(this.root.dataset.openSelector || '.ag-search-select__panel') !== null;
        },
        toggle() {
            if (this.open) {
                this.close();
                return;
            }
            this.open = true;
            this.$wire.call('openPicker', this.root.dataset.field).then(() => {
                if (this.open) requestAnimationFrame(() => this.focusSearch());
            });
            requestAnimationFrame(() => this.focusSearch());
        },
        choose() {
            this.open = false;
        },

        close() {
            if (!this.isOpen()) return;
            if (this.root.dataset.field) {
                this.open = false;
                this.$wire.call('closePicker');
                return;
            }
            const method = this.root.dataset.closeMethod;
            const model = this.root.dataset.closeModel;
            if (method) {
                this.$wire.call(method);
            } else if (model) {
                this.$wire.set(model, '');
            }
        },
    }));
}
