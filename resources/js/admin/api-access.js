/*
 * API token access picker: a Read or Write click shows at once instead of after the Livewire
 * round trip. Clicks are collected and sent as the wanted level per resource
 * (ApiTokens::setResourceLevels), so fast clicks are never lost or merged. The server maps the
 * levels to abilities, ignores what the user cannot grant and its render is the final state.
 * Only the visible rules live here: Write includes Read, clearing Read clears Write, and
 * section headers follow their rows.
 */
const CHECK = '.ag-access-check';
const ENABLED = `${CHECK}:not([aria-disabled="true"])`;

function isOn(button) {
    return button?.getAttribute('aria-checked') === 'true';
}

function set(button, on) {
    button?.setAttribute('aria-checked', on ? 'true' : 'false');
}

function cell(row, column) {
    return row.querySelector(`.ag-access-grid__cell[data-column="${column}"] ${ENABLED}`);
}

function toggleRow(row, column) {
    const read = cell(row, 'read');
    const write = cell(row, 'write');
    if (column === 'write') {
        const on = !isOn(write);
        set(write, on);
        if (on) {
            set(read, true);
        }
        return;
    }
    const on = !isOn(read);
    set(read, on);
    if (!on) {
        set(write, false);
    }
}

function rowsOf(group) {
    return [...group.querySelectorAll('.ag-access-row')];
}

function toggleHeader(group, column, header) {
    const clear = isOn(header);
    for (const row of rowsOf(group)) {
        const target = cell(row, column);
        if (!target) {
            continue;
        }
        if (clear !== isOn(target)) {
            continue;
        }
        toggleRow(row, column);
    }
}

export function syncHeaders(group) {
    for (const header of group.querySelectorAll(`.ag-access-group__header ${ENABLED}`)) {
        const column = header.dataset.column;
        const states = rowsOf(group)
            .map((row) => cell(row, column))
            .filter(Boolean)
            .map((button) => button.getAttribute('aria-checked'));
        if (states.length === 0) {
            continue;
        }
        const all = states.every((state) => state === 'true');
        const none = states.every((state) => state === 'false');
        header.setAttribute('aria-checked', all ? 'true' : (none ? 'false' : 'mixed'));
    }
}

export function levelOf(row) {
    if (isOn(cell(row, 'write'))) {
        return 'write';
    }

    return isOn(cell(row, 'read')) ? 'read' : 'none';
}

function showLevel(row, level) {
    set(cell(row, 'read'), level !== 'none');
    set(cell(row, 'write'), level === 'write');
}

/** Toggles the clicked checkbox and returns the wanted level of every row it changed. */
export function applyOptimisticToggle(button) {
    if (!button || button.getAttribute('aria-disabled') === 'true') {
        return null;
    }
    const group = button.closest('.ag-access-group');
    const column = button.dataset.column;
    if (!group || (column !== 'read' && column !== 'write')) {
        return null;
    }
    const row = button.closest('.ag-access-row');
    const rows = row ? [row] : rowsOf(group);
    const before = rows.map((item) => [item, item.getAttribute('data-level') === 'custom' ? null : levelOf(item)]);
    if (row) {
        toggleRow(row, column);
    } else {
        toggleHeader(group, column, button);
    }
    syncHeaders(group);

    const changed = {};
    for (const [item, level] of before) {
        const now = levelOf(item);
        if (now !== level && item.dataset.resource) {
            changed[item.dataset.resource] = now;
        }
    }

    return changed;
}

export function initApiAccessPicker(root = document, delay = 150) {
    let pending = {};
    let timer = null;
    let host = null;

    const reapply = () => {
        for (const [resource, level] of Object.entries(pending)) {
            const row = host?.querySelector(`.ag-access-row[data-resource="${CSS.escape(resource)}"]`);
            if (row) {
                showLevel(row, level);
                syncHeaders(row.closest('.ag-access-group'));
            }
        }
    };

    const flush = async () => {
        timer = null;
        const component = host?.getAttribute('wire:id');
        const wire = component ? window.Livewire?.find(component) : null;
        const batch = pending;
        pending = {};
        if (!wire || Object.keys(batch).length === 0) {
            return;
        }
        try {
            await wire.call('setResourceLevels', batch);
        } finally {
            // Our own response re-rendered the rows; keep clicks made while it was in flight.
            reapply();
        }
    };

    root.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest(CHECK) : null;
        if (!button || !button.closest('.ag-access')) {
            return;
        }
        const changed = applyOptimisticToggle(button);
        if (!changed) {
            return;
        }
        host = button.closest('[wire\\:id]');
        Object.assign(pending, changed);
        clearTimeout(timer);
        timer = setTimeout(flush, delay);
    });
}
