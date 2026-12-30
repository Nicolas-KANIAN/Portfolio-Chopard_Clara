import { handleAdminFetchResponse, openStudioConfirm } from './controls.js';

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
        case 'media_cta': return { type, mode: 'cta', videoPath: '', videoCaption: '', captionTrack: '', transcript: '', ctaLabel: '', ctaUrl: '', ctaText: '' };
        default: return { type: 'divider', style: 'gold' };
    }
};

export function initBlockBuilder() {
    const mediaListUrl = document.body.getAttribute('data-media-list-url') || '';
    const resolvedUrlByPath = new Map();
    let mediaIndexPromise = null;

    const resolveBlockMediaUrl = (rawPath) => {
        if (!rawPath) return '';
        if (rawPath.startsWith('blob:') || rawPath.startsWith('http://') || rawPath.startsWith('https://')) {
            return rawPath;
        }
        const norm = rawPath.replace(/^\/+/, '');
        if (norm.startsWith('uploads/')) return `/${norm}`;
        return resolvedUrlByPath.get(norm) || '';
    };

    const ensureMediaIndexLoaded = (onReady) => {
        if (!mediaListUrl) return;
        if (!mediaIndexPromise) {
            mediaIndexPromise = fetch(mediaListUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then((res) => handleAdminFetchResponse(res))
                .then(({ sessionExpired, data }) => {
                    if (sessionExpired || !Array.isArray(data?.items)) {
                        mediaIndexPromise = null;
                        return;
                    }
                    data.items.forEach((item) => {
                        if (item?.path && item?.url) {
                            resolvedUrlByPath.set(String(item.path).replace(/^\/+/, ''), item.url);
                        }
                    });
                })
                .catch(() => {
                    mediaIndexPromise = null;
                });
        }
        mediaIndexPromise.then(() => {
            if (typeof onReady === 'function') onReady();
        });
    };

    const openMediaModal = (cb) => {
        if (typeof window.__portfolioOpenMediaModal === 'function') {
            window.__portfolioOpenMediaModal((item) => {
                if (item?.path && item?.url) {
                    resolvedUrlByPath.set(String(item.path).replace(/^\/+/, ''), item.url);
                }
                cb(item);
            });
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

        let collapsed = new WeakSet();
        let dragIndex = null;
        let fieldIdSeq = 0;

        const syncHidden = () => {
            hiddenInput.value = JSON.stringify(blocks);
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        };

        const makeField = (labelText, control, full = false) => {
            const wrap = document.createElement('div');
            wrap.className = full ? 'admin-field block-item__full' : 'admin-field';
            const label = document.createElement('label');
            label.textContent = labelText;
            if (control && (control.tagName === 'INPUT' || control.tagName === 'TEXTAREA' || control.tagName === 'SELECT')) {
                if (!control.id) {
                    fieldIdSeq += 1;
                    control.id = `bb-field-${fieldIdSeq}`;
                }
                label.htmlFor = control.id;
            }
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

        const hasBlockContent = (block) => {
            if (!block || typeof block !== 'object') return false;
            if (block.type === 'divider') return false;
            const textFields = ['heading', 'body', 'image', 'caption', 'text', 'author', 'beforeImage', 'afterImage', 'videoPath', 'ctaLabel', 'ctaUrl', 'ctaText'];
            if (textFields.some((k) => String(block[k] || '').trim() !== '')) return true;
            if (Array.isArray(block.items) && block.items.some((it) => it && (it.src || it.value || it.label))) return true;
            return false;
        };

        const shortFileName = (path) => {
            if (!path) return 'Aucune image sélectionnée';
            const clean = String(path).replace(/\\/g, '/');
            return clean.split('/').pop() || clean;
        };

        const makeMediaControl = (labelText, currentPath, onPick, full = false) => {
            const wrap = document.createElement('div');
            wrap.className = full ? 'admin-field block-item__full' : 'admin-field';
            const label = document.createElement('label');
            label.textContent = labelText;
            wrap.appendChild(label);

            const box = document.createElement('div');
            box.className = 'block-media-box';

            const img = document.createElement('img');
            img.alt = '';
            img.className = 'block-media-box__thumb';
            if (currentPath) {
                const resolved = resolveBlockMediaUrl(currentPath);
                if (resolved) {
                    img.src = resolved;
                } else {
                    img.hidden = true;
                    ensureMediaIndexLoaded(() => {
                        const lazyUrl = resolveBlockMediaUrl(currentPath);
                        if (lazyUrl) {
                            img.src = lazyUrl;
                            img.hidden = false;
                        }
                    });
                }
            } else {
                img.hidden = true;
            }

            const meta = document.createElement('div');
            meta.className = 'block-media-box__meta';

            const nameEl = document.createElement('span');
            nameEl.className = 'block-media-box__name';
            nameEl.textContent = shortFileName(currentPath);
            meta.appendChild(nameEl);

            const actionsRow = document.createElement('div');
            actionsRow.className = 'admin-row__actions admin-row__actions--start';

            const pickBtn = document.createElement('button');
            pickBtn.type = 'button';
            pickBtn.className = 'btn-secondary admin-btn--sm';
            pickBtn.textContent = currentPath ? 'Changer' : 'Choisir dans la médiathèque';
            pickBtn.addEventListener('click', () => {
                openMediaModal((item) => {
                    onPick(item.path);
                    syncHidden();
                    render();
                });
            });
            actionsRow.appendChild(pickBtn);

            if (currentPath) {
                const clearBtn = document.createElement('button');
                clearBtn.type = 'button';
                clearBtn.className = 'btn-ghost admin-btn--sm';
                clearBtn.textContent = 'Retirer';
                clearBtn.addEventListener('click', () => {
                    onPick('');
                    syncHidden();
                    render();
                });
                actionsRow.appendChild(clearBtn);
            }

            meta.appendChild(actionsRow);
            box.appendChild(img);
            box.appendChild(meta);
            wrap.appendChild(box);
            return wrap;
        };

        const render = () => {
            listEl.textContent = '';
            if (emptyEl) emptyEl.hidden = blocks.length > 0;

            blocks.forEach((block, idx) => {
                const card = document.createElement('div');
                card.className = collapsed.has(block) ? 'block-item is-collapsed' : 'block-item';
                card.draggable = false;

                card.addEventListener('dragstart', (e) => {
                    if (!card.draggable) {
                        e.preventDefault();
                        return;
                    }
                    dragIndex = idx;
                    card.classList.add('is-dragging');
                });
                card.addEventListener('dragend', () => {
                    dragIndex = null;
                    card.draggable = false;
                    card.classList.remove('is-dragging');
                });
                card.addEventListener('dragover', (e) => e.preventDefault());
                card.addEventListener('drop', (e) => {
                    e.preventDefault();
                    if (dragIndex === null || dragIndex === idx) return;
                    const [moved] = blocks.splice(dragIndex, 1);
                    blocks.splice(idx, 0, moved);
                    syncHidden();
                    render();
                });

                const head = document.createElement('div');
                head.className = 'block-item__head';
                head.addEventListener('pointerdown', (e) => {
                    if (e.target.closest('button, a, input, select, textarea')) {
                        card.draggable = false;
                        return;
                    }
                    card.draggable = true;
                });
                head.addEventListener('pointerup', () => {
                    card.draggable = false;
                });

                const title = document.createElement('span');
                title.className = 'block-item__title';
                title.textContent = `${idx + 1}. ${BLOCK_LABELS[block.type] || block.type}`;

                const actions = document.createElement('div');
                actions.className = 'block-item__actions';

                const addBtn = (txt, label, onClick, extra = 'btn-secondary', disabled = false) => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = `${extra} admin-btn--sm`.trim();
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
                }, 'btn-icon', idx === 0);

                addBtn('↓', 'Descendre le bloc', () => {
                    [blocks[idx + 1], blocks[idx]] = [blocks[idx], blocks[idx + 1]];
                    syncHidden();
                    render();
                }, 'btn-icon', idx === blocks.length - 1);

                addBtn('Dupliquer', 'Dupliquer le bloc', () => {
                    blocks.splice(idx + 1, 0, JSON.parse(JSON.stringify(block)));
                    syncHidden();
                    render();
                });

                addBtn(collapsed.has(block) ? 'Déplier' : 'Replier', 'Replier ou déplier', () => {
                    if (collapsed.has(block)) collapsed.delete(block);
                    else collapsed.add(block);
                    render();
                });

                addBtn('Supprimer', 'Supprimer le bloc', async () => {
                    if (hasBlockContent(block)) {
                        const choice = await openStudioConfirm({
                            title: 'Supprimer ce bloc ?',
                            message: `Le bloc « ${BLOCK_LABELS[block.type] || block.type} » contient déjà du texte ou une image. Voulez-vous vraiment le retirer ?`,
                            primaryLabel: 'Supprimer le bloc',
                            primaryDanger: true,
                            cancelLabel: 'Annuler',
                        });
                        if (choice !== 'primary') return;
                    }
                    blocks.splice(idx, 1);
                    collapsed.delete(block);
                    syncHidden();
                    render();
                }, 'btn-danger');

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
                        const nameBadge = document.createElement('span');
                        nameBadge.className = 'block-media-box__name';
                        nameBadge.textContent = shortFileName(it.src);
                        const capIn = makeInput(it.caption, 'Légende (optionnel)', (v) => { it.caption = v; });
                        const pick = document.createElement('button');
                        pick.type = 'button';
                        pick.className = 'btn-secondary admin-btn--sm';
                        pick.textContent = 'Changer';
                        pick.addEventListener('click', () => {
                            openMediaModal((m) => {
                                it.src = m.path;
                                nameBadge.textContent = shortFileName(m.path);
                                syncHidden();
                            });
                        });
                        const rem = document.createElement('button');
                        rem.type = 'button';
                        rem.className = 'btn-danger admin-btn--sm';
                        rem.textContent = '×';
                        rem.setAttribute('aria-label', 'Retirer cette image de la galerie');
                        rem.addEventListener('click', () => {
                            items.splice(itemIdx, 1);
                            syncHidden();
                            render();
                        });
                        row.appendChild(nameBadge);
                        row.appendChild(capIn);
                        row.appendChild(pick);
                        row.appendChild(rem);
                        itemsWrap.appendChild(row);
                    });
                    const addImg = document.createElement('button');
                    addImg.type = 'button';
                    addImg.className = 'btn-secondary admin-btn--sm';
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
                        rem.className = 'btn-danger admin-btn--sm';
                        rem.setAttribute('aria-label', 'Supprimer ce chiffre clé');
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
                        addStat.className = 'btn-secondary admin-btn--sm';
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
                        body.appendChild(makeField('Sous-titres WebVTT (optionnel)', makeInput(block.captionTrack, 'uploads/projets/sous-titres.vtt', (v) => { block.captionTrack = v; }), true));
                        body.appendChild(makeField('Transcription textuelle (optionnelle)', makeTextarea(block.transcript, 'Texte intégral de la vidéo pour l’accessibilité…', (v) => { block.transcript = v; }), true));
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

        builder.addEventListener('studio:blocks-restore', () => {
            try {
                const parsed = JSON.parse(hiddenInput.value || '[]');
                blocks = Array.isArray(parsed) ? parsed : [];
            } catch {
                blocks = [];
            }
            collapsed = new WeakSet();
            render();
        });

        render();
    });
}
