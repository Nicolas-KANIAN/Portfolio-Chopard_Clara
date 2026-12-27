document.addEventListener('DOMContentLoaded', () => {
    const bar = document.querySelector('[data-edit-mode-bar]');
    const pinsBtn = document.querySelector('[data-edit-pins-toggle]');
    const collapseBtn = document.querySelector('[data-edit-bar-collapse]');
    if (!bar) return;

    const PINS_KEY = 'clara_edit_pins_enabled';
    const COLLAPSE_KEY = 'clara_edit_bar_collapsed';

    // Injection propre des boutons « Modifier » sur chaque section marquée data-edit-href
    const returnUrl = window.location.pathname + window.location.search;
    document.querySelectorAll('[data-edit-href]').forEach((section) => {
        const href = section.getAttribute('data-edit-href');
        if (!href) return;
        const label = section.getAttribute('data-edit-label') || 'Modifier';
        const sep = href.includes('?') ? '&' : '?';

        const link = document.createElement('a');
        link.className = 'edit-pin-btn';
        link.href = `${href}${sep}retour=${encodeURIComponent(returnUrl)}`;
        link.setAttribute('aria-label', `${label} dans l’administration`);
        link.textContent = `✎ ${label}`;
        section.appendChild(link);
    });

    const applyPins = (enabled) => {
        document.body.classList.toggle('is-edit-pins-active', enabled);
        if (pinsBtn) {
            pinsBtn.classList.toggle('is-active', enabled);
            pinsBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        }
    };

    const applyCollapse = (collapsed) => {
        bar.classList.toggle('is-collapsed', collapsed);
        if (collapseBtn) {
            collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            collapseBtn.textContent = collapsed ? 'Éditer' : '×';
            collapseBtn.setAttribute('aria-label', collapsed ? 'Déplier la barre Mode édition' : 'Replier la barre Mode édition');
        }
    };

    try {
        applyPins(window.sessionStorage.getItem(PINS_KEY) === '1');
        applyCollapse(window.sessionStorage.getItem(COLLAPSE_KEY) === '1');
    } catch {
        applyPins(false);
        applyCollapse(false);
    }

    pinsBtn?.addEventListener('click', () => {
        const next = !document.body.classList.contains('is-edit-pins-active');
        applyPins(next);
        try {
            window.sessionStorage.setItem(PINS_KEY, next ? '1' : '0');
        } catch {
            // sessionStorage indisponible
        }
    });

    collapseBtn?.addEventListener('click', () => {
        const next = !bar.classList.contains('is-collapsed');
        applyCollapse(next);
        try {
            window.sessionStorage.setItem(COLLAPSE_KEY, next ? '1' : '0');
        } catch {
            // sessionStorage indisponible
        }
    });
});
