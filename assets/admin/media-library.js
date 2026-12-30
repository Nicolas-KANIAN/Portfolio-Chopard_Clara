export function initMediaLibrary() {
    const modal = document.querySelector('[data-media-modal]');
    const modalGrid = modal?.querySelector('[data-media-modal-grid]');
    const modalSearch = modal?.querySelector('[data-media-modal-search]');
    const modalUpload = modal?.querySelector('[data-media-modal-upload]');
    const modalStatus = modal?.querySelector('[data-media-modal-status]');
    const mediaListUrl = document.body.getAttribute('data-media-list-url') || '';
    const mediaUploadUrl = document.body.getAttribute('data-media-upload-url') || '';
    const mediaCsrf = document.body.getAttribute('data-media-csrf') || '';

    let onMediaSelected = null;
    let cachedMediaItems = [];

    const renderMediaGrid = (query = '') => {
        if (!modalGrid) return;
        const q = query.trim().toLowerCase();
        modalGrid.textContent = '';

        const filtered = cachedMediaItems.filter((item) => {
            if (q === '') return true;
            return item.name.toLowerCase().includes(q) || item.folder.toLowerCase().includes(q);
        });

        if (filtered.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'admin-empty';
            empty.textContent = 'Aucune image trouvée.';
            modalGrid.appendChild(empty);
            return;
        }

        filtered.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'admin-media-picker-item';

            const img = document.createElement('img');
            img.src = item.url;
            img.alt = item.name;
            img.loading = 'lazy';

            const label = document.createElement('span');
            label.textContent = item.name;

            btn.appendChild(img);
            btn.appendChild(label);
            btn.addEventListener('click', () => {
                if (typeof onMediaSelected === 'function') {
                    onMediaSelected(item);
                }
                closeMediaModal();
            });
            modalGrid.appendChild(btn);
        });
    };

    const loadMediaItems = async () => {
        if (!mediaListUrl || !modalStatus) return;
        modalStatus.textContent = 'Chargement de la médiathèque…';
        try {
            const res = await fetch(mediaListUrl, { credentials: 'same-origin' });
            const data = await res.json();
            cachedMediaItems = Array.isArray(data.items) ? data.items : [];
            modalStatus.textContent = '';
            renderMediaGrid(modalSearch?.value || '');
        } catch {
            modalStatus.textContent = 'Impossible de charger les images.';
        }
    };

    const openMediaModal = (callback) => {
        if (!modal) return;
        onMediaSelected = callback;
        modal.hidden = false;
        loadMediaItems();
    };

    const closeMediaModal = () => {
        if (!modal) return;
        modal.hidden = true;
        onMediaSelected = null;
    };

    // Exposition contrôlée pour block-builder.js
    window.__portfolioOpenMediaModal = openMediaModal;

    modal?.querySelectorAll('[data-media-modal-close]').forEach((el) => {
        el.addEventListener('click', closeMediaModal);
    });

    modalSearch?.addEventListener('input', () => renderMediaGrid(modalSearch.value));

    modalUpload?.addEventListener('change', async () => {
        if (!modalUpload.files || modalUpload.files.length === 0 || !mediaUploadUrl) return;
        const formData = new FormData();
        formData.append('_csrf_token', mediaCsrf);
        formData.append('folder', 'projects');
        Array.from(modalUpload.files).forEach((f) => formData.append('files[]', f));

        if (modalStatus) modalStatus.textContent = 'Envoi en cours…';
        try {
            const res = await fetch(mediaUploadUrl, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            });
            const data = await res.json();
            if (Array.isArray(data.errors) && data.errors.length > 0 && modalStatus) {
                modalStatus.textContent = data.errors.join(' ');
            } else if (modalStatus) {
                modalStatus.textContent = 'Image(s) ajoutée(s).';
            }
            modalUpload.value = '';
            await loadMediaItems();
        } catch {
            if (modalStatus) modalStatus.textContent = 'Erreur pendant l’envoi.';
        }
    });

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-open-media-picker]');
        if (!trigger) return;
        const targetId = trigger.getAttribute('data-open-media-picker');
        const input = targetId ? document.getElementById(targetId) : null;
        const wrapper = trigger.closest('[data-media-field]');
        const preview = wrapper?.querySelector('[data-media-target-preview]');
        openMediaModal((item) => {
            if (preview && item.url) {
                preview.src = item.url;
                preview.hidden = false;
            }
            if (input) {
                if (item.url) {
                    input.setAttribute('data-resolved-url', item.url);
                }
                input.value = item.path;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    });

    // Page /admin/medias : filtres instantanés + inspecteur latéral droit
    const mediaCards = Array.from(document.querySelectorAll('[data-media-card]'));
    if (mediaCards.length === 0) return;

    const inspectorEmpty = document.querySelector('[data-inspector-empty]');
    const inspectorBody = document.querySelector('[data-inspector-body]');
    const inspImg = document.querySelector('[data-insp-img]');
    const inspName = document.querySelector('[data-insp-name]');
    const inspDims = document.querySelector('[data-insp-dims]');
    const inspSize = document.querySelector('[data-insp-size]');
    const inspFolder = document.querySelector('[data-insp-folder]');
    const inspPath = document.querySelector('[data-insp-path]');
    const inspCopy = document.querySelector('[data-insp-copy]');
    const inspUsagesWrap = document.querySelector('[data-insp-usages-wrap]');
    const inspUsagesList = document.querySelector('[data-insp-usages]');
    const inspDeleteForm = document.querySelector('[data-insp-delete-form]');
    const inspDeleteInput = document.querySelector('[data-insp-delete-path]');
    const inspOpenLink = document.querySelector('[data-insp-open]');
    const drawerOpenBtn = document.querySelector('[data-preview-drawer-open]');

    const selectCard = (card) => {
        mediaCards.forEach((c) => c.classList.toggle('is-selected', c === card));
        if (!inspectorBody) return;
        if (inspectorEmpty) inspectorEmpty.hidden = true;
        inspectorBody.hidden = false;

        const name = card.getAttribute('data-name') || '';
        const url = card.getAttribute('data-url') || '';
        const path = card.getAttribute('data-path') || '';
        const dims = `${card.getAttribute('data-width') || '?'} × ${card.getAttribute('data-height') || '?'} px`;
        const size = `${card.getAttribute('data-size') || '0'} Ko`;
        const folder = card.getAttribute('data-folder') || '';
        const deletable = card.getAttribute('data-deletable') === '1';
        let usages = [];
        try {
            usages = JSON.parse(card.getAttribute('data-usages') || '[]');
        } catch {
            usages = [];
        }

        if (inspImg) {
            inspImg.src = url;
            inspImg.alt = name;
        }
        if (inspName) inspName.textContent = name;
        if (inspDims) inspDims.textContent = dims;
        if (inspSize) inspSize.textContent = size;
        if (inspFolder) inspFolder.textContent = folder;
        if (inspPath) inspPath.value = path;
        if (inspOpenLink) inspOpenLink.href = url;

        if (inspUsagesWrap && inspUsagesList) {
            inspUsagesList.textContent = '';
            if (usages.length > 0) {
                usages.forEach((u) => {
                    const li = document.createElement('li');
                    li.textContent = u;
                    inspUsagesList.appendChild(li);
                });
                inspUsagesWrap.hidden = false;
            } else {
                inspUsagesWrap.hidden = true;
            }
        }

        if (inspDeleteForm && inspDeleteInput) {
            inspDeleteForm.hidden = !deletable;
            inspDeleteInput.value = path;
            inspDeleteForm.setAttribute(
                'data-confirm',
                usages.length > 0
                    ? `Attention : cette image est utilisée (${usages.join(', ')}). Confirmer la suppression ?`
                    : `Supprimer définitivement « ${name} » ?`
            );
        }
    };

    mediaCards.forEach((card) => {
        card.addEventListener('click', () => {
            selectCard(card);
            if (window.innerWidth < 1280) {
                drawerOpenBtn?.click();
            }
        });
    });

    inspCopy?.addEventListener('click', async () => {
        const value = inspPath?.value || '';
        if (!value) return;
        try {
            await navigator.clipboard.writeText(value);
            inspCopy.textContent = 'Copié';
            window.setTimeout(() => { inspCopy.textContent = 'Copier'; }, 1600);
        } catch {
            inspPath?.select();
        }
    });

    // Filtre instantané par onglet (Tout / Mes imports / Images d'origine)
    let activeScope = document.querySelector('[data-media-scope-tab].is-active')?.getAttribute('data-media-scope-tab') || 'all';
    const searchInput = document.querySelector('[data-media-search-input]');
    const emptyState = document.querySelector('[data-media-empty]');

    const applyMediaFilter = () => {
        const q = (searchInput?.value || '').trim().toLowerCase();
        let visibleCount = 0;
        mediaCards.forEach((card) => {
            const scope = card.getAttribute('data-scope') || 'site';
            const text = (card.getAttribute('data-filter-text') || '').toLowerCase();
            const matchScope = activeScope === 'all' || scope === activeScope;
            const matchText = q === '' || text.includes(q);
            const isVisible = matchScope && matchText;
            card.hidden = !isVisible;
            if (isVisible) visibleCount += 1;
        });
        if (emptyState) {
            emptyState.hidden = visibleCount > 0;
        }
    };

    document.querySelectorAll('[data-media-scope-tab]').forEach((tab) => {
        tab.addEventListener('click', (event) => {
            event.preventDefault();
            activeScope = tab.getAttribute('data-media-scope-tab') || 'all';
            document.querySelectorAll('[data-media-scope-tab]').forEach((t) => t.classList.toggle('is-active', t === tab));
            applyMediaFilter();
        });
    });

    searchInput?.addEventListener('input', applyMediaFilter);
    selectCard(mediaCards[0]);
}
