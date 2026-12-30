export function initProjectFilters(prefersReducedMotion) {
    const filterBar = document.querySelector('[data-filter-bar]');
    const recipesStack = document.querySelector('[data-recipes-stack]');
    const statusEl = document.querySelector('[data-filter-status]');
    if (!filterBar || !recipesStack) return;

    const filterLinks = Array.from(filterBar.querySelectorAll('[data-filter-key]'));
    const cards = Array.from(recipesStack.querySelectorAll('.recipe-row[data-project-category]'));
    const total = cards.length;

    const syncCardLightbox = (card, visible) => {
        card.querySelectorAll('a[data-gallery], a[data-orig-gallery]').forEach((anchor) => {
            if (!anchor.dataset.origGallery && anchor.getAttribute('data-gallery')) {
                anchor.dataset.origGallery = anchor.getAttribute('data-gallery') || '';
            }
            if (visible) {
                anchor.classList.add('glightbox');
                if (anchor.dataset.origGallery) {
                    anchor.setAttribute('data-gallery', anchor.dataset.origGallery);
                }
            } else {
                anchor.classList.remove('glightbox');
                anchor.removeAttribute('data-gallery');
            }
        });
    };

    let initialHidden = false;
    cards.forEach((card) => {
        const isVisible = !card.hidden && !card.classList.contains('is-filtered-out');
        syncCardLightbox(card, isVisible);
        if (!isVisible) initialHidden = true;
    });
    if (initialHidden) {
        window.dispatchEvent(new Event('portfolio:refresh-lightbox'));
    }

    filterLinks.forEach((link) => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            const key = link.dataset.filterKey || 'tous';

            filterLinks.forEach((btn) => {
                const active = btn === link;
                btn.classList.toggle('is-active', active);
                if (active) {
                    btn.setAttribute('aria-current', 'true');
                } else {
                    btn.removeAttribute('aria-current');
                }
            });

            let visIdx = 0;
            cards.forEach((card) => {
                const matches = key === 'tous' || card.dataset.projectCategory === key;
                card.classList.remove('is-filtering-in');
                if (matches) {
                    visIdx += 1;
                    card.hidden = false;
                    card.removeAttribute('aria-hidden');
                    card.classList.remove('is-filtered-out');
                    card.classList.toggle('recipe-row--reverse', visIdx % 2 === 0);
                    card.classList.add('is-inview');
                    syncCardLightbox(card, true);
                    if (!prefersReducedMotion) {
                        void card.offsetWidth;
                        card.classList.add('is-filtering-in');
                    }
                } else {
                    card.hidden = true;
                    card.setAttribute('aria-hidden', 'true');
                    card.classList.add('is-filtered-out');
                    syncCardLightbox(card, false);
                }
            });

            window.dispatchEvent(new Event('portfolio:refresh-lightbox'));

            if (statusEl) {
                const label = visIdx <= 1
                    ? `${visIdx} réalisation affichée sur ${total}.`
                    : `${visIdx} réalisations affichées sur ${total}.`;
                statusEl.textContent = label;
            }

            if (window.history && typeof window.history.replaceState === 'function') {
                window.history.replaceState(null, '', link.href);
            }
        });
    });
}
