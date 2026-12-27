document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('[data-admin-menu-toggle]');
    const sidebar = document.querySelector('[data-admin-sidebar]');

    if (toggle && sidebar) {
        toggle.addEventListener('click', () => {
            const isOpen = sidebar.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-confirm') || 'Confirmer cette suppression ?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // Filtres client instantanés (projets / médiathèque)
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

    // Aperçu immédiat des fichiers image sélectionnés
    document.querySelectorAll('input[type="file"][data-file-preview]').forEach((input) => {
        input.addEventListener('change', () => {
            const file = input.files?.[0];
            const wrapper = input.closest('[data-media-field]');
            const preview = wrapper?.querySelector('[data-media-target-preview]');
            if (!file || !preview) return;
            preview.src = URL.createObjectURL(file);
            preview.hidden = false;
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

    // Barre d'enregistrement sticky — détection de modifications non enregistrées
    document.querySelectorAll('form[data-dirty-form]').forEach((form) => {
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

    // =========================================================================
    // MODALE MÉDIATHÈQUE (partagée entre formulaires et constructeur de blocs)
    // =========================================================================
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
            if (input) {
                input.value = item.path;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (preview) {
                preview.src = item.url;
                preview.hidden = false;
            }
        });
    });

    // Dropzone drag & drop sur /admin/medias
    const dropzone = document.querySelector('[data-media-dropzone]');
    if (dropzone) {
        const fileInput = dropzone.querySelector('input[type="file"]');
        ['dragenter', 'dragover'].forEach((evt) => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach((evt) => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.remove('is-dragover');
            });
        });
        dropzone.addEventListener('drop', (e) => {
            if (fileInput && e.dataTransfer?.files?.length) {
                fileInput.files = e.dataTransfer.files;
            }
        });
    }

    // =========================================================================
    // CONSTRUCTEUR DE BLOCS MODULAIRES (9 types, drag & drop natif, zéro innerHTML)
    // =========================================================================
    const BLOCK_LABELS = {
        text: 'Texte éditorial',
        text_image: 'Duo Texte + Image',
        image_full: 'Image plein cadre',
        gallery: 'Galerie / Bento',
        quote: 'Citation',
        stats: 'Chiffres clés',
        before_after: 'Comparatif Avant / Après',
        media_cta: 'Vidéo ou Bouton',
        divider: 'Séparateur doré',
    };

    const createDefaultBlock = (type) => {
        switch (type) {
            case 'text': return { type, heading: '', body: '', align: 'left' };
            case 'text_image': return { type, heading: '', body: '', image: '', imageAlt: '', side: 'right', fit: 'contain' };
            case 'image_full': return { type, image: '', imageAlt: '', caption: '', fit: 'contain' };
            case 'gallery': return { type, heading: '', layout: 'cols-2', items: [] };
            case 'quote': return { type, text: '', author: '' };
            case 'stats': return { type, heading: '', items: [{ value: '', label: '' }, { value: '', label: '' }] };
            case 'before_after': return { type, heading: '', beforeImage: '', beforeLabel: 'Avant', afterImage: '', afterLabel: 'Après' };
            case 'media_cta': return { type, mode: 'cta', videoPath: '', videoCaption: '', ctaLabel: '', ctaUrl: '', ctaText: '' };
            default: return { type: 'divider', style: 'gold' };
        }
    };

    document.querySelectorAll('[data-block-builder]').forEach((builder) => {
        const hiddenInput = builder.querySelector('[data-blocks-input]');
        const listEl = builder.querySelector('[data-blocks-list]');
        const emptyEl = builder.querySelector('[data-blocks-empty]');
        if (!hiddenInput || !listEl) return;

        let blocks = [];
        try {
            const parsed = JSON.parse(hiddenInput.value || '[]');
            blocks = Array.isArray(parsed) ? parsed : [];
        } catch {
            blocks = [];
        }

        const collapsed = new Set();
        let dragIndex = null;

        const syncHidden = () => {
            hiddenInput.value = JSON.stringify(blocks);
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        };

        const makeField = (labelText, control, full = false) => {
            const wrap = document.createElement('div');
            wrap.className = full ? 'admin-field block-item__full' : 'admin-field';
            const label = document.createElement('label');
            label.textContent = labelText;
            wrap.appendChild(label);
            wrap.appendChild(control);
            return wrap;
        };

        const makeInput = (value, placeholder, onChange, type = 'text') => {
            const el = document.createElement('input');
            el.type = type;
            el.value = value || '';
            el.placeholder = placeholder || '';
            el.addEventListener('input', () => {
                onChange(el.value);
                syncHidden();
            });
            return el;
        };

        const makeTextarea = (value, placeholder, onChange) => {
            const el = document.createElement('textarea');
            el.rows = 3;
            el.value = value || '';
            el.placeholder = placeholder || '';
            el.addEventListener('input', () => {
                onChange(el.value);
                syncHidden();
            });
            return el;
        };

        const makeSelect = (value, options, onChange) => {
            const sel = document.createElement('select');
            options.forEach(([val, txt]) => {
                const opt = document.createElement('option');
                opt.value = val;
                opt.textContent = txt;
                if (val === value) opt.selected = true;
                sel.appendChild(opt);
            });
            sel.addEventListener('change', () => {
                onChange(sel.value);
                syncHidden();
            });
            return sel;
        };

        const makeMediaControl = (labelText, currentPath, onPick, full = false) => {
            const wrap = document.createElement('div');
            wrap.className = full ? 'admin-field block-item__full' : 'admin-field';
            const label = document.createElement('label');
            label.textContent = labelText;
            wrap.appendChild(label);

            const row = document.createElement('div');
            row.className = 'admin-row__actions';

            const pathInput = makeInput(currentPath, 'images/... ou uploads/...', onPick);
            const pickBtn = document.createElement('button');
            pickBtn.type = 'button';
            pickBtn.className = 'admin-btn admin-btn--sm';
            pickBtn.textContent = 'Médiathèque';
            pickBtn.addEventListener('click', () => {
                openMediaModal((item) => {
                    pathInput.value = item.path;
                    onPick(item.path);
                    syncHidden();
                    render();
                });
            });

            row.appendChild(pathInput);
            row.appendChild(pickBtn);
            wrap.appendChild(row);

            if (currentPath) {
                const img = document.createElement('img');
                img.src = currentPath.startsWith('uploads/') ? `/${currentPath}` : `/assets/${currentPath}`;
                img.alt = '';
                img.className = 'admin-preview';
                wrap.appendChild(img);
            }
            return wrap;
        };

        const render = () => {
            listEl.textContent = '';
            if (emptyEl) emptyEl.hidden = blocks.length > 0;

            blocks.forEach((block, idx) => {
                const card = document.createElement('div');
                card.className = collapsed.has(idx) ? 'block-item is-collapsed' : 'block-item';
                card.draggable = true;

                card.addEventListener('dragstart', () => {
                    dragIndex = idx;
                    card.classList.add('is-dragging');
                });
                card.addEventListener('dragend', () => {
                    dragIndex = null;
                    card.classList.remove('is-dragging');
                });
                card.addEventListener('dragover', (e) => e.preventDefault());
                card.addEventListener('drop', (e) => {
                    e.preventDefault();
                    if (dragIndex === null || dragIndex === idx) return;
                    const [moved] = blocks.splice(dragIndex, 1);
                    blocks.splice(idx, 0, moved);
                    collapsed.clear();
                    syncHidden();
                    render();
                });

                const head = document.createElement('div');
                head.className = 'block-item__head';

                const title = document.createElement('span');
                title.className = 'block-item__title';
                title.textContent = `${idx + 1}. ${BLOCK_LABELS[block.type] || block.type}`;

                const actions = document.createElement('div');
                actions.className = 'block-item__actions';

                const addBtn = (txt, label, onClick, extra = '', disabled = false) => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = `admin-btn admin-btn--sm ${extra}`.trim();
                    b.textContent = txt;
                    b.setAttribute('aria-label', label);
                    b.disabled = disabled;
                    b.addEventListener('click', onClick);
                    actions.appendChild(b);
                };

                addBtn('↑', 'Monter le bloc', () => {
                    [blocks[idx - 1], blocks[idx]] = [blocks[idx], blocks[idx - 1]];
                    syncHidden();
                    render();
                }, '', idx === 0);

                addBtn('↓', 'Descendre le bloc', () => {
                    [blocks[idx + 1], blocks[idx]] = [blocks[idx], blocks[idx + 1]];
                    syncHidden();
                    render();
                }, '', idx === blocks.length - 1);

                addBtn('Dupliquer', 'Dupliquer le bloc', () => {
                    blocks.splice(idx + 1, 0, JSON.parse(JSON.stringify(block)));
                    syncHidden();
                    render();
                });

                addBtn(collapsed.has(idx) ? 'Déplier' : 'Replier', 'Replier ou déplier', () => {
                    if (collapsed.has(idx)) collapsed.delete(idx);
                    else collapsed.add(idx);
                    render();
                });

                addBtn('Supprimer', 'Supprimer le bloc', () => {
                    blocks.splice(idx, 1);
                    collapsed.clear();
                    syncHidden();
                    render();
                }, 'admin-btn--danger');

                head.appendChild(title);
                head.appendChild(actions);
                card.appendChild(head);

                const body = document.createElement('div');
                body.className = 'block-item__body';

                if (block.type === 'text') {
                    body.appendChild(makeField('Intertitre (optionnel)', makeInput(block.heading, '', (v) => { block.heading = v; })));
                    body.appendChild(makeField('Alignement', makeSelect(block.align, [['left', 'Aligné à gauche'], ['center', 'Centré']], (v) => { block.align = v; })));
                    body.appendChild(makeField('Paragraphe', makeTextarea(block.body, '', (v) => { block.body = v; }), true));
                } else if (block.type === 'text_image') {
                    body.appendChild(makeField('Intertitre (optionnel)', makeInput(block.heading, '', (v) => { block.heading = v; })));
                    body.appendChild(makeField('Position de l’image', makeSelect(block.side, [['right', 'À droite'], ['left', 'À gauche']], (v) => { block.side = v; })));
                    body.appendChild(makeField('Texte', makeTextarea(block.body, '', (v) => { block.body = v; }), true));
                    body.appendChild(makeMediaControl('Image', block.image, (v) => { block.image = v; }));
                    body.appendChild(makeField('Cadrage', makeSelect(block.fit, [['contain', 'Entière sans rognage'], ['cover', 'Recadrée (4:3)']], (v) => { block.fit = v; })));
                    body.appendChild(makeField('Description de l’image', makeInput(block.imageAlt, '', (v) => { block.imageAlt = v; }), true));
                } else if (block.type === 'image_full') {
                    body.appendChild(makeMediaControl('Image', block.image, (v) => { block.image = v; }, true));
                    body.appendChild(makeField('Cadrage', makeSelect(block.fit, [['contain', 'Entière sans rognage'], ['cover', 'Recadrée (16:9)']], (v) => { block.fit = v; })));
                    body.appendChild(makeField('Légende', makeInput(block.caption, '', (v) => { block.caption = v; })));
                    body.appendChild(makeField('Description alternative', makeInput(block.imageAlt, '', (v) => { block.imageAlt = v; }), true));
                } else if (block.type === 'gallery') {
                    body.appendChild(makeField('Titre de galerie (optionnel)', makeInput(block.heading, '', (v) => { block.heading = v; })));
                    body.appendChild(makeField('Disposition', makeSelect(block.layout, [['cols-2', '2 colonnes'], ['cols-3', '3 colonnes'], ['bento', 'Grille Bento']], (v) => { block.layout = v; })));

                    const itemsWrap = document.createElement('div');
                    itemsWrap.className = 'block-item__full';
                    const items = Array.isArray(block.items) ? block.items : (block.items = []);
                    items.forEach((it, itemIdx) => {
                        const row = document.createElement('div');
                        row.className = 'block-mini-row';
                        const srcIn = makeInput(it.src, 'Chemin image', (v) => { it.src = v; });
                        const capIn = makeInput(it.caption, 'Légende', (v) => { it.caption = v; });
                        const pick = document.createElement('button');
                        pick.type = 'button';
                        pick.className = 'admin-btn admin-btn--sm';
                        pick.textContent = 'Choisir';
                        pick.addEventListener('click', () => {
                            openMediaModal((m) => {
                                it.src = m.path;
                                srcIn.value = m.path;
                                syncHidden();
                            });
                        });
                        const rem = document.createElement('button');
                        rem.type = 'button';
                        rem.className = 'admin-btn admin-btn--danger admin-btn--sm';
                        rem.textContent = '×';
                        rem.addEventListener('click', () => {
                            items.splice(itemIdx, 1);
                            syncHidden();
                            render();
                        });
                        row.appendChild(srcIn);
                        row.appendChild(capIn);
                        row.appendChild(pick);
                        row.appendChild(rem);
                        itemsWrap.appendChild(row);
                    });
                    const addImg = document.createElement('button');
                    addImg.type = 'button';
                    addImg.className = 'admin-btn admin-btn--sm';
                    addImg.textContent = '+ Ajouter une image depuis la médiathèque';
                    addImg.addEventListener('click', () => {
                        openMediaModal((m) => {
                            items.push({ src: m.path, alt: m.name, caption: '' });
                            syncHidden();
                            render();
                        });
                    });
                    itemsWrap.appendChild(addImg);
                    body.appendChild(itemsWrap);
                } else if (block.type === 'quote') {
                    body.appendChild(makeField('Citation', makeTextarea(block.text, '', (v) => { block.text = v; }), true));
                    body.appendChild(makeField('Auteur ou contexte', makeInput(block.author, '', (v) => { block.author = v; }), true));
                } else if (block.type === 'stats') {
                    body.appendChild(makeField('Titre (optionnel)', makeInput(block.heading, '', (v) => { block.heading = v; }), true));
                    const statsWrap = document.createElement('div');
                    statsWrap.className = 'block-item__full';
                    const stats = Array.isArray(block.items) ? block.items : (block.items = []);
                    stats.forEach((st, sIdx) => {
                        const row = document.createElement('div');
                        row.className = 'block-mini-row';
                        row.appendChild(makeInput(st.value, 'Ex. +45 %', (v) => { st.value = v; }));
                        row.appendChild(makeInput(st.label, 'Ex. vues sur TikTok', (v) => { st.label = v; }));
                        const rem = document.createElement('button');
                        rem.type = 'button';
                        rem.className = 'admin-btn admin-btn--danger admin-btn--sm';
                        rem.textContent = '×';
                        rem.addEventListener('click', () => {
                            stats.splice(sIdx, 1);
                            syncHidden();
                            render();
                        });
                        row.appendChild(rem);
                        statsWrap.appendChild(row);
                    });
                    if (stats.length < 4) {
                        const addStat = document.createElement('button');
                        addStat.type = 'button';
                        addStat.className = 'admin-btn admin-btn--sm';
                        addStat.textContent = '+ Ajouter un chiffre';
                        addStat.addEventListener('click', () => {
                            stats.push({ value: '', label: '' });
                            syncHidden();
                            render();
                        });
                        statsWrap.appendChild(addStat);
                    }
                    body.appendChild(statsWrap);
                } else if (block.type === 'before_after') {
                    body.appendChild(makeField('Titre (optionnel)', makeInput(block.heading, '', (v) => { block.heading = v; }), true));
                    body.appendChild(makeField('Libellé gauche', makeInput(block.beforeLabel, 'Avant', (v) => { block.beforeLabel = v; })));
                    body.appendChild(makeField('Libellé droite', makeInput(block.afterLabel, 'Après', (v) => { block.afterLabel = v; })));
                    body.appendChild(makeMediaControl('Image Avant', block.beforeImage, (v) => { block.beforeImage = v; }));
                    body.appendChild(makeMediaControl('Image Après', block.afterImage, (v) => { block.afterImage = v; }));
                } else if (block.type === 'media_cta') {
                    body.appendChild(makeField('Type', makeSelect(block.mode, [['cta', 'Bouton d’action'], ['video', 'Vidéo MP4 locale']], (v) => {
                        block.mode = v;
                        render();
                    }), true));
                    if (block.mode === 'video') {
                        body.appendChild(makeField('Chemin vidéo (uploads/...)', makeInput(block.videoPath, 'uploads/projets/pub-caudalie.mp4', (v) => { block.videoPath = v; })));
                        body.appendChild(makeField('Légende', makeInput(block.videoCaption, '', (v) => { block.videoCaption = v; })));
                    } else {
                        body.appendChild(makeField('Texte du bouton', makeInput(block.ctaLabel, 'Ex. Voir le dossier', (v) => { block.ctaLabel = v; })));
                        body.appendChild(makeField('Lien (https:// ou /...)', makeInput(block.ctaUrl, 'https://...', (v) => { block.ctaUrl = v; })));
                        body.appendChild(makeField('Texte d’accompagnement (optionnel)', makeInput(block.ctaText, '', (v) => { block.ctaText = v; }), true));
                    }
                } else if (block.type === 'divider') {
                    body.appendChild(makeField('Style du séparateur', makeSelect(block.style, [['gold', 'Filet doré'], ['dotted', 'Pointillés fins']], (v) => { block.style = v; }), true));
                }

                card.appendChild(body);
                listEl.appendChild(card);
            });
        };

        builder.querySelectorAll('[data-add-block]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const type = btn.getAttribute('data-add-block');
                if (!type) return;
                blocks.push(createDefaultBlock(type));
                syncHidden();
                render();
            });
        });

        render();
    });
});
