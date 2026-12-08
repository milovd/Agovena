/*
 * Select all for one permission group of the role form. The checkboxes bind with deferred
 * `wire:model`, so the toggle only changes the client state of the Livewire property and the
 * selection travels with Save. The server still validates every ability against what the actor
 * may grant.
 *
 * Root element data attributes:
 *   data-group-model       Livewire property that holds the selected abilities
 *   data-group-abilities   JSON list of the abilities in this group
 *   data-group-select-label / data-group-clear-label   labels of the toggle
 *   data-group-select-aria / data-group-clear-aria      accessible names of the toggle
 *   data-group-count-label translated "__SELECTED__ of __TOTAL__" text
 */
export function registerPermissionGroup(Alpine) {
    Alpine.data('agPermissionGroup', () => ({
        groupRoot: null,

        init() {
            this.groupRoot = this.$el;
        },

        get groupData() {
            return this.groupRoot ? this.groupRoot.dataset : {};
        },

        get modelName() {
            return this.groupData.groupModel || '';
        },

        get abilities() {
            try {
                const list = JSON.parse(this.groupData.groupAbilities || '[]');

                return Array.isArray(list) ? list.map(String) : [];
            } catch {
                return [];
            }
        },

        get selection() {
            const value = this.modelName ? this.$wire.get(this.modelName) : [];

            return Array.isArray(value) ? value.map(String) : [];
        },

        get selectedCount() {
            const selection = this.selection;

            return this.abilities.filter((ability) => selection.includes(ability)).length;
        },

        get allSelected() {
            return this.abilities.length > 0 && this.selectedCount === this.abilities.length;
        },

        get ariaChecked() {
            if (this.allSelected) return 'true';

            return this.selectedCount > 0 ? 'mixed' : 'false';
        },

        get toggleLabel() {
            return this.allSelected ? this.groupData.groupClearLabel : this.groupData.groupSelectLabel;
        },

        get toggleAria() {
            return this.allSelected ? this.groupData.groupClearAria : this.groupData.groupSelectAria;
        },

        get countLabel() {
            return (this.groupData.groupCountLabel || '')
                .replace('__SELECTED__', String(this.selectedCount))
                .replace('__TOTAL__', String(this.abilities.length));
        },

        toggleAll() {
            if (!this.modelName) return;
            const group = this.abilities;
            const others = this.selection.filter((ability) => !group.includes(ability));
            this.$wire.set(this.modelName, this.allSelected ? others : [...others, ...group], false);
        },
    }));
}
