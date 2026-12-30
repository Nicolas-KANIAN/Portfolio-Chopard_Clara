import { initHeader } from './modules/header.js';
import { initProtectedContacts } from './modules/contact-protection.js';
import { initLightboxAndGalleries } from './modules/lightbox.js';
import { initFlipbook } from './modules/flipbook.js';
import { initScrollytelling } from './modules/scrollytelling.js';
import { initEditorialAnimations } from './modules/animations.js';
import { initProjectFilters } from './modules/filters.js';
import { initContactForm } from './modules/contact-form.js';

function bootstrapPortfolio() {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
        || document.body.classList.contains('motion-static');
    if (!prefersReducedMotion) {
        document.documentElement.classList.add('js-anim');
    }

    let getHeaderHeight = () => 84;
    try {
        const header = initHeader(prefersReducedMotion);
        if (header && typeof header.getHeaderHeight === 'function') {
            getHeaderHeight = header.getHeaderHeight;
        }
    } catch {
        // Ne bloque jamais les autres modules
    }

    const tasks = [
        () => initProtectedContacts(),
        () => initLightboxAndGalleries(),
        () => initFlipbook(),
        () => initScrollytelling(getHeaderHeight),
        () => initEditorialAnimations(prefersReducedMotion),
        () => initProjectFilters(prefersReducedMotion),
        () => initContactForm(prefersReducedMotion),
    ];

    tasks.forEach((task) => {
        try {
            task();
        } catch {
            // Isolation par module : une erreur ne bloque pas le reste de la page
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrapPortfolio, { once: true });
} else {
    bootstrapPortfolio();
}
