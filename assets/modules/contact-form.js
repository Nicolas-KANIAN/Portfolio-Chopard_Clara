export function initContactForm(prefersReducedMotion = false) {
    const form = document.querySelector('[data-contact-form]');
    if (!form) return;

    const box = form.querySelector('[data-rgpd-box]');
    const checkbox = form.querySelector('[data-rgpd-checkbox]');
    const errorEl = form.querySelector('[data-rgpd-error]');
    const errorTextEl = form.querySelector('[data-rgpd-error-text]');
    const submitBtn = form.querySelector('[data-contact-submit]');

    const defaultBtnLabel = submitBtn?.textContent?.trim() || 'Envoyer la réservation';
    const loadingBtnLabel = submitBtn?.getAttribute('data-loading-label') || 'Envoi en cours…';
    let isSubmitting = false;

    const resetSubmitState = () => {
        isSubmitting = false;
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.classList.remove('is-submitting');
            submitBtn.removeAttribute('aria-busy');
            submitBtn.textContent = defaultBtnLabel;
        }
    };

    const lockSubmitState = () => {
        isSubmitting = true;
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('is-submitting');
            submitBtn.setAttribute('aria-busy', 'true');
            submitBtn.textContent = loadingBtnLabel;
        }
    };

    window.addEventListener('pageshow', resetSubmitState);

    if (!box || !checkbox || !errorEl) {
        form.addEventListener('submit', (event) => {
            if (isSubmitting) {
                event.preventDefault();
                return;
            }
            lockSubmitState();
        });
        return;
    }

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
        if (isSubmitting) {
            event.preventDefault();
            return;
        }

        if (!checkbox.checked) {
            event.preventDefault();
            showRgpdError();
            box.scrollIntoView({
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                block: 'center',
            });
            checkbox.focus({ preventScroll: true });
            return;
        }

        lockSubmitState();
    });

    checkbox.addEventListener('change', () => {
        if (checkbox.checked) {
            clearRgpdError();
        }
    });
}
