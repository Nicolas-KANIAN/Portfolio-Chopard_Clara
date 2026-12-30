export function initHeader(prefersReducedMotion) {
    const rootStyle = document.documentElement.style;
    const siteHeader = document.querySelector('.site-header');
    const navToggle = document.querySelector('[data-nav-toggle]');
    const navToggleLabel = document.querySelector('[data-nav-toggle-label]');
    const navMenu = document.querySelector('[data-nav-menu]');
    const brandMark = siteHeader?.querySelector('.site-brand-mark');
    const mobileMedia = typeof window.matchMedia === 'function' ? window.matchMedia('(max-width: 980px)') : null;

    const getHeaderHeight = () => {
        if (!siteHeader) return 64;
        return Math.round(siteHeader.getBoundingClientRect().height);
    };

    const syncGlobalHeaderHeight = () => {
        const h = getHeaderHeight();
        rootStyle.setProperty('--header-height', `${h}px`);
        return h;
    };

    const setMenuInertState = (isOpen) => {
        if (!navMenu) return;
        const isMobile = mobileMedia ? mobileMedia.matches : window.innerWidth <= 980;
        if (!isMobile) {
            navMenu.inert = false;
            navMenu.removeAttribute('aria-hidden');
            if (brandMark) {
                brandMark.inert = false;
                brandMark.removeAttribute('aria-hidden');
            }
            return;
        }
        navMenu.inert = !isOpen;
        navMenu.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        if (brandMark) {
            brandMark.inert = isOpen;
            if (isOpen) {
                brandMark.setAttribute('aria-hidden', 'true');
            } else {
                brandMark.removeAttribute('aria-hidden');
            }
        }
    };

    const syncToggleUi = (isOpen) => {
        if (!navToggle) return;
        navToggle.setAttribute('aria-expanded', String(isOpen));
        navToggle.setAttribute('aria-label', isOpen ? 'Fermer le menu de navigation' : 'Ouvrir le menu de navigation');
        if (navToggleLabel) {
            navToggleLabel.textContent = isOpen ? 'Fermer' : 'Menu';
        }
    };

    const closeNav = (restoreFocus = false) => {
        if (!navToggle || !navMenu) return;
        const wasOpen = navMenu.classList.contains('is-open');
        navMenu.classList.remove('is-open');
        siteHeader?.classList.remove('is-nav-open');
        document.body.classList.remove('is-nav-open');
        syncToggleUi(false);
        setMenuInertState(false);
        if (wasOpen && restoreFocus) {
            navToggle.focus();
        }
    };

    const openNav = (openedByKeyboard = false) => {
        if (!navToggle || !navMenu) return;
        syncGlobalHeaderHeight();
        navMenu.classList.add('is-open');
        siteHeader?.classList.add('is-nav-open');
        document.body.classList.add('is-nav-open');
        syncToggleUi(true);
        setMenuInertState(true);
        if (openedByKeyboard) {
            const firstLink = navMenu.querySelector('a, button');
            firstLink?.focus({ preventScroll: true });
        }
    };

    if (navToggle && navMenu) {
        setMenuInertState(false);

        navToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const openedByKeyboard = e.detail === 0;
            if (navMenu.classList.contains('is-open')) {
                closeNav(false);
            } else {
                openNav(openedByKeyboard);
            }
        });

        navMenu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => closeNav(false)));

        const handleViewportChange = () => {
            const isMobile = mobileMedia ? mobileMedia.matches : window.innerWidth <= 980;
            if (!isMobile) {
                closeNav(false);
            } else {
                setMenuInertState(navMenu.classList.contains('is-open'));
            }
        };

        if (mobileMedia) {
            if (typeof mobileMedia.addEventListener === 'function') {
                mobileMedia.addEventListener('change', handleViewportChange);
            } else if (typeof mobileMedia.addListener === 'function') {
                mobileMedia.addListener(handleViewportChange);
            }
        } else {
            window.addEventListener('resize', handleViewportChange);
        }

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
            if (!navMenu.classList.contains('is-open')) return;
            if (e.target === navMenu || (siteHeader && !siteHeader.contains(e.target))) {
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
