/**
 * File input label state shared by the Admin (x-ag.file-upload) and
 * storefront (x-store.file-upload) upload components. Presentation stays
 * in each component; only this behaviour is common.
 */
export function fileUploadState() {
    return {
        fileLabel: '',
        stopWatching: null,
        init() {
            // Livewire empties the file input after a request that resets the property;
            // that sets no change event, so the label follows the input after each commit.
            const livewire = window.Livewire;
            if (!livewire || typeof livewire.hook !== 'function') return;
            this.stopWatching = livewire.hook('commit', ({ succeed }) => {
                succeed(() => this.$nextTick(() => this.syncLabel()));
            });
        },
        destroy() {
            if (typeof this.stopWatching === 'function') this.stopWatching();
            this.stopWatching = null;
        },
        syncLabel() {
            const input = this.$root.querySelector('input[type="file"]');
            if (input && input.files && input.files.length === 0) this.fileLabel = '';
        },
        onChange(event) {
            const input = event.target;
            if (!(input instanceof HTMLInputElement) || input.type !== 'file') return;
            const files = input.files;
            if (!files || files.length === 0) {
                this.fileLabel = '';
                return;
            }
            this.fileLabel = files.length === 1
                ? files[0].name
                : this.$root.dataset.filesSelectedLabel.replace(':count', String(files.length));
        },
    };
}
