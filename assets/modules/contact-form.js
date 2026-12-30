export function initContactForm(prefersReducedMotion = false) {
    const form = document.querySelector('[data-contact-form]');
    if (!form) return;

    const box = form.querySelector('[data-rgpd-box]');
    const checkbox = form.querySelector('[data-rgpd-checkbox]');
    const errorEl = form.querySelector('[data-rgpd-error]');
    const errorTextEl = form.querySelector('[data-rgpd-error-text]');
    const messageField = form.querySelector('textarea[name="contact[message]"]');
    const errorBanner = document.querySelector('[data-contact-error-banner]');
    const errorBannerText = errorBanner?.querySelector('[data-contact-error-text]');
    const submitBtn = form.querySelector('[data-contact-submit]');

    const defaultBtnLabel = submitBtn?.textContent?.trim() || 'Envoyer la réservation';
    const loadingBtnLabel = submitBtn?.getAttribute('data-loading-label') || 'Envoi en cours…';
    const shortMessageError = 'Votre message doit comporter au moins 10 caractères.';
    let isSubmitting = false;

    const showBannerError = (text) => {
        if (!errorBanner || !errorBannerText) return;
        errorBannerText.textContent = text;
        errorBanner.hidden = false;
        errorBanner.scrollIntoView({
            behavior: prefersReducedMotion ? 'auto' : 'smooth',
            block: 'center',
        });
    };

    const clearShortMessageError = () => {
        if (messageField) {
            messageField.setAttribute('aria-invalid', 'false');
            messageField.removeAttribute('aria-describedby');
        }
        if (errorBanner && errorBannerText) {
            const current = errorBannerText.textContent.trim();
            if (
                current === shortMessageError
                || current === 'Veuillez rédiger votre message.'
                || current.includes(shortMessageError)
            ) {
                errorBannerText.textContent = '';
                errorBanner.hidden = true;
            }
        }
    };

    form.querySelectorAll('.form-control').forEach((field) => {
        if (field === messageField) return;
        field.addEventListener('input', () => {
            if (field.getAttribute('aria-invalid') === 'true' && field.value.trim() !== '') {
                const descId = field.getAttribute('aria-describedby');
                field.setAttribute('aria-invalid', 'false');
                if (descId && descId.startsWith('err-')) {
                    field.removeAttribute('aria-describedby');
                    const errBox = document.getElementById(descId);
                    if (errBox) errBox.hidden = true;
                }
            }
        });
    });

    const validateMessageLength = () => {
        if (!messageField) return true;
        if (messageField.value.trim().length < 10) {
            messageField.setAttribute('aria-invalid', 'true');
            if (errorBanner?.id) {
                messageField.setAttribute('aria-describedby', errorBanner.id);
            }
            showBannerError(shortMessageError);
            messageField.focus({ preventScroll: true });
            return false;
        }
        return true;
    };

    messageField?.addEventListener('input', () => {
        if (messageField.value.trim().length >= 10) {
            clearShortMessageError();
        }
    });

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
            if (!validateMessageLength()) {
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
        if (errorTextEl) {
            errorTextEl.textContent = '';
        }
        errorEl.hidden = true;
    };

    form.addEventListener('submit', (event) => {
        if (isSubmitting) {
            event.preventDefault();
            return;
        }

        if (!validateMessageLength()) {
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
