/*
 * Alpine for pages that render no Livewire component that needs the Livewire script. Livewire
 * ships Alpine inside its own script, so a page loads either that script or this bundle, never
 * both (App\Agovena\Theme\LivewireScripts decides). Keep the build (CSP), version and plugins
 * equal to the Alpine inside Livewire: tests/Feature/Themes/LivewireOnDemandTest.php checks
 * version and plugins.
 */
import Alpine from '@alpinejs/csp';
import anchor from '@alpinejs/anchor';
import collapse from '@alpinejs/collapse';
import focus from '@alpinejs/focus';
import intersect from '@alpinejs/intersect';
import mask from '@alpinejs/mask';
import morph from '@alpinejs/morph';
import persist from '@alpinejs/persist';
import resize from '@alpinejs/resize';
import sort from '@alpinejs/sort';

// A Theme layout that still prints Livewire next to this bundle keeps Livewire's Alpine.
if (!window.Alpine) {
    window.Alpine = Alpine;
    [anchor, collapse, focus, intersect, mask, morph, persist, resize, sort].forEach((plugin) => Alpine.plugin(plugin));

    // Same moment Livewire starts Alpine, so every module script has registered its
    // alpine:init listeners first.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => Alpine.start(), { once: true });
    } else {
        Alpine.start();
    }
}
