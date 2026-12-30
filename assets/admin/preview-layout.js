import { syncModalBodyScrollLock, trapFocusInModal } from './controls.js';

const PREVIEW_COLLAPSED_KEY = 'studio_admin_preview_collapsed';
const PREVIEW_SPLIT_KEY = 'studio_admin_split_percent';
const DESKTOP_VIRTUAL_WIDTH = 1280;

export function initPreviewLayout({
    split,
    panel,
    toggleBtn,
    closeDrawerBtn,
    backdrop,
    iframe,
    viewport,
}) {
    const labelOpen = toggleBtn?.getAttribute('data-label-open') || 'Afficher l’aperçu';
    const labelClose = toggleBtn?.getAttribute('data-label-close') || 'Masquer l’aperçu';
    let lastDrawerTrigger = null;

    const syncToggleButtonUI = (isVisible) => {
        if (!toggleBtn) return;
        toggleBtn.setAttribute('aria-pressed', isVisible ? 'true' : 'false');
        toggleBtn.setAttribute('aria-expanded', isVisible ? 'true' : 'false');
        toggleBtn.textContent = isVisible ? labelClose : labelOpen;
    };

    const syncDrawerA11y = (open) => {
        if (!panel) return;
        if (window.innerWidth < 1280) {
            panel.inert = !open;
            panel.setAttribute('aria-hidden', open ? 'false' : 'true');
        } else {
            panel.inert = false;
            panel.removeAttribute('aria-hidden');
        }
    };

    const toggleDrawerMobile = (open, restoreFocus = true) => {
        if (!panel) return;
        const wasOpen = panel.classList.contains('is-open');
        if (open && !wasOpen) {
            lastDrawerTrigger = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        }
        panel.classList.toggle('is-open', open);
        backdrop?.classList.toggle('is-open', open);
        syncDrawerA11y(open);
        syncToggleButtonUI(open);
        syncModalBodyScrollLock();
        if (open && !wasOpen) {
            window.requestAnimationFrame(() => {
                (closeDrawerBtn || panel.querySelector('button, a, [tabindex="0"]'))?.focus?.({ preventScroll: true });
            });
        } else if (!open && wasOpen && restoreFocus && lastDrawerTrigger) {
            lastDrawerTrigger.focus({ preventScroll: true });
            lastDrawerTrigger = null;
        }
    };

    // État initial desktop (replié/déplié mémorisé) vs mobile/tablette (tiroir fermé par défaut)
    if (split && panel) {
        if (window.innerWidth >= 1280) {
            const savedCollapsed = localStorage.getItem(PREVIEW_COLLAPSED_KEY) === '1';
            split.classList.toggle('is-preview-collapsed', savedCollapsed);
            syncDrawerA11y(true);
            syncToggleButtonUI(!savedCollapsed);
        } else {
            syncDrawerA11y(panel.classList.contains('is-open'));
            syncToggleButtonUI(panel.classList.contains('is-open'));
        }
    }

    // Ouverture explicite depuis d'autres modules (sans bascule aveugle)
    window.addEventListener('studio:open-drawer', () => {
        if (window.innerWidth < 1280) {
            toggleDrawerMobile(true);
        } else if (split?.classList.contains('is-preview-collapsed')) {
            split.classList.remove('is-preview-collapsed');
            syncToggleButtonUI(true);
        }
    });

    // Aperçu 100 % adaptatif :
    // - Desktop (>= 1280px) : préserve un rendu desktop fluide à 1280px virtuels mis à l'échelle du panneau droit (0 px de vide)
    // - Tablette / Mobile (< 1280px) : largeur naturelle 100 %, échelle 1
    const applyViewportScale = () => {
        if (!viewport || !iframe) return;
        if (viewport.classList.contains('studio-preview__viewport--pdf')) return;
        const containerWidth = viewport.clientWidth;
        const containerHeight = viewport.clientHeight;
        if (containerWidth <= 0 || containerHeight <= 0) return;

        const isDesktop = window.innerWidth >= 1280;
        if (isDesktop && containerWidth < DESKTOP_VIRTUAL_WIDTH) {
            const scale = containerWidth / DESKTOP_VIRTUAL_WIDTH;
            viewport.classList.add('is-adaptive-scaled');
            iframe.style.width = `${DESKTOP_VIRTUAL_WIDTH}px`;
            iframe.style.height = `${Math.ceil(containerHeight / scale)}px`;
            iframe.style.transform = `scale(${scale.toFixed(6)})`;
            iframe.style.transformOrigin = 'top left';
        } else {
            viewport.classList.remove('is-adaptive-scaled');
            iframe.style.width = isDesktop ? `${containerWidth}px` : '100%';
            iframe.style.height = '100%';
            iframe.style.transform = 'none';
            iframe.style.transformOrigin = 'top left';
        }
    };

    if (viewport && iframe && typeof ResizeObserver !== 'undefined') {
        const ro = new ResizeObserver(applyViewportScale);
        ro.observe(viewport);
    }

    window.addEventListener('resize', () => {
        applyViewportScale();
        if (split && panel) {
            if (window.innerWidth >= 1280) {
                if (panel.classList.contains('is-open')) {
                    panel.classList.remove('is-open');
                    backdrop?.classList.remove('is-open');
                }
                syncDrawerA11y(true);
                syncModalBodyScrollLock();
                syncToggleButtonUI(!split.classList.contains('is-preview-collapsed'));
            } else {
                const isOpen = panel.classList.contains('is-open');
                syncDrawerA11y(isOpen);
                syncToggleButtonUI(isOpen);
            }
        }
    });

    window.addEventListener('studio:layout-change', () => {
        window.requestAnimationFrame(applyViewportScale);
        window.setTimeout(applyViewportScale, 200);
    });

    toggleBtn?.addEventListener('click', () => {
        if (window.innerWidth >= 1280 && split && panel) {
            const collapsed = split.classList.toggle('is-preview-collapsed');
            syncToggleButtonUI(!collapsed);
            try {
                localStorage.setItem(PREVIEW_COLLAPSED_KEY, collapsed ? '1' : '0');
            } catch {
                // Ignore storage errors
            }
            if (!collapsed) {
                window.requestAnimationFrame(applyViewportScale);
            }
        } else {
            const currentlyOpen = panel?.classList.contains('is-open');
            toggleDrawerMobile(!currentlyOpen);
            if (!currentlyOpen) {
                window.requestAnimationFrame(applyViewportScale);
            }
        }
    });

    closeDrawerBtn?.addEventListener('click', () => toggleDrawerMobile(false));
    backdrop?.addEventListener('click', () => toggleDrawerMobile(false));

    document.addEventListener('keydown', (event) => {
        if (!panel || window.innerWidth >= 1280 || !panel.classList.contains('is-open')) return;
        const modalOpen = Boolean(document.querySelector('[data-media-modal]:not([hidden]), [data-studio-confirm-modal]:not([hidden])'));
        if (modalOpen) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            toggleDrawerMobile(false, true);
            return;
        }
        trapFocusInModal(panel, event);
    });

    // Séparateur central redimensionnable (desktop >= 1280px)
    const resizer = split?.querySelector('[data-split-resizer]');
    if (split && resizer) {
        const savedPct = Number(localStorage.getItem(PREVIEW_SPLIT_KEY));
        if (!Number.isNaN(savedPct) && savedPct >= 34 && savedPct <= 72) {
            split.style.setProperty('--split-left', `${savedPct}%`);
        }

        let isDragging = false;
        resizer.addEventListener('pointerdown', (event) => {
            if (window.innerWidth < 1280 || split.classList.contains('is-preview-collapsed')) return;
            isDragging = true;
            resizer.classList.add('is-dragging');
            resizer.setPointerCapture(event.pointerId);
            split.classList.add('is-resizing');
        });
        resizer.addEventListener('pointermove', (event) => {
            if (!isDragging) return;
            const rect = split.getBoundingClientRect();
            if (rect.width <= 0) return;
            const pct = Math.min(72, Math.max(34, ((event.clientX - rect.left) / rect.width) * 100));
            split.style.setProperty('--split-left', `${pct.toFixed(1)}%`);
            applyViewportScale();
        });
        const stopDrag = () => {
            if (!isDragging) return;
            isDragging = false;
            resizer.classList.remove('is-dragging');
            split.classList.remove('is-resizing');
            const current = parseFloat(split.style.getPropertyValue('--split-left'));
            if (!Number.isNaN(current)) {
                try {
                    localStorage.setItem(PREVIEW_SPLIT_KEY, String(current.toFixed(1)));
                } catch {
                    // Ignore storage errors
                }
            }
            applyViewportScale();
        };
        resizer.addEventListener('pointerup', stopDrag);
        resizer.addEventListener('pointercancel', stopDrag);
    }

    return { applyViewportScale, toggleDrawerMobile, syncToggleButtonUI };
}
