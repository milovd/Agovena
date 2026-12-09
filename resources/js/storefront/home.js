/** Homepage sections (theme::sections.*). */
export function registerHomeComponents(Alpine) {
    // The Default Theme hero no longer uses this (its entrance is pure CSS, so the LCP cover does not wait for
    // JavaScript). Kept for themes copied from the older hero markup, whose CSS still waits for `is-ready`.
    Alpine.data('storefrontHero', () => ({
        init() {
            requestAnimationFrame(() => {
                this.$root.classList.add('is-ready');
            });
        },
    }));
}
