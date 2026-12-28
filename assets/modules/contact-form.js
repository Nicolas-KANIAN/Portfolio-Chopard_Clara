export function initContactForm(prefersReducedMotion = false) {
    const form = document.querySelector('[data-contact-form]');
    if (!form) return;

    const box = form.querySelector('[data-rgpd-box]');
    const checkbox = form.querySelector('[data-rgpd-checkbox]');
    const errorEl = form.querySelector('[data-rgpd-error]');
    const errorTextEl = form.querySelector('[data-rgpd-error-text]');

    if (!box || !checkbox || !errorEl) return;

    const errorId = errorEl.id || 'rgpd-consent-error';
    const defaultMessage = errorEl.dataset.defaultMessage
        || 'Veuillez cocher cette case pour accepter l’utilisation de vos informations afin d’envoyer votre message.';

    const showRgpdError = () => {
        box.classList.add('is-error');
        checkbox.setAttribute('aria-invalid', 'true');
        checkbox.setAttribute('aria-describedby', errorId);
        if (errorTextEl) {
            errorTextEl.textContent = defaultMessage;
        }
        errorEl.hidden = false;
    };

    const clearRgpdError = () => {
        box.classList.remove('is-error');
        checkbox.setAttribute('aria-invalid', 'false');
        checkbox.removeAttribute('aria-describedby');
        errorEl.hidden = true;
    };

    form.addEventListener('submit', (event) => {
        if (!checkbox.checked) {
            event.preventDefault();
            showRgpdError();
            box.scrollIntoView({
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                block: 'center',
            });
            checkbox.focus({ preventScroll: true });
        }
    });

    checkbox.addEventListener('change', () => {
        if (checkbox.checked) {
            clearRgpdError();
        }
    });
}
