export function initMessagesInbox() {
    const items = Array.from(document.querySelectorAll('[data-inbox-item]'));
    const panes = Array.from(document.querySelectorAll('[data-inbox-detail]'));
    const emptyEl = document.querySelector('[data-inbox-empty]');
    const detailEmptyEl = document.querySelector('[data-inbox-detail-empty]');
    const filterBtns = Array.from(document.querySelectorAll('[data-inbox-filter]'));
    if (items.length === 0 || panes.length === 0) return;

    const showMessage = (id, openDrawer = false) => {
        items.forEach((item) => {
            const active = item.getAttribute('data-inbox-item') === id;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-selected', active ? 'true' : 'false');
            item.setAttribute('tabindex', active ? '0' : '-1');
        });
        panes.forEach((pane) => {
            pane.hidden = pane.getAttribute('data-inbox-detail') !== id;
        });
        if (openDrawer && window.innerWidth < 1280) {
            window.dispatchEvent(new Event('studio:open-drawer'));
        }
    };

    const getVisibleItems = () => items.filter((item) => !item.hidden);

    items.forEach((item) => {
        item.addEventListener('click', () => {
            showMessage(item.getAttribute('data-inbox-item') || '', true);
        });
        item.addEventListener('keydown', (event) => {
            const visible = getVisibleItems();
            const currentIdx = visible.indexOf(item);
            if (currentIdx === -1 || visible.length === 0) return;

            let nextIdx = -1;
            if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
                nextIdx = (currentIdx + 1) % visible.length;
            } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
                nextIdx = (currentIdx - 1 + visible.length) % visible.length;
            } else if (event.key === 'Home') {
                nextIdx = 0;
            } else if (event.key === 'End') {
                nextIdx = visible.length - 1;
            }

            if (nextIdx >= 0) {
                event.preventDefault();
                const target = visible[nextIdx];
                showMessage(target.getAttribute('data-inbox-item') || '', false);
                target.focus({ preventScroll: true });
            }
        });
    });

    filterBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.getAttribute('data-inbox-filter') || 'all';
            filterBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
            const visible = [];
            items.forEach((item) => {
                const isUnread = item.getAttribute('data-inbox-unread') === '1';
                const show = mode === 'all' || isUnread;
                item.hidden = !show;
                if (show) visible.push(item);
            });
            if (emptyEl) emptyEl.hidden = visible.length > 0;
            if (detailEmptyEl) detailEmptyEl.hidden = visible.length > 0;
            if (visible.length === 0) {
                panes.forEach((pane) => { pane.hidden = true; });
            } else {
                const active = visible.find((i) => i.classList.contains('is-active')) || visible[0];
                showMessage(active.getAttribute('data-inbox-item') || '', false);
            }
        });
    });

    document.querySelectorAll('[data-copy-email]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const email = btn.getAttribute('data-copy-email') || '';
            if (!email) return;
            try {
                await navigator.clipboard.writeText(email);
                const prev = btn.textContent;
                btn.textContent = 'Copié ✓';
                window.setTimeout(() => { btn.textContent = prev || 'Copier l’e-mail'; }, 1800);
            } catch {
                btn.textContent = email;
            }
        });
    });

    const requestedId = new URLSearchParams(window.location.search).get('id');
    const matched = requestedId && items.find((item) => item.getAttribute('data-inbox-item') === requestedId);
    showMessage((matched || items[0]).getAttribute('data-inbox-item') || '', false);
}
