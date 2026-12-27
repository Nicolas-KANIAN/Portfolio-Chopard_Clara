export function initHeader(prefersReducedMotion) {
    const rootStyle = document.documentElement.style;
    const siteHeader = document.querySelector('.site-header');
    const navToggle = document.querySelector('[data-nav-toggle]');
    const navMenu = document.querySelector('[data-nav-menu]');

    const getHeaderHeight = () => {
        if (!siteHeader) return 84;
        return Math.round(siteHeader.getBoundingClientRect().height);
    };

    const syncGlobalHeaderHeight = () => {
        const h = getHeaderHeight();
        rootStyle.setProperty('--header-height', `${h}px`);
        return h;
    };

    const closeNav = (restoreFocus = false) => {
        if (!navToggle || !navMenu || !navMenu.classList.contains('is-open')) return;
        navMenu.classList.remove('is-open');
        navToggle.setAttribute('aria-expanded', 'false');
        if (restoreFocus) {
            navToggle.focus();
        }
    };

    if (navToggle && navMenu) {
        navToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = navMenu.classList.toggle('is-open');
            navToggle.setAttribute('aria-expanded', String(isOpen));
            if (isOpen) {
                const firstLink = navMenu.querySelector('a, button');
                firstLink?.focus();
            }
        });

        navMenu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => closeNav(false)));

        // Focus-trap clavier (Tab / Shift+Tab) + Escape lorsque le menu mobile est ouvert
        document.addEventListener('keydown', (e) => {
            if (!navMenu.classList.contains('is-open')) return;

            if (e.key === 'Escape') {
                e.preventDefault();
                closeNav(true);
                return;
            }

            if (e.key === 'Tab') {
                const focusables = [
                    navToggle,
                    ...Array.from(navMenu.querySelectorAll('a[href], button:not([disabled])')),
                ].filter((el) => el && el.offsetParent !== null);

                if (focusables.length === 0) return;
                const first = focusables[0];
                const last = focusables[focusables.length - 1];

                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });

        document.addEventListener('click', (e) => {
            if (navMenu.classList.contains('is-open') && siteHeader && !siteHeader.contains(e.target)) {
                closeNav(false);
            }
        });
    }

    if (siteHeader) {
        const updateHeaderScroll = () => {
            siteHeader.classList.toggle('is-scrolled', window.scrollY > 48);
        };
        const notifyHeaderResize = () => {
            syncGlobalHeaderHeight();
            window.dispatchEvent(new CustomEvent('portfolio:header-resize'));
        };
        window.addEventListener('scroll', updateHeaderScroll, { passive: true });
        updateHeaderScroll();
        if (typeof window.ResizeObserver === 'function') {
            new window.ResizeObserver(notifyHeaderResize).observe(siteHeader);
        } else {
            window.addEventListener('resize', notifyHeaderResize);
        }
        syncGlobalHeaderHeight();
    }

    // Barre de progression de lecture sur les fiches études de cas
    const readingBar = document.querySelector('[data-reading-progress] .reading-progress__bar');
    if (readingBar) {
        let readingRaf = false;
        const updateReading = () => {
            readingRaf = false;
            const max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
            const ratio = Math.min(1, Math.max(0, window.scrollY / max));
            readingBar.style.transform = `scaleX(${ratio.toFixed(4)})`;
        };
        const scheduleReading = () => {
            if (readingRaf) return;
            readingRaf = true;
            window.requestAnimationFrame(updateReading);
        };
        window.addEventListener('scroll', scheduleReading, { passive: true });
        window.addEventListener('resize', scheduleReading);
        updateReading();
    }

    // Bouton « Retour en haut ↑ »
    document.querySelectorAll('[data-back-to-top]').forEach((btn) => {
        btn.addEventListener('click', () => {
            window.scrollTo({
                top: 0,
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
            });
        });
    });

    return { siteHeader, getHeaderHeight };
}
