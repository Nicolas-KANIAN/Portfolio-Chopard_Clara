import { handleAdminFetchResponse, showAdminToast } from './controls.js';

export function initReorderLists() {
    document.querySelectorAll('[data-reorder-list]').forEach((list) => {
        const endpoint = list.getAttribute('data-reorder-url') || '';
        const csrfToken = list.getAttribute('data-reorder-csrf') || '';
        const section = list.getAttribute('data-reorder-section') || '';
        if (!endpoint || !csrfToken) return;

        let dragged = null;
        let orderBefore = '';

        const getCurrentOrderKey = () => Array.from(list.querySelectorAll('[data-reorder-id]'))
            .map((el) => el.getAttribute('data-reorder-id') || '')
            .join(',');

        const updateArrows = () => {
            const rows = Array.from(list.querySelectorAll('[data-reorder-id]'));
            rows.forEach((row, idx) => {
                const upBtn = row.querySelector('form[action*="/deplacer/up"] button');
                const downBtn = row.querySelector('form[action*="/deplacer/down"] button');
                if (upBtn) upBtn.disabled = idx === 0;
                if (downBtn) downBtn.disabled = idx === rows.length - 1;
            });
        };

        const persistOrder = async () => {
            const ids = Array.from(list.querySelectorAll('[data-reorder-id]')).map(
                (el) => Number(el.getAttribute('data-reorder-id'))
            ).filter((n) => !Number.isNaN(n) && n > 0);

            const body = { _csrf_token: csrfToken, ids };
            if (section) body.section = section;

            try {
                const res = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify(body),
                });
                const checked = await handleAdminFetchResponse(res);
                if (checked.sessionExpired) return;
                if (!res.ok || !checked.data?.ok) throw new Error('HTTP error');
                updateArrows();
                showAdminToast('Ordre enregistré avec succès.');
                if (typeof window.__portfolioRefreshPreview === 'function') {
                    window.__portfolioRefreshPreview();
                }
            } catch {
                showAdminToast('Impossible de sauvegarder le nouvel ordre.', 'error');
            }
        };

        list.querySelectorAll('[data-reorder-id]').forEach((row) => {
            const handle = row.querySelector('[data-drag-handle]');
            if (handle) {
                handle.addEventListener('pointerdown', () => {
                    row.draggable = true;
                });
                handle.addEventListener('pointerup', () => {
                    row.draggable = false;
                });
            }

            row.addEventListener('dragstart', (event) => {
                if (!row.draggable) {
                    event.preventDefault();
                    return;
                }
                dragged = row;
                orderBefore = getCurrentOrderKey();
                row.classList.add('is-dragging');
                event.dataTransfer.effectAllowed = 'move';
            });

            row.addEventListener('dragend', () => {
                row.draggable = false;
                row.classList.remove('is-dragging');
                list.querySelectorAll('.is-drop-target').forEach((el) => el.classList.remove('is-drop-target'));
                if (dragged) {
                    const orderAfter = getCurrentOrderKey();
                    dragged = null;
                    if (orderAfter !== orderBefore) {
                        persistOrder();
                    }
                }
            });

            row.addEventListener('dragover', (event) => {
                if (!dragged || dragged === row) return;
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
                list.querySelectorAll('.is-drop-target').forEach((el) => el.classList.remove('is-drop-target'));
                row.classList.add('is-drop-target');

                const rect = row.getBoundingClientRect();
                const after = event.clientY > rect.top + rect.height / 2;
                if (after) {
                    row.after(dragged);
                } else {
                    row.before(dragged);
                }
            });

            row.addEventListener('drop', (event) => {
                if (!dragged) return;
                event.preventDefault();
                row.classList.remove('is-drop-target');
            });
        });
    });
}
