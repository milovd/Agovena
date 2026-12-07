/*
 * Customizer colours in the Admin chrome. The server resolves them (ThemeConfig::customizedColorVariables)
 * and prints them in <style id="ag-admin-theme-colors">; after a save the customizer sends the same map,
 * so the page hosting it repaints without a reload. No colour maths here.
 */
const STYLE_ID = 'ag-admin-theme-colors';
const VARIABLE = /^--theme-custom-(light|dark)-[a-z]+(-[a-z]+)*$/;
const HEX = /^#[0-9a-f]{6}$/i;

export function applyAdminThemeColors(variables) {
    const declarations = Object.entries(variables && typeof variables === 'object' ? variables : {})
        .filter(([name, value]) => VARIABLE.test(name) && typeof value === 'string' && HEX.test(value))
        .map(([name, value]) => `${name}: ${value};`);
    let style = document.getElementById(STYLE_ID);
    // Back to the shipped colours: the theme tokens fall back on their own once the overrides are gone.
    if (declarations.length === 0) {
        style?.remove();
        return;
    }
    if (!style) {
        style = document.createElement('style');
        style.id = STYLE_ID;
        document.head.append(style);
    }
    style.textContent = `:root { ${declarations.join(' ')} }`;
}

export function listenForSavedThemeColors() {
    window.addEventListener('agovena-theme-colors-saved', (event) => applyAdminThemeColors(event.detail?.variables));
}
