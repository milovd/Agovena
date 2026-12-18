/*
 * Storefront entry (loaded by the theme layouts via @vite). Alpine components
 * live per domain under ./storefront/; this file only wires them up.
 */
import { registerAccountComponents } from './storefront/account.js';
import { initAuthHelpers } from './storefront/auth.js';
import { registerCartComponents } from './storefront/cart.js';
import { registerCheckoutComponents } from './storefront/checkout.js';
import { registerChromeComponents } from './storefront/chrome.js';
import { initCookieConsent } from './storefront/consent.js';
import { initMediaSkeletons } from './storefront/media-skeleton.js';
import { registerHeaderComponents } from './storefront/header.js';
import { registerHomeComponents } from './storefront/home.js';
import { registerOptionSliderComponents } from './storefront/option-slider.js';
import { registerProductComponents } from './storefront/product.js';
import { initThemePreview } from './storefront/theme-preview.js';
import { initPageActions } from './shared/page-actions.js';
import { initOtpInputs } from './shared/otp-input.js';
import { initPasswordChecklists } from './shared/password-checklist.js';

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    registerHomeComponents(Alpine);
    registerChromeComponents(Alpine);
    registerHeaderComponents(Alpine);
    registerProductComponents(Alpine);
    registerOptionSliderComponents(Alpine);
    registerCartComponents(Alpine);
    registerCheckoutComponents(Alpine);
    registerAccountComponents(Alpine);
});

initCookieConsent();
initMediaSkeletons();
initPasswordChecklists();
initOtpInputs();
initAuthHelpers();
initPageActions();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initThemePreview, { once: true });
} else {
    initThemePreview();
}
