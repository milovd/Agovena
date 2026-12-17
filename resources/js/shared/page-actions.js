/**
 * Page actions that used to be inline event handlers (onclick="window.print()",
 * onchange="this.form.submit()"). The Content-Security-Policy allows scripts by nonce only,
 * and an on* attribute cannot carry one, so markup declares the action with a data attribute
 * and this module binds it once, on the document, so Livewire-navigated pages need nothing more.
 *
 *   <button type="button" data-ag-print>Print</button>
 *   <select name="sort" data-ag-autosubmit>...</select>
 */
const bound = new WeakSet();

export function initPageActions(root = document, view = window) {
    if (bound.has(root)) {
        return;
    }
    bound.add(root);

    root.addEventListener('click', (event) => {
        if (event.target?.closest?.('[data-ag-print]')) {
            view.print();
        }
    });

    root.addEventListener('change', (event) => {
        const field = event.target?.closest?.('[data-ag-autosubmit]');
        const form = field?.form;
        if (!form) {
            return;
        }

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    });
}
