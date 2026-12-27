import { initHeader } from './modules/header.js';
import { initProtectedContacts } from './modules/contact-protection.js';
import { initLightboxAndGalleries } from './modules/lightbox.js';
import { initFlipbook } from './modules/flipbook.js';
import { initScrollytelling } from './modules/scrollytelling.js';
import { initEditorialAnimations } from './modules/animations.js';
import { initProjectFilters } from './modules/filters.js';

document.addEventListener('DOMContentLoaded', () => {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!prefersReducedMotion) {
        document.documentElement.classList.add('js-anim');
    }

    const { getHeaderHeight } = initHeader(prefersReducedMotion);
    initProtectedContacts();
    initLightboxAndGalleries();
    initFlipbook();
    initScrollytelling(getHeaderHeight);
    initEditorialAnimations(prefersReducedMotion);
    initProjectFilters(prefersReducedMotion);
});
