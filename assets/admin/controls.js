const formatFileSize = (bytes) => {
    if (!bytes || bytes < 1024) return `${bytes || 0} o`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace('.', ',')} Ko`;
    return `${(bytes / (1024 * 1024)).toFixed(2).replace('.', ',')} Mo`;
};

const SIDEBAR_STORAGE_KEY = 'studio_admin_sidebar_collapsed';

export function syncModalBodyScrollLock() {
    const confirmOpen = Boolean(document.querySelector('[data-studio-confirm-modal]:not([hidden])'));
    const mediaOpen = Boolean(document.querySelector('[data-media-modal]:not([hidden])'));
    const previewDrawerOpen = window.innerWidth < 1280 && Boolean(document.querySelector('.studio-preview.is-open'));
    document.body.style.overflow = (confirmOpen || mediaOpen || previewDrawerOpen) ? 'hidden' : '';
}

export function initLoadingForms() {
    const loadingForms = Array.from(document.querySelectorAll('form[data-loading-submit]'));
    const resetLoadingForm = (form) => {
        delete form.dataset.isSubmitting;
        form.querySelectorAll('button[type="submit"]').forEach((btn) => {
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
            btn.classList.remove('is-loading');
            if (btn.dataset.originalLabel !== undefined) {
                const labelSpan = btn.querySelector('span');
                if (labelSpan && btn.querySelector('kbd')) {
                    labelSpan.textContent = btn.dataset.originalLabel;
                } else {
                    btn.textContent = btn.dataset.originalLabel;
                }
            }
        });
    };

    loadingForms.forEach((form) => {
        if (form.dataset.loadingBound === '1') return;
        form.dataset.loadingBound = '1';
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) {
                return;
            }
            if (form.dataset.isSubmitting === '1') {
                event.preventDefault();
                return;
            }
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return;
            }
            form.dataset.isSubmitting = '1';
            const submitter = event.submitter || form.querySelector('button[type="submit"]');
            if (submitter && submitter.tagName === 'BUTTON') {
                const loadingLabel = submitter.getAttribute('data-loading-label') || '';
                const labelSpan = submitter.querySelector('span');
                if (loadingLabel) {
                    if (labelSpan && submitter.querySelector('kbd')) {
                        submitter.dataset.originalLabel = labelSpan.textContent || '';
                        labelSpan.textContent = loadingLabel;
                    } else {
                        submitter.dataset.originalLabel = submitter.textContent || '';
                        submitter.textContent = loadingLabel;
                    }
                }
                submitter.classList.add('is-loading');
                submitter.setAttribute('aria-busy', 'true');
            }
            const submitButtons = Array.from(form.querySelectorAll('button[type="submit"]'));
            // Désactive sur le tick suivant pour préserver l'envoi du name/value éventuel du bouton
            window.setTimeout(() => {
                submitButtons.forEach((btn) => { btn.disabled = true; });
            }, 0);
        });
    });

    if (loadingForms.length > 0 && document.body.dataset.loadingPageshowBound !== '1') {
        document.body.dataset.loadingPageshowBound = '1';
        window.addEventListener('pageshow', () => {
            loadingForms.forEach(resetLoadingForm);
        });
    }
}

export function trapFocusInModal(modal, event) {
    if (!modal || modal.hidden || event.key !== 'Tab') return;
    const focusables = Array.from(modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')).filter((el) => !el.hidden && el.offsetParent !== null);
    if (focusables.length === 0) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

export async function handleAdminFetchResponse(res) {
    const contentType = (res?.headers?.get?.('content-type') || '').toLowerCase();
    const redirectedToLogin = Boolean(res?.redirected && String(res.url || '').includes('/admin/connexion'));
    if (!res || res.status === 401 || redirectedToLogin || !contentType.includes('application/json')) {
        showAdminToast('Session expirée. Veuillez recharger la page et vous reconnecter.', 'error');
        return { sessionExpired: true, data: null };
    }
    try {
        const data = await res.json();
        if (data?.sessionExpired) {
            showAdminToast(data.errors?.[0] || 'Session expirée. Veuillez vous reconnecter.', 'error');
            return { sessionExpired: true, data };
        }
        return { sessionExpired: false, data };
    } catch {
        return { sessionExpired: false, data: null };
    }
}

export function initPasswordToggles() {
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        if (btn.dataset.pwBound === '1') return;
        btn.dataset.pwBound = '1';
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-password') || '';
            const input = targetId ? document.getElementById(targetId) : null;
            if (!(input instanceof HTMLInputElement)) return;
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
            btn.textContent = reveal ? 'Masquer' : 'Afficher';
        });
    });
}

let activeConfirmResolver = null;

export function openStudioConfirm({
    title = 'Confirmation',
    message = '',
    primaryLabel = 'Confirmer',
    primaryDanger = false,
    secondaryLabel = '',
    cancelLabel = 'Rester ici',
} = {}) {
    const modal = document.querySelector('[data-studio-confirm-modal]');
    if (!modal) {
        return Promise.resolve('cancel');
    }

    if (activeConfirmResolver) {
        activeConfirmResolver('cancel');
        activeConfirmResolver = null;
    }

    const titleEl = modal.querySelector('[data-confirm-title]');
    const msgEl = modal.querySelector('[data-confirm-message]');
    const primaryBtn = modal.querySelector('[data-confirm-primary]');
    const secondaryBtn = modal.querySelector('[data-confirm-secondary]');
    const cancelBtn = modal.querySelector('[data-confirm-cancel]');
    const closeBtn = modal.querySelector('[data-confirm-close]');
    const backdrop = modal.querySelector('[data-confirm-backdrop]');

    if (titleEl) titleEl.textContent = title;
    if (msgEl) msgEl.textContent = message;
    if (primaryBtn) {
        primaryBtn.textContent = primaryLabel;
        primaryBtn.classList.toggle('btn-danger', Boolean(primaryDanger));
        primaryBtn.classList.toggle('btn-primary', !primaryDanger);
    }
    if (secondaryBtn) {
        secondaryBtn.textContent = secondaryLabel;
        secondaryBtn.hidden = !secondaryLabel;
        secondaryBtn.disabled = !secondaryLabel;
    }
    if (cancelBtn) cancelBtn.textContent = cancelLabel;

    const previousFocus = document.activeElement;
    modal.hidden = false;
    syncModalBodyScrollLock();

    return new Promise((resolve) => {
        const finish = (choice) => {
            modal.hidden = true;
            syncModalBodyScrollLock();
            activeConfirmResolver = null;
            primaryBtn?.removeEventListener('click', onPrimary);
            secondaryBtn?.removeEventListener('click', onSecondary);
            cancelBtn?.removeEventListener('click', onCancel);
            closeBtn?.removeEventListener('click', onCancel);
            backdrop?.removeEventListener('click', onCancel);
            document.removeEventListener('keydown', onKeydown);
            if (previousFocus && typeof previousFocus.focus === 'function') {
                previousFocus.focus({ preventScroll: true });
            }
            resolve(choice);
        };

        const onPrimary = () => finish('primary');
        const onSecondary = () => finish('secondary');
        const onCancel = () => finish('cancel');
        const onKeydown = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                finish('cancel');
                return;
            }
            trapFocusInModal(modal, event);
        };

        activeConfirmResolver = finish;
        primaryBtn?.addEventListener('click', onPrimary);
        secondaryBtn?.addEventListener('click', onSecondary);
        cancelBtn?.addEventListener('click', onCancel);
        closeBtn?.addEventListener('click', onCancel);
        backdrop?.addEventListener('click', onCancel);
        document.addEventListener('keydown', onKeydown);

        window.requestAnimationFrame(() => {
            const focusTarget = primaryDanger ? cancelBtn : primaryBtn;
            focusTarget?.focus?.({ preventScroll: true });
        });
    });
}

export function showAdminToast(message, type = 'success') {
    let container = document.querySelector('.admin-toasts');
    if (!container) {
        container = document.createElement('div');
        container.className = 'admin-toasts';
        container.setAttribute('aria-live', 'polite');
        container.setAttribute('aria-atomic', 'true');
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `admin-toast admin-toast--${type === 'error' ? 'error' : 'success'}`;
    toast.setAttribute('role', 'status');

    const text = document.createElement('span');
    text.textContent = message;

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'admin-toast__close';
    closeBtn.setAttribute('aria-label', 'Fermer la notification');
    closeBtn.textContent = '×';

    const dismiss = () => {
        if (toast.classList.contains('is-hiding')) return;
        toast.classList.add('is-hiding');
        window.setTimeout(() => toast.remove(), 260);
    };
    closeBtn.addEventListener('click', dismiss);
    window.setTimeout(dismiss, 5000);

    toast.appendChild(text);
    toast.appendChild(closeBtn);
    container.appendChild(toast);
}

const getFieldValue = (el) => {
    if (el.type === 'checkbox' || el.type === 'radio') return el.checked ? '1' : '0';
    if (el.type === 'file') {
        return Array.from(el.files || []).map((f) => `${f.name}:${f.size}`).join('|');
    }
    return el.value ?? '';
};

const setFieldValue = (el, val) => {
    if (el.type === 'checkbox' || el.type === 'radio') {
        el.checked = val === '1';
    } else if (el.type === 'file') {
        el.value = '';
    } else {
        el.value = val;
    }
};

export function initAdminControls() {
    // Hydratation CSP-safe des pastilles de couleur dynamiques (data-swatch-hex)
    document.querySelectorAll('[data-swatch-hex]').forEach((el) => {
        const hex = (el.getAttribute('data-swatch-hex') || '').trim();
        if (/^#[0-9A-Fa-f]{6}$/.test(hex)) {
            el.style.backgroundColor = hex;
        }
    });

    // Menu sidebar : repli/dépli desktop (mémorisé) + tiroir mobile
    const shell = document.querySelector('.admin-shell');
    const toggle = document.querySelector('[data-admin-menu-toggle]');
    const collapseBtn = document.querySelector('[data-sidebar-collapse]');
    const expandBtn = document.querySelector('[data-sidebar-expand]');
    const sidebar = document.querySelector('[data-admin-sidebar]');

    const notifyLayoutChange = () => {
        window.dispatchEvent(new Event('studio:layout-change'));
    };

    const setDesktopSidebarCollapsed = (collapsed) => {
        if (!shell) return;
        shell.classList.toggle('is-sidebar-collapsed', collapsed);
        collapseBtn?.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        expandBtn?.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        try {
            localStorage.setItem(SIDEBAR_STORAGE_KEY, collapsed ? '1' : '0');
        } catch {
            // Ignore storage restrictions
        }
        notifyLayoutChange();
    };

    if (shell && window.innerWidth > 900 && localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1') {
        shell.classList.add('is-sidebar-collapsed');
        collapseBtn?.setAttribute('aria-expanded', 'false');
        expandBtn?.setAttribute('aria-expanded', 'false');
    }

    collapseBtn?.addEventListener('click', () => setDesktopSidebarCollapsed(true));
    expandBtn?.addEventListener('click', () => setDesktopSidebarCollapsed(false));

    if (toggle && sidebar) {
        const closeMobileSidebar = () => {
            sidebar.classList.remove('is-open');
            toggle.setAttribute('aria-expanded', 'false');
        };
        toggle.addEventListener('click', () => {
            if (window.innerWidth <= 900) {
                const isOpen = sidebar.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            } else if (shell) {
                setDesktopSidebarCollapsed(!shell.classList.contains('is-sidebar-collapsed'));
            }
        });
        document.addEventListener('click', (event) => {
            if (window.innerWidth > 900 || !sidebar.classList.contains('is-open')) return;
            if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
                closeMobileSidebar();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && window.innerWidth <= 900 && sidebar.classList.contains('is-open')) {
                closeMobileSidebar();
                toggle.focus({ preventScroll: true });
            }
        });
    }

    initPasswordToggles();

    // Confirmations de suppression (modale maison CSP-safe, zéro window.confirm)
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            if (form.dataset.confirmBypass === '1') {
                delete form.dataset.confirmBypass;
                return;
            }
            event.preventDefault();
            let message = form.getAttribute('data-confirm') || 'Confirmer cette suppression ?';
            if (typeof window.__studioHasDirtyForms === 'function' && window.__studioHasDirtyForms()) {
                message = `Attention : des modifications non enregistrées sur cette fiche seront perdues. ${message}`;
            }
            const choice = await openStudioConfirm({
                title: 'Confirmer la suppression',
                message,
                primaryLabel: 'Supprimer',
                primaryDanger: true,
                cancelLabel: 'Annuler',
            });
            if (choice === 'primary') {
                form.dataset.confirmBypass = '1';
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }
        });
    });

    // Toasts flash existants (fermeture manuelle + auto-dismiss 6s)
    document.querySelectorAll('[data-admin-toast]').forEach((toast) => {
        const dismiss = () => {
            if (toast.classList.contains('is-hiding')) return;
            toast.classList.add('is-hiding');
            window.setTimeout(() => toast.remove(), 260);
        };
        const closeBtn = toast.querySelector('[data-toast-close]');
        closeBtn?.addEventListener('click', dismiss);
        window.setTimeout(dismiss, 6000);
    });

    // Filtres client instantanés génériques
    document.querySelectorAll('[data-client-filter-input]').forEach((input) => {
        const targetName = input.getAttribute('data-client-filter-input');
        const list = document.querySelector(`[data-client-filter-list="${targetName}"]`);
        const emptyMsg = document.querySelector(`[data-client-filter-empty="${targetName}"]`);
        if (!list) return;
        const items = Array.from(list.querySelectorAll('[data-filter-text]'));

        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            let visibleCount = 0;
            items.forEach((item) => {
                const text = (item.getAttribute('data-filter-text') || '').toLowerCase();
                const isHidden = q !== '' && !text.includes(q);
                item.hidden = isHidden;
                if (!isHidden) visibleCount += 1;
            });
            if (emptyMsg) emptyMsg.hidden = visibleCount > 0;
        });
    });

    // Zones Drag & Drop stylées (remplacent 100 % des <input type="file"> natifs)
    document.querySelectorAll('[data-dropzone]').forEach((zone) => {
        const input = zone.querySelector('input[type="file"]');
        const listEl = zone.querySelector('[data-dropzone-files]');
        const previewSelector = zone.getAttribute('data-dropzone-preview-target');
        const previewEl = previewSelector ? document.querySelector(previewSelector) : null;
        if (!input) return;

        let zoneBlobUrls = [];
        const revokeZoneBlobUrls = () => {
            zoneBlobUrls.forEach((u) => {
                try {
                    URL.revokeObjectURL(u);
                } catch {
                    // Ignore revoke errors
                }
            });
            zoneBlobUrls = [];
        };

        const renderFiles = (files) => {
            revokeZoneBlobUrls();
            if (listEl) {
                listEl.textContent = '';
                if (!files || files.length === 0) {
                    listEl.hidden = true;
                } else {
                    Array.from(files).forEach((file) => {
                        const row = document.createElement('div');
                        row.className = 'dropzone__file-item';

                        if (file.type.startsWith('image/')) {
                            const thumbBlobUrl = URL.createObjectURL(file);
                            zoneBlobUrls.push(thumbBlobUrl);
                            const img = document.createElement('img');
                            img.src = thumbBlobUrl;
                            img.alt = file.name;
                            img.className = 'dropzone__file-thumb';
                            row.appendChild(img);
                        }

                        const name = document.createElement('span');
                        name.className = 'dropzone__file-name';
                        name.textContent = file.name;

                        const size = document.createElement('span');
                        size.className = 'dropzone__file-size';
                        size.textContent = formatFileSize(file.size);

                        row.appendChild(name);
                        row.appendChild(size);
                        listEl.appendChild(row);
                    });
                    listEl.hidden = false;
                }
            }

            if (previewEl && files && files[0] && files[0].type.startsWith('image/')) {
                const blobUrl = URL.createObjectURL(files[0]);
                zoneBlobUrls.push(blobUrl);
                previewEl.src = blobUrl;
                previewEl.hidden = false;
                const mediaField = zone.closest('[data-media-field]');
                const hiddenTarget = mediaField?.querySelector('[data-media-target-input]');
                if (hiddenTarget) {
                    hiddenTarget.setAttribute('data-resolved-url', blobUrl);
                    hiddenTarget.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        };

        input.addEventListener('change', () => renderFiles(input.files));

        zone.addEventListener('click', (event) => {
            if (event.target.closest('button, a, select, label')) return;
            input.click();
        });

        ['dragenter', 'dragover'].forEach((evt) => {
            zone.addEventListener(evt, (event) => {
                event.preventDefault();
                zone.classList.add('is-dragover');
            });
        });

        ['dragleave', 'drop'].forEach((evt) => {
            zone.addEventListener(evt, (event) => {
                event.preventDefault();
                zone.classList.remove('is-dragover');
            });
        });

        zone.addEventListener('drop', (event) => {
            const files = event.dataTransfer?.files;
            if (!files || files.length === 0) return;
            try {
                const dt = new DataTransfer();
                Array.from(files).forEach((file) => dt.items.add(file));
                input.files = dt.files;
            } catch {
                input.files = files;
            }
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });

    // Boutons « Défaut » sur les photos fixes
    document.querySelectorAll('[data-reset-media]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-reset-media');
            const defPath = btn.getAttribute('data-default-path') || '';
            const defUrl = btn.getAttribute('data-default-url') || '';
            const input = targetId ? document.getElementById(targetId) : null;
            const wrapper = btn.closest('[data-media-field]');
            const preview = wrapper?.querySelector('[data-media-target-preview]');
            if (preview && defUrl) {
                preview.src = defUrl;
                preview.hidden = false;
            }
            if (input) {
                if (defUrl) {
                    input.setAttribute('data-resolved-url', defUrl);
                }
                input.value = defPath;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    });

    // Cartes de sélection radio (thèmes & gabarits)
    document.querySelectorAll('.preset-card input[type="radio"], .template-card input[type="radio"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            const groupName = radio.name;
            document.querySelectorAll(`input[type="radio"][name="${groupName}"]`).forEach((other) => {
                other.closest('.preset-card, .template-card')?.classList.toggle('is-selected', other.checked);
            });
        });
    });

    // Filet de sécurité formulaires : compteur exact + bouton Annuler + alerte beforeunload + Ctrl+S
    const supportsFieldSizing = typeof CSS !== 'undefined' && typeof CSS.supports === 'function' && CSS.supports('field-sizing', 'content');
    if (!supportsFieldSizing) {
        const autoResizeTextarea = (ta) => {
            ta.style.height = 'auto';
            const next = Math.min(460, Math.max(84, ta.scrollHeight + 2));
            ta.style.height = `${next}px`;
        };
        document.querySelectorAll('.admin-field textarea').forEach((ta) => {
            autoResizeTextarea(ta);
            ta.addEventListener('input', () => autoResizeTextarea(ta));
        });
    }

    const dirtyForms = Array.from(document.querySelectorAll('form[data-dirty-form]'));
    const dirtyFormSet = new Set();
    const dirtyUpdaters = [];
    let isSubmitting = false;
    const isAnyFormDirty = () => dirtyFormSet.size > 0;

    dirtyForms.forEach((form) => {
        const bar = form.querySelector('[data-sticky-save]');
        const indicator = form.querySelector('[data-dirty-indicator]');
        const resetBtn = form.querySelector('[data-reset-dirty]');
        const saveButtons = Array.from(form.querySelectorAll('[data-save-btn]'));
        const forceInitialDirty = form.getAttribute('data-initial-dirty') === '1';
        const trackedFields = Array.from(form.querySelectorAll('input, textarea, select')).filter(
            (el) => el.name && el.name !== '_csrf_token' && el.type !== 'button' && el.type !== 'submit'
        );

        const initialValues = new Map();
        const initialImages = new Map();
        const initialResolvedUrls = new Map();
        trackedFields.forEach((el, idx) => {
            const key = el.type === 'radio' ? `radio:${el.name}:${el.value}` : `${el.name}:${idx}`;
            initialValues.set(key, getFieldValue(el));
        });
        form.querySelectorAll('[data-media-target-preview]').forEach((img) => {
            initialImages.set(img, { src: img.getAttribute('src') || '', hidden: img.hidden });
        });
        form.querySelectorAll('[data-media-target-input]').forEach((input) => {
            initialResolvedUrls.set(input, input.getAttribute('data-resolved-url') || '');
        });

        const updateDirtyState = () => {
            let changedCount = 0;
            const changedRadios = new Set();

            trackedFields.forEach((el, idx) => {
                const key = el.type === 'radio' ? `radio:${el.name}:${el.value}` : `${el.name}:${idx}`;
                const initial = initialValues.get(key);
                if (getFieldValue(el) !== initial) {
                    if (el.type === 'radio') {
                        changedRadios.add(el.name);
                    } else {
                        changedCount += 1;
                    }
                }
            });
            changedCount += changedRadios.size;

            const isDirty = forceInitialDirty || changedCount > 0;
            if (isDirty) {
                dirtyFormSet.add(form);
            } else {
                dirtyFormSet.delete(form);
            }

            if (bar && indicator) {
                bar.classList.toggle('is-dirty', isDirty);
                if (forceInitialDirty && changedCount === 0) {
                    indicator.textContent = 'Non enregistré (à corriger)';
                } else {
                    indicator.textContent = isDirty
                        ? (changedCount === 1 ? '1 modification' : `${changedCount} modifications`)
                        : 'Enregistré';
                }
            }
            saveButtons.forEach((btn) => {
                btn.classList.toggle('is-dirty', isDirty);
            });
            if (resetBtn) {
                resetBtn.hidden = changedCount === 0;
            }
        };

        dirtyUpdaters.push(updateDirtyState);
        if (forceInitialDirty) {
            updateDirtyState();
        }

        form.addEventListener('input', updateDirtyState);
        form.addEventListener('change', updateDirtyState);
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) return;
            isSubmitting = true;
            dirtyFormSet.clear();
            if (bar && indicator) {
                bar.classList.remove('is-dirty');
                indicator.textContent = 'Enregistrement…';
            }
            saveButtons.forEach((btn) => btn.classList.remove('is-dirty'));
        });

        resetBtn?.addEventListener('click', () => {
            trackedFields.forEach((el, idx) => {
                const key = el.type === 'radio' ? `radio:${el.name}:${el.value}` : `${el.name}:${idx}`;
                setFieldValue(el, initialValues.get(key));
            });
            initialImages.forEach((state, img) => {
                img.src = state.src;
                img.hidden = state.hidden;
            });
            initialResolvedUrls.forEach((resolvedUrl, input) => {
                input.setAttribute('data-resolved-url', resolvedUrl);
            });
            form.querySelectorAll('[data-dropzone-files]').forEach((listEl) => {
                listEl.textContent = '';
                listEl.hidden = true;
            });
            form.querySelectorAll('.preset-card input[type="radio"], .template-card input[type="radio"]').forEach((radio) => {
                radio.closest('.preset-card, .template-card')?.classList.toggle('is-selected', radio.checked);
            });
            // Resynchroniser les <input type="color"> (sans name) avec les champs hex restaurés
            form.querySelectorAll('[data-color-hex]').forEach((hexIn) => {
                const k = hexIn.getAttribute('data-color-hex');
                const picker = form.querySelector(`[data-color-picker="${k}"]`);
                const val = hexIn.value.trim();
                if (picker && /^#[0-9A-Fa-f]{6}$/.test(val)) {
                    picker.value = val;
                } else if (picker && k === 'surface' && val === '') {
                    picker.value = '#FAF7F4';
                }
            });
            // Resynchroniser le Block Builder visuel
            form.querySelectorAll('[data-block-builder]').forEach((builder) => {
                builder.dispatchEvent(new CustomEvent('studio:blocks-restore'));
            });
            form.dispatchEvent(new Event('input', { bubbles: true }));
            form.dispatchEvent(new Event('change', { bubbles: true }));
            showAdminToast('Modifications annulées, valeurs initiales restaurées.');
        });
    });

    if (dirtyForms.length > 0) {
        window.__studioHasDirtyForms = () => isAnyFormDirty() && !isSubmitting;

        window.addEventListener('pageshow', () => {
            isSubmitting = false;
            dirtyUpdaters.forEach((fn) => fn());
        });

        window.addEventListener('beforeunload', (event) => {
            if (isAnyFormDirty() && !isSubmitting) {
                event.preventDefault();
                event.returnValue = '';
            }
        });

        window.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                const openForm = dirtyForms.find((form) => {
                    const details = form.closest('details');
                    return !details || details.open;
                });
                if (!openForm) return;
                event.preventDefault();
                // isSubmitting est activé uniquement sur l'événement réel 'submit' (si la validation HTML5 passe)
                if (typeof openForm.requestSubmit === 'function') {
                    openForm.requestSubmit();
                } else {
                    openForm.submit();
                }
            }
        });

        const promptDirtyExit = async (href) => {
            const choice = await openStudioConfirm({
                title: 'Modifications non enregistrées',
                message: 'Vous avez des modifications en cours. Souhaitez-vous les enregistrer avant de quitter cette fiche ?',
                primaryLabel: 'Enregistrer et continuer',
                secondaryLabel: 'Ignorer les modifications',
                cancelLabel: 'Rester ici',
            });
            if (choice === 'primary') {
                const openForm = dirtyForms.find((form) => {
                    const details = form.closest('details');
                    return !details || details.open;
                }) || dirtyForms[0];
                if (typeof openForm.requestSubmit === 'function') {
                    openForm.requestSubmit();
                } else {
                    openForm.submit();
                }
            } else if (choice === 'secondary') {
                isSubmitting = true;
                dirtyFormSet.clear();
                window.location.href = href;
            }
        };

        // Garde-fou global sur tous les liens internes de navigation /admin
        document.addEventListener('click', (event) => {
            if (!isAnyFormDirty() || isSubmitting) return;
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
            if (!link || link.target === '_blank' || link.hasAttribute('download')) return;
            const rawHref = link.getAttribute('href') || '';
            if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:')) return;
            let parsed;
            try {
                parsed = new URL(link.href, window.location.origin);
            } catch {
                return;
            }
            if (parsed.origin !== window.location.origin || !parsed.pathname.startsWith('/admin')) return;
            if (parsed.href === window.location.href) return;
            event.preventDefault();
            promptDirtyExit(parsed.href);
        });
    }

    initLoadingForms();
}
