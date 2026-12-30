const PREVIEW_COLLAPSED_KEY = 'studio_admin_preview_collapsed';
const PREVIEW_SPLIT_KEY = 'studio_admin_split_percent';
const DESKTOP_VIRTUAL_WIDTH = 1280;

const PAGE_LABELS = {
    '/': 'Accueil',
    '/en-cuisine': 'En cuisine',
    '/a-la-carte': 'À la carte',
    '/le-parcours': 'Le parcours',
    '/la-reservation': 'La réservation',
    '/mentions-legales': 'Mentions légales',
};

const withAdminPreviewParam = (rawUrl) => {
    if (!rawUrl || rawUrl.startsWith('blob:') || rawUrl.includes('/admin/cv/apercu')) return rawUrl;
    try {
        const u = new URL(rawUrl, window.location.origin);
        u.searchParams.set('admin_preview', '1');
        return `${u.pathname}${u.search}${u.hash}`;
    } catch {
        return rawUrl;
    }
};

const stripAdminPreviewParam = (rawUrl) => {
    if (!rawUrl || rawUrl.startsWith('blob:')) return rawUrl;
    try {
        const u = new URL(rawUrl, window.location.origin);
        u.searchParams.delete('admin_preview');
        return `${u.pathname}${u.search}${u.hash}`;
    } catch {
        return rawUrl;
    }
};

const resolvePageLabel = (rawUrl, explicitLabel = '') => {
    if (explicitLabel && explicitLabel.trim() !== '') return explicitLabel.trim();
    const clean = stripAdminPreviewParam(rawUrl);
    if (!clean) return 'Aperçu';
    try {
        const u = new URL(clean, window.location.origin);
        if (PAGE_LABELS[u.pathname]) return PAGE_LABELS[u.pathname];
        if (u.pathname.startsWith('/a-la-carte/')) return 'Fiche projet';
        return u.pathname;
    } catch {
        return PAGE_LABELS[clean] || clean;
    }
};

const setIframeText = (doc, selector, text) => {
    const el = doc?.querySelector(selector);
    if (el) el.textContent = text;
};

const setIframeParagraphs = (doc, containerSelector, rawText) => {
    const container = doc?.querySelector(containerSelector);
    if (!container) return;
    const parts = rawText.split(/\n\s*\n/).map((s) => s.trim()).filter(Boolean);
    const keepHeading = container.querySelector('h2');
    const keepDivider = container.querySelector('hr');
    container.textContent = '';
    if (keepHeading) container.appendChild(keepHeading);
    if (keepDivider) container.appendChild(keepDivider);
    parts.forEach((part) => {
        const p = doc.createElement('p');
        p.textContent = part;
        container.appendChild(p);
    });
};

const setIframeList = (doc, selector, rawText, itemClass = '') => {
    const list = doc?.querySelector(selector);
    if (!list) return;
    const items = rawText.split('\n').map((s) => s.trim()).filter(Boolean);
    list.textContent = '';
    items.forEach((item) => {
        const li = doc.createElement('li');
        if (itemClass) li.className = itemClass;
        li.textContent = item;
        list.appendChild(li);
    });
};

const setCounterState = (counterEl, len, max) => {
    if (!counterEl) return;
    counterEl.textContent = `${len} / ${max}`;
    counterEl.classList.remove('is-ok', 'is-warn', 'is-over');
    if (len === 0) return;
    if (len <= Math.floor(max * 0.9)) {
        counterEl.classList.add('is-ok');
    } else if (len <= max) {
        counterEl.classList.add('is-warn');
    } else {
        counterEl.classList.add('is-over');
    }
};

const parseAdminUrls = () => {
    try {
        return JSON.parse(document.body.getAttribute('data-admin-urls') || '{}');
    } catch {
        return {};
    }
};

const PHOTO_FIELD_TO_EDITABLE_KEY = {
    bio_img_dish: 'bio-img-dish',
    bio_img_portrait: 'bio-img-portrait',
    bio_img_spices: 'bio-img-spices',
    about_intro_photo: 'about-intro-photo',
    hat_image_0: 'hat-img-0',
    hat_image_1: 'hat-img-1',
    hl_image: 'hl-image',
};

const resolveEditableKeyFromElement = (el) => {
    if (!el) return '';
    const name = el.getAttribute?.('name') || '';
    if (name && PHOTO_FIELD_TO_EDITABLE_KEY[name]) return PHOTO_FIELD_TO_EDITABLE_KEY[name];
    return name || el.id || '';
};

const highlightAndFocusField = (fieldEl) => {
    if (!fieldEl) return false;
    const container = fieldEl.closest('.admin-photo-card, .admin-field, .seo-group, .admin-row') || fieldEl;
    container.scrollIntoView({ behavior: 'smooth', block: 'center' });
    container.classList.remove('studio-field-highlight');
    void container.offsetWidth;
    container.classList.add('studio-field-highlight');
    const isHiddenInput = fieldEl.tagName === 'INPUT' && fieldEl.type === 'hidden';
    const focusTarget = isHiddenInput
        ? container.querySelector('[data-open-media-picker], button:not([hidden]):not([disabled]), a[href]')
        : (typeof fieldEl.focus === 'function' ? fieldEl : null);
    if (focusTarget && typeof focusTarget.focus === 'function') {
        window.setTimeout(() => focusTarget.focus({ preventScroll: true }), 180);
    }
    window.setTimeout(() => container.classList.remove('studio-field-highlight'), 2200);
    return true;
};

const resolveFieldByKey = (key) => {
    if (!key) return null;
    return document.getElementById(key)
        || document.querySelector(`[name="${key}"]`)
        || document.querySelector(`[data-editable-row="${key}"]`)
        || document.querySelector(`[data-seo-group="${key}"]`);
};

export function initAdminPreview() {
    const split = document.querySelector('.studio-split');
    const panel = document.querySelector('[data-studio-preview]');
    const toggleBtn = document.querySelector('[data-preview-drawer-open]');
    const closeDrawerBtn = document.querySelector('[data-preview-drawer-close]');
    const backdrop = document.querySelector('[data-preview-backdrop]');
    const adminUrls = parseAdminUrls();

    const labelOpen = toggleBtn?.getAttribute('data-label-open') || 'Afficher l’aperçu';
    const labelClose = toggleBtn?.getAttribute('data-label-close') || 'Masquer l’aperçu';

    const syncToggleButtonUI = (isVisible) => {
        if (!toggleBtn) return;
        toggleBtn.setAttribute('aria-pressed', isVisible ? 'true' : 'false');
        toggleBtn.setAttribute('aria-expanded', isVisible ? 'true' : 'false');
        toggleBtn.textContent = isVisible ? labelClose : labelOpen;
    };

    const toggleDrawerMobile = (open) => {
        if (!panel) return;
        panel.classList.toggle('is-open', open);
        backdrop?.classList.toggle('is-open', open);
        syncToggleButtonUI(open);
    };

    // État initial desktop (replié/déplié mémorisé) vs mobile/tablette (tiroir fermé par défaut)
    if (split && panel) {
        if (window.innerWidth >= 1280) {
            const savedCollapsed = localStorage.getItem(PREVIEW_COLLAPSED_KEY) === '1';
            split.classList.toggle('is-preview-collapsed', savedCollapsed);
            syncToggleButtonUI(!savedCollapsed);
        } else {
            syncToggleButtonUI(panel.classList.contains('is-open'));
        }
    }

    // Ouverture explicite depuis d'autres modules (sans bascule aveugle)
    window.addEventListener('studio:open-drawer', () => {
        if (window.innerWidth < 1280) {
            toggleDrawerMobile(true);
        } else if (split?.classList.contains('is-preview-collapsed')) {
            split.classList.remove('is-preview-collapsed');
            syncToggleButtonUI(true);
        }
    });

    // Mise à jour .is-active sur les onglets ancres (ex. Apparence : Palette / Google)
    const anchorTabs = Array.from(document.querySelectorAll('[data-anchor-tab]'));
    anchorTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            anchorTabs.forEach((t) => t.classList.toggle('is-active', t === tab));
        });
    });

    // Focus automatique au chargement via ?focus=<key>
    const focusParam = new URLSearchParams(window.location.search).get('focus');
    if (focusParam) {
        const target = resolveFieldByKey(focusParam);
        if (target) {
            window.setTimeout(() => highlightAndFocusField(target), 220);
        }
    }

    if (!panel) return;

    const iframe = panel.querySelector('[data-preview-iframe]');
    const viewport = panel.querySelector('[data-preview-viewport]');
    const pageNameEl = panel.querySelector('[data-preview-page-name]') || panel.querySelector('[data-preview-url]');
    const urlLabelEl = panel.querySelector('[data-preview-url]');
    const externalLink = panel.querySelector('[data-preview-open-tab]');
    const refreshBtn = panel.querySelector('[data-preview-refresh]');
    const selectModeBtn = panel.querySelector('[data-preview-select-mode]');
    const statusBar = panel.querySelector('[data-preview-status]');
    const statusText = panel.querySelector('[data-preview-status-text]');

    let selectModeActive = Boolean(selectModeBtn && selectModeBtn.getAttribute('aria-pressed') !== 'false');
    let lastSpotKey = null;
    let lastSpotLabel = '';

    // Barre de statut fixe en bas de l'aperçu (évite tout chevauchement sur la page prévisualisée)
    const setPreviewStatus = (mode, message) => {
        if (!statusBar) return;
        statusBar.classList.remove('is-idle', 'is-hover', 'is-active');
        statusBar.classList.add(`is-${mode}`);
        if (statusText) {
            statusText.textContent = message;
        } else {
            statusBar.textContent = message;
        }
    };

    const restoreIdleOrActiveStatus = () => {
        if (lastSpotLabel) {
            setPreviewStatus('active', `Modification en cours : ${lastSpotLabel}`);
        } else if (selectModeActive) {
            setPreviewStatus('idle', 'Sélection directe active · cliquez sur un élément pour le modifier');
        } else {
            setPreviewStatus('idle', 'Navigation libre dans l’aperçu');
        }
    };

    if (statusBar && selectModeBtn) {
        restoreIdleOrActiveStatus();
    }

    // Résout une URL publique déjà digérée par AssetMapper (ou blob:/uploads/), sans jamais fabriquer /assets/<raw>.
    const resolveInputMediaUrl = (form, fieldName) => {
        if (!form || !fieldName) return '';
        const input = form.querySelector(`[name="${fieldName}"]`);
        if (!input) return '';
        const resolvedAttr = (input.getAttribute('data-resolved-url') || '').trim();
        if (resolvedAttr !== '') return resolvedAttr;
        const fieldWrap = input.closest('[data-media-field]');
        const previewImg = fieldWrap?.querySelector('[data-media-target-preview]');
        const previewSrc = (previewImg?.getAttribute('src') || '').trim();
        if (previewSrc !== '') return previewSrc;
        const raw = (input.value || '').trim().replace(/^\/+/, '');
        if (raw.startsWith('uploads/')) return `/${raw}`;
        return '';
    };

    const setIframeImageSrc = (doc, selector, resolvedUrl) => {
        if (!resolvedUrl) return;
        const img = doc?.querySelector(selector);
        if (!img) return;
        if (img.getAttribute('src') !== resolvedUrl) {
            img.src = resolvedUrl;
        }
    };

    // Aperçu 100 % adaptatif :
    // - Desktop (>= 1280px) : préserve un rendu desktop fluide à 1280px virtuels mis à l'échelle du panneau droit (0 px de vide)
    // - Tablette / Mobile (< 1280px) : largeur naturelle 100 %, échelle 1
    const applyViewportScale = () => {
        if (!viewport || !iframe) return;
        if (viewport.classList.contains('studio-preview__viewport--pdf')) return;
        const containerWidth = viewport.clientWidth;
        const containerHeight = viewport.clientHeight;
        if (containerWidth <= 0 || containerHeight <= 0) return;

        const isDesktop = window.innerWidth >= 1280;
        if (isDesktop && containerWidth < DESKTOP_VIRTUAL_WIDTH) {
            const scale = containerWidth / DESKTOP_VIRTUAL_WIDTH;
            viewport.classList.add('is-adaptive-scaled');
            iframe.style.width = `${DESKTOP_VIRTUAL_WIDTH}px`;
            iframe.style.height = `${Math.ceil(containerHeight / scale)}px`;
            iframe.style.transform = `scale(${scale.toFixed(6)})`;
            iframe.style.transformOrigin = 'top left';
        } else {
            viewport.classList.remove('is-adaptive-scaled');
            iframe.style.width = isDesktop ? `${containerWidth}px` : '100%';
            iframe.style.height = '100%';
            iframe.style.transform = 'none';
            iframe.style.transformOrigin = 'top left';
        }
    };

    if (viewport && iframe && typeof ResizeObserver !== 'undefined') {
        const ro = new ResizeObserver(applyViewportScale);
        ro.observe(viewport);
    }

    window.addEventListener('resize', () => {
        applyViewportScale();
        if (split && panel) {
            if (window.innerWidth >= 1280) {
                syncToggleButtonUI(!split.classList.contains('is-preview-collapsed'));
            } else {
                syncToggleButtonUI(panel.classList.contains('is-open'));
            }
        }
    });
    window.addEventListener('studio:layout-change', () => {
        window.requestAnimationFrame(applyViewportScale);
        window.setTimeout(applyViewportScale, 200);
    });

    toggleBtn?.addEventListener('click', () => {
        if (window.innerWidth >= 1280 && split && panel) {
            const collapsed = split.classList.toggle('is-preview-collapsed');
            syncToggleButtonUI(!collapsed);
            try {
                localStorage.setItem(PREVIEW_COLLAPSED_KEY, collapsed ? '1' : '0');
            } catch {
                // Ignore storage errors
            }
            if (!collapsed) {
                window.requestAnimationFrame(applyViewportScale);
            }
        } else {
            const currentlyOpen = panel?.classList.contains('is-open');
            toggleDrawerMobile(!currentlyOpen);
            if (!currentlyOpen) {
                window.requestAnimationFrame(applyViewportScale);
            }
        }
    });

    closeDrawerBtn?.addEventListener('click', () => toggleDrawerMobile(false));
    backdrop?.addEventListener('click', () => toggleDrawerMobile(false));

    // Séparateur central redimensionnable (desktop >= 1280px)
    const resizer = split?.querySelector('[data-split-resizer]');
    if (split && resizer) {
        const savedPct = Number(localStorage.getItem(PREVIEW_SPLIT_KEY));
        if (!Number.isNaN(savedPct) && savedPct >= 34 && savedPct <= 72) {
            split.style.setProperty('--split-left', `${savedPct}%`);
        }

        let isDragging = false;
        resizer.addEventListener('pointerdown', (event) => {
            if (window.innerWidth < 1280 || split.classList.contains('is-preview-collapsed')) return;
            isDragging = true;
            resizer.classList.add('is-dragging');
            resizer.setPointerCapture(event.pointerId);
            split.classList.add('is-resizing');
        });
        resizer.addEventListener('pointermove', (event) => {
            if (!isDragging) return;
            const rect = split.getBoundingClientRect();
            if (rect.width <= 0) return;
            const pct = Math.min(72, Math.max(34, ((event.clientX - rect.left) / rect.width) * 100));
            split.style.setProperty('--split-left', `${pct.toFixed(1)}%`);
            applyViewportScale();
        });
        const stopDrag = () => {
            if (!isDragging) return;
            isDragging = false;
            resizer.classList.remove('is-dragging');
            split.classList.remove('is-resizing');
            const current = parseFloat(split.style.getPropertyValue('--split-left'));
            if (!Number.isNaN(current)) {
                try {
                    localStorage.setItem(PREVIEW_SPLIT_KEY, String(current.toFixed(1)));
                } catch {
                    // Ignore storage errors
                }
            }
            applyViewportScale();
        };
        resizer.addEventListener('pointerup', stopDrag);
        resizer.addEventListener('pointercancel', stopDrag);
    }

    const loadPreviewUrl = (url, label = '') => {
        if (!iframe || !url) return;
        iframe.src = withAdminPreviewParam(url);
        const resolved = resolvePageLabel(url, label);
        if (pageNameEl) pageNameEl.textContent = resolved;
        if (urlLabelEl && urlLabelEl !== pageNameEl) urlLabelEl.textContent = resolved;
        if (externalLink) externalLink.href = stripAdminPreviewParam(url);
        lastSpotKey = null;
        lastSpotLabel = '';
        restoreIdleOrActiveStatus();
    };

    panel.querySelectorAll('[data-preview-src]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const url = btn.getAttribute('data-preview-src') || '';
            const explicitLabel = btn.getAttribute('data-preview-label') || btn.textContent?.trim() || '';
            loadPreviewUrl(url, explicitLabel);
            panel.querySelectorAll('[data-preview-src]').forEach((b) => b.classList.toggle('is-active', b === btn));
        });
    });

    const defaultPageName = pageNameEl?.textContent?.trim() || 'Accueil';

    const activatePreviewPane = (target) => {
        if (!target) return;
        const panes = panel.querySelectorAll('[data-preview-pane]');
        if (panes.length === 0) return;
        panes.forEach((pane) => {
            pane.hidden = pane.getAttribute('data-preview-pane') !== target;
        });
        panel.querySelectorAll('[data-preview-pane-toggle]').forEach((b) => {
            b.classList.toggle('is-active', b.getAttribute('data-preview-pane-toggle') === target);
        });
        if (document.querySelector('[data-appearance-form]') && pageNameEl) {
            pageNameEl.textContent = target === 'serp' ? 'Résultat Google' : defaultPageName;
        }
        if (target === 'page' || target === 'site') {
            window.setTimeout(applyViewportScale, 40);
        }
    };

    panel.querySelectorAll('[data-preview-pane-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            activatePreviewPane(btn.getAttribute('data-preview-pane-toggle'));
        });
    });

    refreshBtn?.addEventListener('click', () => {
        if (!iframe) return;
        try {
            iframe.contentWindow?.location.reload();
        } catch {
            iframe.src = iframe.src;
        }
    });

    // Exposition pour reorder.js
    window.__portfolioRefreshPreview = () => {
        if (!iframe) return;
        try {
            iframe.contentWindow?.location.reload();
        } catch {
            iframe.src = iframe.src;
        }
    };

    const getIframeDoc = () => {
        try {
            return iframe?.contentDocument || null;
        } catch {
            return null;
        }
    };

    // Surbrillance éditoriale Gauche -> Droite + libellé déporté dans la barre de statut
    const spotlightInIframe = (key, flash = true) => {
        const doc = getIframeDoc();
        if (!doc || !key) return;
        doc.querySelectorAll('.studio-spotlight').forEach((el) => {
            el.classList.remove('studio-spotlight', 'studio-spotlight--flash');
        });
        const target = doc.querySelector(`[data-editable-key="${key}"]`);
        if (!target) return;

        lastSpotKey = key;
        lastSpotLabel = target.getAttribute('data-editable-label') || key;
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        target.classList.add('studio-spotlight');
        if (flash) {
            void target.offsetWidth;
            target.classList.add('studio-spotlight--flash');
        }
        setPreviewStatus('active', `Modification en cours : ${lastSpotLabel}`);
    };

    // Mode Sélection directe (Droite -> Gauche)
    const applySelectModeToIframe = () => {
        const doc = getIframeDoc();
        if (!doc?.body) return;
        doc.body.classList.toggle('studio-select-mode', selectModeActive);
    };

    selectModeBtn?.addEventListener('click', () => {
        selectModeActive = !selectModeActive;
        selectModeBtn.setAttribute('aria-pressed', selectModeActive ? 'true' : 'false');
        selectModeBtn.classList.toggle('is-active', selectModeActive);
        applySelectModeToIframe();
        restoreIdleOrActiveStatus();
    });

    const navigateToEditable = (key, targetSpec) => {
        if (!targetSpec) return;
        const [type, value] = targetSpec.split(':');
        if (type === 'contents' && adminUrls.contents) {
            window.location.href = `${adminUrls.contents}?onglet=${encodeURIComponent(value || 'accueil')}&focus=${encodeURIComponent(key)}`;
        } else if (type === 'project' && adminUrls.projectEdit && value) {
            window.location.href = adminUrls.projectEdit.replace('__ID__', encodeURIComponent(value));
        } else if (type === 'journey' && adminUrls.journeyEdit && value) {
            window.location.href = adminUrls.journeyEdit.replace('__ID__', encodeURIComponent(value));
        } else if (type === 'appearance' && adminUrls.appearance) {
            window.location.href = `${adminUrls.appearance}?focus=${encodeURIComponent(key)}`;
        }
    };

    const bindIframeInteractiveClick = (doc) => {
        if (!doc || doc.body?.dataset.studioBound === '1') return;
        if (doc.body) doc.body.dataset.studioBound = '1';

        doc.addEventListener('submit', (event) => {
            if (selectModeActive) {
                event.preventDefault();
            }
        });

        doc.addEventListener('mouseover', (event) => {
            if (!selectModeActive) return;
            const editable = event.target.closest?.('[data-editable-key]');
            if (!editable) return;
            const label = editable.getAttribute('data-editable-label') || editable.getAttribute('data-editable-key') || '';
            if (label) {
                setPreviewStatus('hover', `Cliquer pour modifier : ${label}`);
            }
        });

        doc.addEventListener('mouseout', (event) => {
            if (!selectModeActive) return;
            const editable = event.target.closest?.('[data-editable-key]');
            if (!editable) return;
            const related = event.relatedTarget?.closest?.('[data-editable-key]');
            if (related === editable) return;
            restoreIdleOrActiveStatus();
        });

        doc.addEventListener('click', (event) => {
            if (!selectModeActive) return;
            const editable = event.target.closest('[data-editable-key]');
            if (!editable) return;

            event.preventDefault();
            event.stopPropagation();

            const key = editable.getAttribute('data-editable-key') || '';
            const targetSpec = editable.getAttribute('data-editable-target') || '';

            const localTarget = resolveFieldByKey(key);
            if (localTarget) {
                if (localTarget.matches('[data-editable-row]')) {
                    document.querySelectorAll('.admin-row.is-preview-active').forEach((r) => r.classList.remove('is-preview-active'));
                    localTarget.classList.add('is-preview-active');
                    localTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    spotlightInIframe(key, true);
                } else {
                    highlightAndFocusField(localTarget);
                    spotlightInIframe(key, true);
                }
                if (window.innerWidth < 1280) {
                    toggleDrawerMobile(false);
                }
                return;
            }

            navigateToEditable(key, targetSpec);
        }, true);

        doc.addEventListener('dblclick', (event) => {
            if (!selectModeActive) return;
            const editable = event.target.closest('[data-editable-key]');
            if (!editable) return;
            event.preventDefault();
            const key = editable.getAttribute('data-editable-key') || '';
            const targetSpec = editable.getAttribute('data-editable-target') || '';
            navigateToEditable(key, targetSpec);
        }, true);
    };

    // Clic & survol sur les lignes des listes Projets / Le parcours
    document.querySelectorAll('[data-preview-load]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const url = btn.getAttribute('data-preview-load') || '';
            const title = btn.getAttribute('data-preview-title') || '';
            const row = btn.closest('.admin-row');
            const rowKey = row?.getAttribute('data-editable-row') || '';
            loadPreviewUrl(url, title);
            document.querySelectorAll('.admin-row.is-preview-active').forEach((r) => r.classList.remove('is-preview-active'));
            row?.classList.add('is-preview-active');
            if (rowKey) {
                lastSpotKey = rowKey;
                lastSpotLabel = title;
                if (title) setPreviewStatus('active', `Modification en cours : ${title}`);
            }
            if (window.innerWidth < 1280) {
                toggleDrawerMobile(true);
            }
        });
    });

    document.querySelectorAll('[data-editable-row]').forEach((row) => {
        row.addEventListener('mouseenter', () => {
            const key = row.getAttribute('data-editable-row') || '';
            if (key) spotlightInIframe(key, false);
        });
    });

    let contentsEdited = false;
    let appearanceEdited = false;

    const syncAppearanceToIframe = () => {
        const form = document.querySelector('[data-appearance-form]');
        const doc = getIframeDoc();
        if (!form || !doc?.body) return;

        const theme = form.querySelector('input[name="theme"]:checked')?.value || 'bordeaux';
        const accent = form.querySelector('select[name="accent"]')?.value || 'default';
        const showSkills = form.querySelector('input[name="showSkillsSection"]')?.checked ?? true;
        const showNextSteps = form.querySelector('input[name="showNextStepsSection"]')?.checked ?? true;

        Array.from(doc.body.classList).forEach((cls) => {
            if (cls.startsWith('theme-') || cls.startsWith('accent-')) {
                doc.body.classList.remove(cls);
            }
        });
        if (theme !== 'bordeaux') doc.body.classList.add(`theme-${theme}`);
        if (accent !== 'default') doc.body.classList.add(`accent-${accent}`);

        const skillsSection = doc.querySelector('[data-editable-section="skills"]') || doc.querySelector('#skills-title')?.closest('section');
        if (skillsSection) skillsSection.hidden = !showSkills;

        const nextStepsSection = doc.querySelector('[data-editable-section="next-steps"]') || doc.querySelector('section.next-steps');
        if (nextStepsSection) nextStepsSection.hidden = !showNextSteps;
    };

    const syncContentsToIframe = () => {
        const form = document.querySelector('[data-contents-form]');
        const doc = getIframeDoc();
        if (!form || !doc) return;
        const val = (name) => form.querySelector(`[name="${name}"]`)?.value ?? '';
        const tab = form.getAttribute('data-contents-tab') || '';

        if (tab === 'accueil') {
            setIframeText(doc, '.hero__eyebrow', val('hero_eyebrow'));
            setIframeText(doc, '.hero__title', val('hero_title'));
            setIframeText(doc, '.hero__subtitle', val('hero_subtitle'));
            setIframeText(doc, '.hero__lead', val('hero_lead'));
            setIframeText(doc, '.hero__meta', val('status_hero_meta'));
            setIframeText(doc, '#bio-title', val('bio_title'));
            setIframeParagraphs(doc, '.bio-content__card', val('bio_paragraphs'));

            ['dish', 'portrait', 'spices'].forEach((key) => {
                setIframeImageSrc(doc, `.bio-mosaic__frame--${key} img`, resolveInputMediaUrl(form, `bio_img_${key}`));
            });

            const skillCards = doc.querySelectorAll('.skills-card');
            [0, 1].forEach((idx) => {
                const card = skillCards[idx];
                if (!card) return;
                const h3 = card.querySelector('.skills-card__title');
                if (h3) h3.textContent = val(`skill_title_${idx}`);
                const ul = card.querySelector('.skills-list');
                if (ul) {
                    ul.textContent = '';
                    val(`skill_items_${idx}`).split('\n').map((s) => s.trim()).filter(Boolean).forEach((txt) => {
                        const li = doc.createElement('li');
                        li.className = 'skills-list__item';
                        li.textContent = txt;
                        ul.appendChild(li);
                    });
                }
            });
        } else if (tab === 'cuisine') {
            setIframeText(doc, '.page-hero__subtitle', val('about_subtitle'));
            setIframeParagraphs(doc, '.about-intro__panel', val('about_presentation'));
            setIframeImageSrc(doc, '.about-intro__photo img', resolveInputMediaUrl(form, 'about_intro_photo'));

            const hatCards = doc.querySelectorAll('.hat-card');
            [0, 1].forEach((idx) => {
                const card = hatCards[idx];
                if (!card) return;
                const h3 = card.querySelector('h3');
                const p = card.querySelector('p');
                if (h3 && form.querySelector(`[name="hat_title_${idx}"]`)) h3.textContent = val(`hat_title_${idx}`);
                if (p && form.querySelector(`[name="hat_text_${idx}"]`)) p.textContent = val(`hat_text_${idx}`);
                const hatImg = card.querySelector('img');
                const resolvedHat = resolveInputMediaUrl(form, `hat_image_${idx}`);
                if (hatImg && resolvedHat && hatImg.getAttribute('src') !== resolvedHat) {
                    hatImg.src = resolvedHat;
                }
            });

            if (doc.querySelector('[data-editable-key="passions"]')) setIframeList(doc, '[data-editable-key="passions"]', val('passions'));
            if (doc.querySelector('[data-editable-key="qualities"]')) setIframeList(doc, '[data-editable-key="qualities"]', val('qualities'), 'tag-item');
            if (doc.querySelector('[data-editable-key="values"]')) setIframeList(doc, '[data-editable-key="values"]', val('values'));
            if (doc.querySelector('[data-editable-key="technical_skills"]')) setIframeList(doc, '[data-editable-key="technical_skills"]', val('technical_skills'));
        } else if (tab === 'coordonnees') {
            setIframeText(doc, '#highlight-exp-title', val('hl_title'));
            setIframeText(doc, '.highlight-exp__quote', val('hl_quote'));
            setIframeText(doc, '[data-editable-key="hl_description"]', val('hl_description'));
            setIframeText(doc, '[data-editable-key="hl_badge"]', `${val('hl_badge')} · ${val('hl_period')}`);
            setIframeText(doc, '[data-editable-key="contact_city"]', val('contact_city'));
            setIframeText(doc, '[data-editable-key="contact_mobility"]', val('contact_mobility'));
            setIframeImageSrc(doc, '.highlight-collage__main img', resolveInputMediaUrl(form, 'hl_image'));
        }
    };

    const initLoadedIframe = () => {
        const doc = getIframeDoc();
        applyViewportScale();
        if (!doc) return;
        applySelectModeToIframe();
        bindIframeInteractiveClick(doc);
        // Ne jamais écraser le HTML/les images AssetMapper rendus par Symfony avant une vraie modification utilisateur
        if (appearanceEdited) syncAppearanceToIframe();
        if (contentsEdited) syncContentsToIframe();
        if (lastSpotKey) {
            spotlightInIframe(lastSpotKey, false);
        } else if (focusParam) {
            spotlightInIframe(focusParam, true);
        }
    };

    iframe?.addEventListener('load', initLoadedIframe);
    const initialIframeDoc = getIframeDoc();
    if (initialIframeDoc?.readyState === 'complete' && initialIframeDoc.body && initialIframeDoc.location?.href !== 'about:blank') {
        initLoadedIframe();
    }

    // Liaisons temps réel + surbrillance Gauche -> Droite
    const bindSpotlightFields = (form) => {
        if (!form) return;
        form.addEventListener('focusin', (event) => {
            const key = resolveEditableKeyFromElement(event.target);
            if (key) spotlightInIframe(key, true);
        });
        form.addEventListener('input', (event) => {
            const key = resolveEditableKeyFromElement(event.target);
            if (key) spotlightInIframe(key, true);
        });
        form.addEventListener('change', (event) => {
            const key = resolveEditableKeyFromElement(event.target);
            if (key) spotlightInIframe(key, true);
        });
    };

    const appearanceForm = document.querySelector('[data-appearance-form]');
    if (appearanceForm) {
        const handleAppearanceChange = (event) => {
            appearanceEdited = true;
            syncAppearanceToIframe();
            if (!event.target.closest?.('[data-seo-group]')) {
                activatePreviewPane('site');
            }
        };
        appearanceForm.addEventListener('input', handleAppearanceChange);
        appearanceForm.addEventListener('change', handleAppearanceChange);
    }

    const contentsForm = document.querySelector('[data-contents-form]');
    if (contentsForm) {
        const handleContentsChange = () => {
            contentsEdited = true;
            syncContentsToIframe();
        };
        contentsForm.addEventListener('input', handleContentsChange);
        contentsForm.addEventListener('change', handleContentsChange);
        bindSpotlightFields(contentsForm);
    }

    // Simulateur Google SERP temps réel (/admin/apparence)
    const serpTitle = panel.querySelector('[data-serp-title]');
    const serpDesc = panel.querySelector('[data-serp-desc]');
    const serpUrl = panel.querySelector('[data-serp-url]');
    const serpPageLabel = panel.querySelector('[data-serp-page-label]');
    const seoGroups = Array.from(document.querySelectorAll('[data-seo-group]'));

    const updateSerpForGroup = (group, shouldSwitchPane = false) => {
        if (!group) return;
        const pageKey = group.getAttribute('data-seo-group') || 'home';
        const pageName = group.getAttribute('data-seo-label') || pageKey;
        const defaultUrl = group.getAttribute('data-seo-url') || '/';
        const defaultTitle = group.getAttribute('data-seo-default-title') || '';
        const defaultDesc = group.getAttribute('data-seo-default-desc') || '';

        const titleInput = group.querySelector(`[name="seo_title_${pageKey}"]`);
        const descInput = group.querySelector(`[name="seo_desc_${pageKey}"]`);

        const titleVal = (titleInput?.value || '').trim();
        const descVal = (descInput?.value || '').trim();

        setCounterState(group.querySelector('[data-counter="title"]'), titleVal.length, 60);
        setCounterState(group.querySelector('[data-counter="desc"]'), descVal.length, 155);

        seoGroups.forEach((g) => g.classList.toggle('is-active', g === group));
        if (serpPageLabel) serpPageLabel.textContent = pageName;
        if (serpUrl) serpUrl.textContent = `https://portfolio.chopard-clara.fr${defaultUrl}`;
        if (serpTitle) serpTitle.textContent = titleVal || defaultTitle;
        if (serpDesc) serpDesc.textContent = descVal || defaultDesc;
        if (shouldSwitchPane) {
            activatePreviewPane('serp');
        }
    };

    seoGroups.forEach((group, index) => {
        const pageKey = group.getAttribute('data-seo-group') || 'home';
        const titleInput = group.querySelector(`[name="seo_title_${pageKey}"]`);
        const descInput = group.querySelector(`[name="seo_desc_${pageKey}"]`);
        [titleInput, descInput].forEach((input) => {
            input?.addEventListener('focus', () => updateSerpForGroup(group, true));
            input?.addEventListener('input', () => updateSerpForGroup(group, true));
        });
        group.addEventListener('click', () => updateSerpForGroup(group, true));
        setCounterState(group.querySelector('[data-counter="title"]'), (titleInput?.value || '').trim().length, 60);
        setCounterState(group.querySelector('[data-counter="desc"]'), (descInput?.value || '').trim().length, 155);
        if (index === 0) updateSerpForGroup(group, false);
    });

    // Aperçu CV PDF local (URL.createObjectURL) avant publication sur /admin/cv
    const cvInput = document.querySelector('[data-cv-file-input]');
    const cvBanner = panel.querySelector('[data-cv-preview-banner]');
    const cvResetBtn = panel.querySelector('[data-cv-reset-preview]');
    let cvBlobUrl = null;
    const originalCvUrl = iframe?.getAttribute('data-original-src') || '';

    if (cvInput && iframe) {
        cvInput.addEventListener('change', () => {
            const file = cvInput.files?.[0];
            if (!file) return;
            if (cvBlobUrl) URL.revokeObjectURL(cvBlobUrl);
            cvBlobUrl = URL.createObjectURL(file);
            iframe.src = cvBlobUrl;
            if (urlLabelEl) urlLabelEl.textContent = file.name;
            if (externalLink) externalLink.href = cvBlobUrl;
            if (cvBanner) cvBanner.hidden = false;
            panel.querySelector('[data-preview-dot]')?.classList.add('studio-preview__dot--draft');
        });

        cvResetBtn?.addEventListener('click', () => {
            cvInput.value = '';
            if (cvBlobUrl) {
                URL.revokeObjectURL(cvBlobUrl);
                cvBlobUrl = null;
            }
            if (originalCvUrl) {
                iframe.src = originalCvUrl;
                if (externalLink) externalLink.href = originalCvUrl;
            }
            if (urlLabelEl) urlLabelEl.textContent = 'CV-Clara-Chopard.pdf';
            if (cvBanner) cvBanner.hidden = true;
            panel.querySelector('[data-preview-dot]')?.classList.remove('studio-preview__dot--draft');
            const filesList = document.querySelector('[data-dropzone-files]');
            if (filesList) {
                filesList.textContent = '';
                filesList.hidden = true;
            }
        });
    }

    // Aperçu live carte sur formulaires Projet & Parcours
    const liveCard = panel.querySelector('[data-live-card-preview]');
    const liveForm = document.querySelector('[data-live-card-form]');
    if (liveCard && liveForm) {
        const updateLiveCard = () => {
            const val = (name) => liveForm.querySelector(`[name="${name}"]`)?.value?.trim() || '';
            const titleEl = liveCard.querySelector('[data-lc-title]');
            const summaryEl = liveCard.querySelector('[data-lc-summary]');
            const badgeEl = liveCard.querySelector('[data-lc-badge]');
            const metaEl = liveCard.querySelector('[data-lc-meta]');
            const imgEl = liveCard.querySelector('[data-lc-img]');
            const bulletsEl = liveCard.querySelector('[data-lc-bullets]');

            if (titleEl) titleEl.textContent = val('title') || 'Titre de votre réalisation';
            if (summaryEl) summaryEl.textContent = val('summary') || val('organization') || 'Votre résumé apparaîtra ici en direct.';
            if (badgeEl) {
                const badgeText = val('badge') || liveForm.querySelector('select[name="category"] option:checked')?.textContent || 'Aperçu';
                badgeEl.textContent = badgeText;
            }
            if (metaEl) {
                const parts = [val('discipline') || val('period'), val('yearLabel')].filter(Boolean);
                metaEl.textContent = parts.join(' · ');
            }
            if (bulletsEl) {
                bulletsEl.textContent = '';
                val('bullets').split('\n').map((s) => s.trim()).filter(Boolean).slice(0, 4).forEach((b) => {
                    const li = document.createElement('li');
                    li.textContent = b;
                    bulletsEl.appendChild(li);
                });
            }
            const resolvedCardImg = resolveInputMediaUrl(liveForm, 'cover') || resolveInputMediaUrl(liveForm, 'imagePath');
            const localPreview = liveForm.querySelector('[data-media-target-preview]');
            if (imgEl && localPreview?.src && localPreview.src.startsWith('blob:')) {
                imgEl.src = localPreview.src;
                imgEl.hidden = false;
            } else if (imgEl && resolvedCardImg) {
                if (imgEl.getAttribute('src') !== resolvedCardImg) {
                    imgEl.src = resolvedCardImg;
                }
                imgEl.hidden = false;
            }
        };

        liveForm.addEventListener('input', updateLiveCard);
        liveForm.addEventListener('change', updateLiveCard);
        updateLiveCard();
    }

    applyViewportScale();
}
