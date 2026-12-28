const formatFileSize = (bytes) => {
    if (!bytes || bytes < 1024) return `${bytes || 0} o`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace('.', ',')} Ko`;
    return `${(bytes / (1024 * 1024)).toFixed(2).replace('.', ',')} Mo`;
};

export function initAdminControls() {
    // Menu sidebar mobile
    const toggle = document.querySelector('[data-admin-menu-toggle]');
    const sidebar = document.querySelector('[data-admin-sidebar]');
    if (toggle && sidebar) {
        toggle.addEventListener('click', () => {
            const isOpen = sidebar.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    // Confirmations de suppression
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-confirm') || 'Confirmer cette suppression ?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // Toasts flash (fermeture manuelle + auto-dismiss 6s)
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
        if (!list) return;
        const items = Array.from(list.querySelectorAll('[data-filter-text]'));

        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            items.forEach((item) => {
                const text = (item.getAttribute('data-filter-text') || '').toLowerCase();
                item.hidden = q !== '' && !text.includes(q);
            });
        });
    });

    // Zones Drag & Drop stylées (remplacent 100 % des <input type="file"> natifs)
    document.querySelectorAll('[data-dropzone]').forEach((zone) => {
        const input = zone.querySelector('input[type="file"]');
        const listEl = zone.querySelector('[data-dropzone-files]');
        const previewSelector = zone.getAttribute('data-dropzone-preview-target');
        const previewEl = previewSelector ? document.querySelector(previewSelector) : null;
        if (!input) return;

        const renderFiles = (files) => {
            if (listEl) {
                listEl.textContent = '';
                if (!files || files.length === 0) {
                    listEl.hidden = true;
                } else {
                    Array.from(files).forEach((file) => {
                        const row = document.createElement('div');
                        row.className = 'dropzone__file-item';

                        if (file.type.startsWith('image/')) {
                            const img = document.createElement('img');
                            img.src = URL.createObjectURL(file);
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
                previewEl.src = URL.createObjectURL(files[0]);
                previewEl.hidden = false;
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
            if (input) {
                input.value = defPath;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (preview && defUrl) {
                preview.src = defUrl;
                preview.hidden = false;
            }
        });
    });

    // Cartes de sélection radio (thèmes & gabarits) : classe .is-selected immédiate
    document.querySelectorAll('.preset-card input[type="radio"], .template-card input[type="radio"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            const groupName = radio.name;
            document.querySelectorAll(`input[type="radio"][name="${groupName}"]`).forEach((other) => {
                other.closest('.preset-card, .template-card')?.classList.toggle('is-selected', other.checked);
            });
        });
    });

    // Barre d'enregistrement sticky + raccourci clavier Ctrl+S / Cmd+S
    const dirtyForms = Array.from(document.querySelectorAll('form[data-dirty-form]'));
    dirtyForms.forEach((form) => {
        const bar = form.querySelector('[data-sticky-save]');
        const indicator = form.querySelector('[data-dirty-indicator]');
        const markDirty = () => {
            if (!bar || !indicator) return;
            bar.classList.add('is-dirty');
            indicator.textContent = 'Modifications non enregistrées';
        };
        form.addEventListener('input', markDirty);
        form.addEventListener('change', markDirty);
        form.addEventListener('submit', () => {
            if (bar && indicator) {
                bar.classList.remove('is-dirty');
                indicator.textContent = 'Enregistrement en cours…';
            }
        });
    });

    if (dirtyForms.length > 0) {
        window.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                const targetForm = dirtyForms[0];
                if (typeof targetForm.requestSubmit === 'function') {
                    targetForm.requestSubmit();
                } else {
                    targetForm.submit();
                }
            }
        });
    }
}
