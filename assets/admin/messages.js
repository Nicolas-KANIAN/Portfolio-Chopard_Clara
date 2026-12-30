export function initMessagesInbox() {
    const items = Array.from(document.querySelectorAll('[data-inbox-item]'));
    const panes = Array.from(document.querySelectorAll('[data-inbox-detail]'));
    if (items.length === 0 || panes.length === 0) return;

    const showMessage = (id, openDrawer = false) => {
        items.forEach((item) => {
            const active = item.getAttribute('data-inbox-item') === id;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        panes.forEach((pane) => {
            pane.hidden = pane.getAttribute('data-inbox-detail') !== id;
        });
        if (openDrawer && window.innerWidth < 1280) {
            window.dispatchEvent(new Event('studio:open-drawer'));
        }
    };

    items.forEach((item) => {
        item.addEventListener('click', () => {
            showMessage(item.getAttribute('data-inbox-item') || '', true);
        });
    });

    const requestedId = new URLSearchParams(window.location.search).get('id');
    const matched = requestedId && items.find((item) => item.getAttribute('data-inbox-item') === requestedId);
    showMessage((matched || items[0]).getAttribute('data-inbox-item') || '', false);
}
