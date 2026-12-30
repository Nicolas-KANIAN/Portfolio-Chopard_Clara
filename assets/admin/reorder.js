import { handleAdminFetchResponse, showAdminToast } from './controls.js';

export function initReorderLists() {
    document.querySelectorAll('[data-reorder-list]').forEach((list) => {
        const endpoint = list.getAttribute('data-reorder-url') || '';
        const csrfToken = list.getAttribute('data-reorder-csrf') || '';
        const section = list.getAttribute('data-reorder-section') || '';
        if (!endpoint || !csrfToken) return;

        let dragged = null;
        let orderBefore = '';
        let snapshotBefore = [];

        const getRows = () => Array.from(list.querySelectorAll('[data-reorder-id]'));

        const getCurrentOrderKey = () => getRows()
            .map((el) => el.getAttribute('data-reorder-id') || '')
            .join(',');

        const restoreOrder = (snapshot) => {
            if (!Array.isArray(snapshot) || snapshot.length === 0) return;
            snapshot.forEach((row) => {
                list.appendChild(row);
            });
            updateArrows();
        };

        const updateArrows = () => {
            const rows = getRows();
            rows.forEach((row, idx) => {
                const upBtn = row.querySelector('form[action*="/deplacer/up"] button, [data-reorder-move="up"]');
                const downBtn = row.querySelector('form[action*="/deplacer/down"] button, [data-reorder-move="down"]');
                if (upBtn) upBtn.disabled = idx === 0;
                if (downBtn) downBtn.disabled = idx === rows.length - 1;
            });
        };

        const persistOrder = async (previousRows) => {
            const ids = getRows().map(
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
                if (checked.sessionExpired) {
                    restoreOrder(previousRows);
                    return;
                }
                if (!res.ok || !checked.data?.ok) throw new Error('HTTP error');
                updateArrows();
                showAdminToast('Ordre enregistré avec succès.');
                if (typeof window.__portfolioRefreshPreview === 'function') {
                    window.__portfolioRefreshPreview();
                }
            } catch {
                restoreOrder(previousRows);
                showAdminToast('Impossible de sauvegarder le nouvel ordre. L’ordre initial a été restauré.', 'error');
            }
        };

        updateArrows();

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

            row.querySelectorAll('[data-reorder-move]').forEach((moveBtn) => {
                moveBtn.addEventListener('click', () => {
                    const dir = moveBtn.getAttribute('data-reorder-move');
                    const rows = getRows();
                    const idx = rows.indexOf(row);
                    if (idx === -1) return;
                    const previousRows = rows.slice();
                    if (dir === 'up' && idx > 0) {
                        rows[idx - 1].before(row);
                        updateArrows();
                        moveBtn.focus({ preventScroll: true });
                        persistOrder(previousRows);
                    } else if (dir === 'down' && idx < rows.length - 1) {
                        rows[idx + 1].after(row);
                        updateArrows();
                        moveBtn.focus({ preventScroll: true });
                        persistOrder(previousRows);
                    }
                });
            });

            row.addEventListener('dragstart', (event) => {
                if (!row.draggable) {
                    event.preventDefault();
                    return;
                }
                dragged = row;
                snapshotBefore = getRows();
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
                    const prev = snapshotBefore.slice();
                    dragged = null;
                    snapshotBefore = [];
                    if (orderAfter !== orderBefore) {
                        persistOrder(prev);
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
