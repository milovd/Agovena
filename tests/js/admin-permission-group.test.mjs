import assert from 'node:assert/strict';
import { test } from 'node:test';
import { registerPermissionGroup } from '../../resources/js/admin/permission-group.js';

function mount(selected, abilities = ['products.view', 'products.create', 'products.update']) {
    let factory;
    registerPermissionGroup({ data: (_name, value) => { factory = value; } });
    const state = { selectedPermissions: [...selected] };
    const calls = [];
    const component = factory();
    component.$el = {
        dataset: {
            groupModel: 'selectedPermissions',
            groupAbilities: JSON.stringify(abilities),
            groupSelectLabel: 'Select all',
            groupClearLabel: 'Clear',
            groupCountLabel: '__SELECTED__ of __TOTAL__',
        },
    };
    component.$wire = {
        get: (name) => state[name],
        set: (name, value, live) => { calls.push({ name, value, live }); state[name] = value; },
    };
    component.init();

    return { component, state, calls };
}

test('select all adds the group abilities and keeps the selection of other groups', () => {
    const { component, state, calls } = mount(['orders.view', 'products.view']);

    assert.equal(component.ariaChecked, 'mixed');
    assert.equal(component.toggleLabel, 'Select all');
    assert.equal(component.countLabel, '1 of 3');
    component.toggleAll();

    assert.deepEqual([...state.selectedPermissions].sort(), ['orders.view', 'products.create', 'products.update', 'products.view']);
    assert.equal(calls[0].live, false, 'the selection travels with the save, not with a request');
    assert.equal(component.ariaChecked, 'true');
    assert.equal(component.toggleLabel, 'Clear');
});

test('clearing a full group removes only that group', () => {
    const { component, state } = mount(['orders.view', 'products.view', 'products.create', 'products.update']);

    component.toggleAll();

    assert.deepEqual(state.selectedPermissions, ['orders.view']);
    assert.equal(component.ariaChecked, 'false');
    assert.equal(component.countLabel, '0 of 3');
});

test('an unreadable model value counts as nothing selected', () => {
    const { component } = mount([]);
    component.$wire.get = () => null;

    assert.equal(component.selectedCount, 0);
    assert.equal(component.ariaChecked, 'false');
});
