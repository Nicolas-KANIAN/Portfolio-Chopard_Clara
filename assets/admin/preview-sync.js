import { handleAdminFetchResponse } from './controls.js';

const PAGE_LABELS = {
    '/': 'Accueil',
    '/en-cuisine': 'En cuisine',
    '/a-la-carte': 'À la carte',
    '/le-parcours': 'Le parcours',
    '/la-reservation': 'La réservation',
    '/mentions-legales': 'Mentions légales',
};

const FIELD_LABELS = {
    hero_eyebrow: 'Mention d’en-tête',
    hero_title: 'Accroche principale',
    hero_subtitle: 'Sous-titre principal',
    hero_lead: 'Texte de présentation',
    status_hero_meta: 'Statut d’alternance',
    status_short: 'Badge du tableau de bord',
    bio_title: 'Titre de présentation',
    bio_paragraphs: 'Texte de présentation',
    'bio-img-dish': 'Photo assiette',
    'bio-img-portrait': 'Photo portrait',
    'bio-img-spices': 'Photo nature morte',
    skill_title_0: 'Savoir-faire (colonne 1)',
    skill_title_1: 'Savoir-faire (colonne 2)',
    skill_items_0: 'Éléments savoir-faire (colonne 1)',
    skill_items_1: 'Éléments savoir-faire (colonne 2)',
    about_subtitle: 'Sous-titre En cuisine',
    about_presentation: 'Présentation En cuisine',
    'about-intro-photo': 'Photo portrait En cuisine',
    about_intro_photo_alt: 'Description photo portrait',
    hat_title_0: 'Première casquette',
    hat_title_1: 'Seconde casquette',
    hat_text_0: 'Texte première casquette',
    hat_text_1: 'Texte seconde casquette',
    'hat-img-0': 'Photo première casquette',
    'hat-img-1': 'Photo seconde casquette',
    passions: 'Mes passions',
    qualities: 'Mes qualités',
    values: 'Mes valeurs',
    technical_skills: 'Compétences et outils',
    languages: 'Langues',
    hl_badge: 'Badge expérience marquante',
    hl_period: 'Période expérience marquante',
    hl_title: 'Titre expérience marquante',
    hl_quote: 'Citation expérience marquante',
    hl_description: 'Description expérience marquante',
    'hl-image': 'Photo expérience marquante',
    status_contact_title: 'Titre disponibilité',
    status_contact_text: 'Texte disponibilité',
    contact_email: 'Adresse e-mail protégée',
    contact_phone: 'Téléphone protégé',
    contact_city: 'Ville et localisation',
    contact_mobility: 'Mobilité',
    linkedin_url: 'Lien LinkedIn',
    skills: 'Section Les savoir-faire',
    'next-steps': 'Section Explorer le portfolio',
    'a-la-carte-showcase': 'Section À la carte',
    title: 'Titre du projet',
    subtitle: 'Sous-titre du projet',
    summary: 'Résumé court',
    description: 'Description détaillée',
    cover: 'Image de couverture',
    category: 'Catégorie',
    yearLabel: 'Année',
    discipline: 'Discipline',
    contextShort: 'Les ingrédients',
    deliverablesShort: 'Livrables',
    project_title: 'Titre du projet',
    project_subtitle: 'Sous-titre du projet',
    project_summary: 'Résumé court',
    project_description: 'Description détaillée',
    project_cover: 'Image de couverture',
    project_category: 'Catégorie',
    project_year: 'Année',
    project_discipline: 'Discipline',
    project_context: 'Contexte',
    project_deliverables: 'Livrables',
    project_blocks: 'Blocs modulaires',
};

const getAssociatedFieldLabel = (sourceEl) => {
    if (!sourceEl) return '';
    let raw = '';
    if (sourceEl.id) {
        const lbl = document.querySelector(`label[for="${CSS.escape(sourceEl.id)}"]`);
        if (lbl) raw = lbl.textContent || '';
    }
    if (!raw) {
        const lbl = sourceEl.closest?.('.admin-field')?.querySelector?.('label');
        if (lbl) raw = lbl.textContent || '';
    }
    return raw.replace(/\s*\*\s*$/, '').trim();
};

const resolveHumanLabel = (key, target = null, sourceEl = null) => {
    const explicit = target?.getAttribute?.('data-editable-label')?.trim() || '';
    if (explicit) return explicit;
    if (key && FIELD_LABELS[key]) return FIELD_LABELS[key];
    const fromLabel = getAssociatedFieldLabel(sourceEl);
    if (fromLabel) return fromLabel;
    if (key && !key.includes('_') && !key.startsWith('project_') && !key.startsWith('journey_')) {
        return key;
    }
    return 'Élément sélectionné';
};

const FIELD_TO_EDITABLE_KEY = {
    bio_img_dish: 'bio-img-dish',
    bio_img_portrait: 'bio-img-portrait',
    bio_img_spices: 'bio-img-spices',
    about_intro_photo: 'about-intro-photo',
    about_intro_photo_alt: 'about-intro-photo',
    hat_image_0: 'hat-img-0',
    hat_image_1: 'hat-img-1',
    hat_text_0: 'hat_title_0',
    hat_text_1: 'hat_title_1',
    hl_image: 'hl-image',
    hl_period: 'hl_badge',
    skill_items_0: 'skill_title_0',
    skill_items_1: 'skill_title_1',
    showSkillsSection: 'skills',
    showNextStepsSection: 'next-steps',
    homeProjectsStyle: 'a-la-carte-showcase',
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

const isHexColor = (val) => /^#[0-9A-Fa-f]{6}$/.test(String(val || '').trim());

const hexToRgbTuple = (hex) => {
    const norm = String(hex).trim();
    return [
        parseInt(norm.slice(1, 3), 16),
        parseInt(norm.slice(3, 5), 16),
        parseInt(norm.slice(5, 7), 16),
    ];
};

const mixHexColors = (hexA, hexB, t) => {
    const [r1, g1, b1] = hexToRgbTuple(hexA);
    const [r2, g2, b2] = hexToRgbTuple(hexB);
    const ch = (a, b) => Math.max(0, Math.min(255, Math.round(a + (b - a) * t))).toString(16).padStart(2, '0');
    return `#${ch(r1, r2)}${ch(g1, g2)}${ch(b1, b2)}`.toUpperCase();
};

const luminanceOfHex = (hex) => {
    const [r, g, b] = hexToRgbTuple(hex);
    const f = (c) => {
        const s = c / 255;
        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
};

export const contrastRatioHex = (hexA, hexB) => {
    const l1 = luminanceOfHex(hexA);
    const l2 = luminanceOfHex(hexB);
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
};

const CUSTOM_CSS_VAR_KEYS = [
    '--color-sand', '--color-sand-light', '--color-sand-dark', '--color-surface',
    '--color-wine', '--color-wine-dark', '--color-wine-soft', '--color-on-primary',
    '--color-olive', '--color-olive-soft', '--color-olive-muted', '--color-border',
    '--color-terra', '--color-terra-text', '--color-terra-soft', '--color-gold',
    '--color-gold-light', '--color-accent-card', '--color-upcoming-bg', '--color-upcoming-text',
];

const RADIUS_VARS = {
    soft: { '--radius-sm': '6px', '--radius-md': '12px', '--radius-lg': '18px', '--radius-pill': '999px' },
    square: { '--radius-sm': '2px', '--radius-md': '4px', '--radius-lg': '6px', '--radius-pill': '4px' },
    rounded: { '--radius-sm': '10px', '--radius-md': '18px', '--radius-lg': '26px', '--radius-pill': '999px' },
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

const resolveEditableKeyFromElement = (el) => {
    if (!el) return '';
    const pickerKey = el.getAttribute?.('data-open-media-picker') || el.getAttribute?.('data-reset-media') || '';
    if (pickerKey) return FIELD_TO_EDITABLE_KEY[pickerKey] || pickerKey;
    const name = el.getAttribute?.('name') || '';
    if (name && FIELD_TO_EDITABLE_KEY[name]) return FIELD_TO_EDITABLE_KEY[name];
    if (name) return name;
    const mediaField = el.closest?.('[data-media-field]');
    const mediaInput = mediaField?.querySelector?.('[data-media-target-input]');
    if (mediaInput) {
        const inputName = mediaInput.getAttribute('name') || '';
        if (inputName && FIELD_TO_EDITABLE_KEY[inputName]) return FIELD_TO_EDITABLE_KEY[inputName];
        if (inputName) return inputName;
        if (mediaInput.id) return mediaInput.id;
    }
    return el.id || '';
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

const setIframeImageSrc = (doc, selector, resolvedUrl) => {
    if (!resolvedUrl) return;
    const img = doc?.querySelector(selector);
    if (!img) return;
    if (img.getAttribute('src') !== resolvedUrl) {
        img.src = resolvedUrl;
    }
};

export const resolveInputMediaUrl = (form, fieldName) => {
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

const getEditorScrollContainer = () => {
    const candidate = document.querySelector('.studio-editor, .studio-split__editor');
    if (candidate) {
        const style = window.getComputedStyle(candidate);
        const overflowY = style.overflowY || '';
        if ((overflowY === 'auto' || overflowY === 'scroll') && candidate.scrollHeight > candidate.clientHeight + 2) {
            return candidate;
        }
    }
    return window;
};

const scrollEditorToElement = (container) => {
    if (!container) return;
    const scrollContainer = getEditorScrollContainer();
    const toolbar = document.querySelector('.studio-toolbar');
    const toolbarH = toolbar ? toolbar.getBoundingClientRect().height : 0;
    const elRect = container.getBoundingClientRect();

    if (scrollContainer === window) {
        const topbar = document.querySelector('.admin-topbar');
        const subnav = document.querySelector('.admin-subnav');
        const topbarH = topbar ? topbar.getBoundingClientRect().height : 58;
        const subnavH = subnav ? subnav.getBoundingClientRect().height : 0;
        const clearance = topbarH + subnavH + toolbarH + 28;
        const currentY = window.scrollY || document.documentElement.scrollTop || 0;
        const targetTop = Math.max(0, Math.round(elRect.top + currentY - clearance));
        window.scrollTo({ top: targetTop, behavior: 'smooth' });
        return;
    }

    const cRect = scrollContainer.getBoundingClientRect();
    const clearance = toolbarH + 20;
    const targetTop = Math.max(0, Math.round(elRect.top - cRect.top + scrollContainer.scrollTop - clearance));
    scrollContainer.scrollTo({ top: targetTop, behavior: 'smooth' });
};

const scrollIframeToElement = (iframeWin, doc, target) => {
    if (!iframeWin || !doc || !target) return;
    const header = doc.querySelector('.site-header');
    const headerH = header ? header.getBoundingClientRect().height : 84;
    const rect = target.getBoundingClientRect();
    const scrollY = iframeWin.scrollY ?? doc.documentElement?.scrollTop ?? 0;
    const docTop = rect.top + scrollY;
    const viewH = iframeWin.innerHeight || doc.documentElement?.clientHeight || 720;
    const usableH = Math.max(120, viewH - headerH);
    const offset = rect.height >= usableH * 0.8
        ? headerH + 24
        : headerH + Math.max(24, (usableH - rect.height) / 2);
    const targetY = Math.max(0, Math.round(docTop - offset));
    iframeWin.scrollTo({ top: targetY, behavior: 'smooth' });
};

const highlightAndFocusField = (fieldEl) => {
    if (!fieldEl) return false;
    const appearancePanel = fieldEl.closest('[data-appearance-panel]');
    if (appearancePanel && appearancePanel.hidden) {
        const panelKey = appearancePanel.getAttribute('data-appearance-panel');
        const tabBtn = panelKey ? document.querySelector(`[data-appearance-tab="${panelKey}"]`) : null;
        if (tabBtn) {
            tabBtn.click();
        } else {
            appearancePanel.hidden = false;
        }
    }
    const detailsParent = fieldEl.closest('details');
    if (detailsParent && !detailsParent.open) {
        detailsParent.open = true;
    }
    const container = fieldEl.closest('.admin-photo-card, .admin-field, .seo-group, .admin-row') || fieldEl;
    window.requestAnimationFrame(() => {
        scrollEditorToElement(container);
        container.classList.remove('studio-field-highlight');
        void container.offsetWidth;
        container.classList.add('studio-field-highlight');
        const isHiddenInput = fieldEl.tagName === 'INPUT' && fieldEl.type === 'hidden';
        const isRow = fieldEl.matches?.('.admin-row, [data-editable-row]');
        const focusTarget = isHiddenInput
            ? container.querySelector('[data-open-media-picker], button:not([hidden]):not([disabled]), a[href]')
            : (isRow
                ? container.querySelector('a.btn-primary, button:not([hidden]):not([disabled]), a[href]')
                : (typeof fieldEl.focus === 'function' ? fieldEl : null));
        if (focusTarget && typeof focusTarget.focus === 'function') {
            window.setTimeout(() => focusTarget.focus({ preventScroll: true }), 180);
        }
        window.setTimeout(() => container.classList.remove('studio-field-highlight'), 2200);
    });
    return true;
};

const resolveFieldByKey = (key) => {
    if (!key) return null;
    return document.getElementById(key)
        || document.querySelector(`[name="${key}"]`)
        || document.querySelector(`[data-editable-row="${key}"]`)
        || document.querySelector(`[data-seo-group="${key}"]`);
};

export function initPreviewSync({
    panel,
    iframe,
    adminUrls,
    applyViewportScale,
    toggleDrawerMobile,
}) {
    const focusParam = new URLSearchParams(window.location.search).get('focus');
    if (focusParam) {
        const target = resolveFieldByKey(focusParam);
        if (target) {
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => highlightAndFocusField(target));
            });
        }
    }

    if (!panel) return { onAppearanceEdited: () => {} };

    const pageNameEl = panel.querySelector('[data-preview-page-name]');
    const externalLink = panel.querySelector('[data-preview-open-tab]');
    const refreshBtn = panel.querySelector('[data-preview-refresh]');
    const selectModeBtn = panel.querySelector('[data-preview-select-mode]');
    const statusBar = panel.querySelector('[data-preview-status]');
    const statusText = panel.querySelector('[data-preview-status-text]');

    let selectModeActive = Boolean(selectModeBtn && selectModeBtn.getAttribute('aria-pressed') !== 'false');
    let lastSpotKey = null;
    let lastSpotLabel = '';
    let contentsEdited = false;
    let appearanceEdited = false;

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

    const loadPreviewUrl = (url, label = '', { keepAdminPreview = false } = {}) => {
        if (!iframe || !url) return;
        iframe.src = withAdminPreviewParam(url);
        const resolved = resolvePageLabel(url, label);
        if (pageNameEl) pageNameEl.textContent = resolved;
        if (externalLink) {
            externalLink.href = keepAdminPreview ? withAdminPreviewParam(url) : stripAdminPreviewParam(url);
        }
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

    let pendingRestoreScrollY = null;

    const reloadIframe = () => {
        if (!iframe) return;
        try {
            pendingRestoreScrollY = iframe.contentWindow?.scrollY ?? null;
            iframe.contentWindow?.location.reload();
        } catch {
            iframe.src = iframe.src;
        }
    };

    refreshBtn?.addEventListener('click', reloadIframe);
    window.__portfolioRefreshPreview = reloadIframe;
    window.__portfolioSpotlightKey = (key, flash = true) => spotlightInIframe(key, flash);

    const getIframeDoc = () => {
        try {
            return iframe?.contentDocument || null;
        } catch {
            return null;
        }
    };

    const spotlightInIframe = (key, flash = true, sourceEl = null) => {
        const doc = getIframeDoc();
        const iframeWin = iframe?.contentWindow || null;
        if (!doc || !key) return;
        doc.querySelectorAll('.studio-spotlight').forEach((el) => {
            el.classList.remove('studio-spotlight', 'studio-spotlight--flash');
        });
        const safeKey = typeof CSS !== 'undefined' && typeof CSS.escape === 'function' ? CSS.escape(key) : key.replace(/["\\]/g, '\\$&');
        const target = doc.querySelector(`[data-editable-key="${safeKey}"]`)
            || doc.querySelector(`[data-editable-section="${safeKey}"]`);
        if (!target) {
            lastSpotKey = null;
            lastSpotLabel = '';
            window.dispatchEvent(new CustomEvent('studio:preview-highlight', {
                detail: { key: '', targetSpec: '', mode: 'clear' },
            }));
            const fieldLocation = sourceEl?.closest?.('[data-field-location]')?.getAttribute('data-field-location') || '';
            if (fieldLocation) {
                setPreviewStatus('idle', `Affiché sur : ${fieldLocation}`);
            } else {
                setPreviewStatus('idle', 'Champ non affiché directement dans cette vue');
            }
            return;
        }

        // Si la cible est un slide du carrousel « À la carte », l'activer avant de défiler
        const storyIndex = target.getAttribute?.('data-story-copy');
        if (storyIndex !== null && storyIndex !== '') {
            const jumpBtn = doc.querySelector(`[data-story-jump="${storyIndex}"]`);
            if (jumpBtn && !jumpBtn.classList.contains('is-active')) {
                jumpBtn.click();
            }
        }

        lastSpotKey = key;
        lastSpotLabel = resolveHumanLabel(key, target, sourceEl);
        scrollIframeToElement(iframeWin, doc, target);
        target.classList.add('studio-spotlight');
        if (flash) {
            void target.offsetWidth;
            target.classList.add('studio-spotlight--flash');
        }
        window.dispatchEvent(new CustomEvent('studio:preview-highlight', {
            detail: { key, targetSpec: target.getAttribute('data-editable-target') || '', mode: 'active' },
        }));
        setPreviewStatus('active', `Modification en cours : ${lastSpotLabel}`);
    };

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
        const editorBase = adminUrls.editorBase || '';
        if (editorBase) {
            if (type === 'contents') {
                const pageMap = { accueil: 'accueil', cuisine: 'en-cuisine', reservation: 'la-reservation', coordonnees: 'la-reservation' };
                const slug = pageMap[value] || 'accueil';
                window.location.href = `${editorBase.replace('__PAGE__', slug)}?focus=${encodeURIComponent(key)}`;
                return;
            }
            if (type === 'project' && value) {
                window.location.href = `${editorBase.replace('__PAGE__', 'a-la-carte')}?projet=${encodeURIComponent(value)}`;
                return;
            }
            if (type === 'journey' && value) {
                window.location.href = `${editorBase.replace('__PAGE__', 'le-parcours')}?etape=${encodeURIComponent(value)}`;
                return;
            }
            if (type === 'journey_highlight') {
                window.location.href = `${editorBase.replace('__PAGE__', 'le-parcours')}?section=journey_highlight&focus=${encodeURIComponent(key)}`;
                return;
            }
        }
        if (type === 'contents' && adminUrls.contents) {
            window.location.href = `${adminUrls.contents}?onglet=${encodeURIComponent(value || 'accueil')}&focus=${encodeURIComponent(key)}`;
        } else if (type === 'project' && adminUrls.projectEdit && value) {
            window.location.href = adminUrls.projectEdit.replace('__ID__', encodeURIComponent(value));
        } else if (type === 'journey' && adminUrls.journeyEdit && value) {
            window.location.href = adminUrls.journeyEdit.replace('__ID__', encodeURIComponent(value));
        } else if (type === 'journey_highlight' && adminUrls.journey) {
            window.location.href = `${adminUrls.journey}?focus=${encodeURIComponent(key)}`;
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
            const key = editable.getAttribute('data-editable-key') || '';
            const targetSpec = editable.getAttribute('data-editable-target') || '';
            const label = resolveHumanLabel(key, editable);
            window.dispatchEvent(new CustomEvent('studio:preview-highlight', {
                detail: { key, targetSpec, mode: 'hover' },
            }));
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
            window.dispatchEvent(new CustomEvent('studio:preview-highlight', {
                detail: { key: lastSpotKey || '', targetSpec: '', mode: lastSpotKey ? 'active' : 'clear' },
            }));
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

            // L'Éditeur unifié peut intercepter le clic directement pour ouvrir l'inspecteur sur place sans redirection
            let handledByEditor = false;
            if (typeof window.__studioEditorHandleSelect === 'function') {
                handledByEditor = Boolean(window.__studioEditorHandleSelect(key, targetSpec));
            }
            if (!handledByEditor) {
                const selectEvt = new CustomEvent('studio:preview-select', {
                    detail: { key, targetSpec },
                    cancelable: true,
                });
                window.dispatchEvent(selectEvt);
                handledByEditor = selectEvt.defaultPrevented;
            }
            if (handledByEditor) {
                spotlightInIframe(key, true);
                if (window.innerWidth < 1280) {
                    toggleDrawerMobile(false);
                }
                return;
            }

            const localTarget = resolveFieldByKey(key);
            if (localTarget) {
                if (localTarget.matches('[data-editable-row]')) {
                    document.querySelectorAll('.admin-row.is-preview-active').forEach((r) => r.classList.remove('is-preview-active'));
                    localTarget.classList.add('is-preview-active');
                    highlightAndFocusField(localTarget);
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
            if (typeof window.__studioEditorHandleSelect === 'function' && window.__studioEditorHandleSelect(key, targetSpec)) {
                spotlightInIframe(key, true);
                return;
            }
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
            const keepAdminPreview = Boolean(
                btn.hasAttribute('data-keep-preview')
                || btn.classList.contains('is-draft')
                || row?.classList.contains('is-draft')
            );
            loadPreviewUrl(url, title, { keepAdminPreview });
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
        const highlightRowInPreview = () => {
            const key = row.getAttribute('data-editable-row') || '';
            if (key) spotlightInIframe(key, false);
        };
        row.addEventListener('mouseenter', highlightRowInPreview);
        row.addEventListener('focusin', highlightRowInPreview);
        row.addEventListener('click', (event) => {
            if (event.target.closest?.('form, button[type="submit"], a[href]')) return;
            document.querySelectorAll('.admin-row.is-preview-active').forEach((r) => r.classList.remove('is-preview-active'));
            row.classList.add('is-preview-active');
            highlightRowInPreview();
        });
    });

    const syncAppearanceToIframe = () => {
        const form = document.querySelector('[data-appearance-form]');
        const doc = getIframeDoc();
        if (!form || !doc?.body) return;

        const theme = form.querySelector('input[name="theme"]:checked')?.value || 'bordeaux';
        const accent = form.querySelector('input[name="accent"]:checked')?.value
            || form.querySelector('select[name="accent"]')?.value
            || 'default';
        const radiusStyle = form.querySelector('input[name="radiusStyle"]:checked')?.value || 'soft';
        const typographyPreset = form.querySelector('input[name="typographyPreset"]:checked')?.value || 'editorial';
        const fontScale = form.querySelector('input[name="fontScale"]:checked')?.value || 'balanced';
        const buttonStyle = form.querySelector('input[name="buttonStyle"]:checked')?.value || 'solid';
        const cardStyle = form.querySelector('input[name="cardStyle"]:checked')?.value || 'bordered';
        const spacingScale = form.querySelector('input[name="spacingScale"]:checked')?.value || 'balanced';
        const motionLevel = form.querySelector('input[name="motionLevel"]:checked')?.value || 'fluid';
        const heroLayout = form.querySelector('input[name="heroLayout"]:checked')?.value || 'centered';
        const stickyHeader = form.querySelector('input[name="stickyHeader"]')?.checked ?? true;
        const showSkills = form.querySelector('input[name="showSkillsSection"]')?.checked ?? true;
        const showNextSteps = form.querySelector('input[name="showNextStepsSection"]')?.checked ?? true;

        Array.from(doc.body.classList).forEach((cls) => {
            if (
                cls.startsWith('theme-')
                || cls.startsWith('accent-')
                || cls.startsWith('typo-')
                || cls.startsWith('btn-style-')
                || cls.startsWith('card-style-')
                || cls.startsWith('spacing-')
                || cls.startsWith('motion-')
                || cls.startsWith('hero-style-')
                || cls === 'header-static'
            ) {
                doc.body.classList.remove(cls);
            }
        });

        const rootStyle = doc.documentElement.style;
        const bodyStyle = doc.body.style;
        if (theme === 'custom') {
            doc.body.classList.add('theme-custom');
            const readHex = (k, fallback) => {
                const v = form.querySelector(`[data-color-hex="${k}"]`)?.value?.trim() || '';
                return isHexColor(v) ? v.toUpperCase() : fallback;
            };
            const bg = readHex('bg', '#F2ECE4');
            const primary = readHex('primary', '#6E1F2A');
            const text = readHex('text', '#2A211C');
            const secondary = readHex('secondary', '#B8935A');
            const rawSurf = form.querySelector('[data-color-hex="surface"]')?.value?.trim() || '';
            const surface = isHexColor(rawSurf) ? rawSurf.toUpperCase() : mixHexColors(bg, '#FFFFFF', 0.72);
            const [pr, pg, pb] = hexToRgbTuple(primary);
            const [tr, tg, tb] = hexToRgbTuple(text);
            const [sr, sg, sb] = hexToRgbTuple(secondary);
            const terra = mixHexColors(primary, secondary, 0.38);
            const [trr, trg, trb] = hexToRgbTuple(terra);
            const onPrimary = contrastRatioHex(primary, '#FFFFFF') >= contrastRatioHex(primary, '#1F1915') ? '#FFFFFF' : '#1F1915';

            const customVars = {
                '--color-sand': bg,
                '--color-sand-light': mixHexColors(bg, '#FFFFFF', 0.36),
                '--color-sand-dark': mixHexColors(bg, '#000000', 0.08),
                '--color-surface': surface,
                '--color-wine': primary,
                '--color-wine-dark': mixHexColors(primary, '#000000', 0.22),
                '--color-wine-soft': `rgba(${pr}, ${pg}, ${pb}, 0.09)`,
                '--color-on-primary': onPrimary,
                '--color-olive': text,
                '--color-olive-soft': mixHexColors(text, bg, 0.20),
                '--color-olive-muted': mixHexColors(text, bg, 0.36),
                '--color-border': `rgba(${tr}, ${tg}, ${tb}, 0.14)`,
                '--color-terra': terra,
                '--color-terra-text': mixHexColors(terra, '#000000', 0.18),
                '--color-terra-soft': `rgba(${trr}, ${trg}, ${trb}, 0.14)`,
                '--color-gold': secondary,
                '--color-gold-light': `rgba(${sr}, ${sg}, ${sb}, 0.45)`,
                '--color-accent-card': mixHexColors(surface, secondary, 0.08),
                '--color-upcoming-bg': mixHexColors(surface, secondary, 0.18),
                '--color-upcoming-text': mixHexColors(mixHexColors(primary, secondary, 0.42), '#000000', 0.22),
            };
            Object.entries(customVars).forEach(([k, v]) => {
                rootStyle.removeProperty(k);
                bodyStyle.setProperty(k, v);
            });
        } else {
            CUSTOM_CSS_VAR_KEYS.forEach((k) => {
                rootStyle.removeProperty(k);
                bodyStyle.removeProperty(k);
            });
            if (theme !== 'bordeaux') doc.body.classList.add(`theme-${theme}`);
            if (accent !== 'default') doc.body.classList.add(`accent-${accent}`);
        }

        const rVars = RADIUS_VARS[radiusStyle] || RADIUS_VARS.soft;
        Object.entries(rVars).forEach(([k, v]) => rootStyle.setProperty(k, v));

        // Typographie locale (zéro CDN externe)
        rootStyle.removeProperty('--font-serif');
        rootStyle.removeProperty('--font-script');
        rootStyle.removeProperty('--font-sans');
        if (typographyPreset === 'gallery') {
            rootStyle.setProperty('--font-serif', "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif");
            rootStyle.setProperty('--font-script', "'Cormorant Garamond', Georgia, 'Times New Roman', serif");
        } else if (typographyPreset === 'literary') {
            rootStyle.setProperty('--font-sans', "'Cormorant Garamond', Georgia, 'Times New Roman', serif");
        }
        if (typographyPreset !== 'editorial') doc.body.classList.add(`typo-${typographyPreset}`);

        // Échelle de texte
        if (fontScale === 'compact') {
            doc.body.style.fontSize = '15px';
        } else if (fontScale === 'comfortable') {
            doc.body.style.fontSize = '17px';
        } else {
            doc.body.style.removeProperty('font-size');
        }

        // Styles boutons, cartes, rythme, animations, hero et en-tête
        if (buttonStyle !== 'solid') doc.body.classList.add(`btn-style-${buttonStyle}`);
        if (cardStyle !== 'bordered') doc.body.classList.add(`card-style-${cardStyle}`);
        if (spacingScale !== 'balanced') doc.body.classList.add(`spacing-${spacingScale}`);
        if (motionLevel !== 'fluid') doc.body.classList.add(`motion-${motionLevel}`);
        if (heroLayout !== 'centered') doc.body.classList.add(`hero-style-${heroLayout}`);
        if (!stickyHeader) doc.body.classList.add('header-static');

        const skillsSection = doc.querySelector('[data-editable-section="skills"]') || doc.querySelector('#skills-title')?.closest('section');
        if (skillsSection) skillsSection.hidden = !showSkills;

        const nextStepsSection = doc.querySelector('[data-editable-section="next-steps"]') || doc.querySelector('section.next-steps');
        if (nextStepsSection) nextStepsSection.hidden = !showNextSteps;
    };

    const syncContentsToIframe = (explicitForm = null) => {
        const form = explicitForm || document.querySelector('[data-contents-form]');
        const doc = getIframeDoc();
        if (!form || !doc) return;
        const hasField = (name) => Boolean(form.querySelector(`[name="${name}"]`));
        const val = (name) => form.querySelector(`[name="${name}"]`)?.value ?? '';
        const tab = form.getAttribute('data-contents-tab') || '';

        if (tab === 'accueil') {
            if (hasField('hero_eyebrow')) setIframeText(doc, '.hero__eyebrow', val('hero_eyebrow'));
            if (hasField('hero_title')) setIframeText(doc, '.hero__title', val('hero_title'));
            if (hasField('hero_subtitle')) setIframeText(doc, '.hero__subtitle', val('hero_subtitle'));
            if (hasField('hero_lead')) setIframeText(doc, '.hero__lead', val('hero_lead'));
            if (hasField('status_hero_meta')) setIframeText(doc, '.hero__meta', val('status_hero_meta'));
            if (hasField('bio_title')) setIframeText(doc, '#bio-title', val('bio_title'));
            if (hasField('bio_paragraphs')) setIframeParagraphs(doc, '.bio-content__card', val('bio_paragraphs'));

            ['dish', 'portrait', 'spices'].forEach((key) => {
                if (hasField(`bio_img_${key}`)) {
                    setIframeImageSrc(doc, `.bio-mosaic__frame--${key} img`, resolveInputMediaUrl(form, `bio_img_${key}`));
                }
            });

            const skillCards = doc.querySelectorAll('.skills-card');
            [0, 1].forEach((idx) => {
                const card = skillCards[idx];
                if (!card) return;
                if (hasField(`skill_title_${idx}`)) {
                    const h3 = card.querySelector('.skills-card__title');
                    if (h3) h3.textContent = val(`skill_title_${idx}`);
                }
                if (hasField(`skill_items_${idx}`)) {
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
                }
            });
        } else if (tab === 'cuisine') {
            if (hasField('about_subtitle')) setIframeText(doc, '.page-hero__subtitle', val('about_subtitle'));
            if (hasField('about_presentation')) setIframeParagraphs(doc, '.about-intro__panel', val('about_presentation'));
            if (hasField('about_intro_photo')) setIframeImageSrc(doc, '.about-intro__photo img', resolveInputMediaUrl(form, 'about_intro_photo'));

            const hatCards = doc.querySelectorAll('.hat-card');
            [0, 1].forEach((idx) => {
                const card = hatCards[idx];
                if (!card) return;
                const h3 = card.querySelector('h3');
                const p = card.querySelector('p');
                if (h3 && hasField(`hat_title_${idx}`)) h3.textContent = val(`hat_title_${idx}`);
                if (p && hasField(`hat_text_${idx}`)) p.textContent = val(`hat_text_${idx}`);
                if (hasField(`hat_image_${idx}`)) {
                    const hatImg = card.querySelector('img');
                    const resolvedHat = resolveInputMediaUrl(form, `hat_image_${idx}`);
                    if (hatImg && resolvedHat && hatImg.getAttribute('src') !== resolvedHat) {
                        hatImg.src = resolvedHat;
                    }
                }
            });

            if (hasField('passions') && doc.querySelector('[data-editable-key="passions"]')) {
                setIframeList(doc, '[data-editable-key="passions"]', val('passions'));
            }
            if (hasField('qualities') && doc.querySelector('[data-editable-key="qualities"]')) {
                setIframeList(doc, '[data-editable-key="qualities"]', val('qualities'), 'tag-item');
            }
            if (hasField('values') && doc.querySelector('[data-editable-key="values"]')) {
                setIframeList(doc, '[data-editable-key="values"]', val('values'));
            }
            if (hasField('technical_skills') && doc.querySelector('[data-editable-key="technical_skills"]')) {
                setIframeList(doc, '[data-editable-key="technical_skills"]', val('technical_skills'));
            }
            if (hasField('languages')) {
                const langList = doc.querySelector('[data-editable-key="languages"], .languages-list');
                if (langList) {
                    const lines = val('languages').split('\n').map((s) => s.trim()).filter(Boolean);
                    langList.textContent = '';
                    lines.forEach((line) => {
                        if (!line.includes(':')) return;
                        const [langName, ...rest] = line.split(':');
                        const level = rest.join(':').trim();
                        if (!langName.trim() || !level) return;
                        const li = doc.createElement('li');
                        const strong = doc.createElement('strong');
                        strong.textContent = langName.trim();
                        const span = doc.createElement('span');
                        span.textContent = ` · ${level}`;
                        li.appendChild(strong);
                        li.appendChild(span);
                        langList.appendChild(li);
                    });
                }
            }
        } else if (tab === 'reservation' || tab === 'coordonnees') {
            if (hasField('status_contact_title')) {
                const titleVal = val('status_contact_title');
                setIframeText(doc, '[data-editable-key="status_contact_title"]', titleVal ? `${titleVal} :` : '');
            }
            if (hasField('status_contact_text')) {
                setIframeText(doc, '[data-editable-key="status_contact_text"]', val('status_contact_text'));
            }
            if (hasField('contact_city')) {
                setIframeText(doc, '[data-editable-key="contact_city"]', val('contact_city'));
            }
            if (hasField('contact_mobility')) {
                setIframeText(doc, '[data-editable-key="contact_mobility"]', val('contact_mobility'));
            }
            if (hasField('linkedin_url')) {
                const liLink = doc.querySelector('[data-editable-key="linkedin_url"]');
                const liUrl = val('linkedin_url');
                if (liLink && /^https?:\/\//i.test(liUrl)) {
                    liLink.setAttribute('href', liUrl);
                }
            }
        }
    };

    const syncHighlightToIframe = () => {
        const form = document.querySelector('[data-highlight-form]');
        const doc = getIframeDoc();
        if (!form || !doc) return;
        const val = (name) => form.querySelector(`[name="${name}"]`)?.value ?? '';
        setIframeText(doc, '#highlight-exp-title', val('hl_title'));
        setIframeText(doc, '.highlight-exp__quote', val('hl_quote'));
        setIframeText(doc, '[data-editable-key="hl_description"]', val('hl_description'));
        setIframeText(doc, '[data-editable-key="hl_badge"]', [val('hl_badge'), val('hl_period')].map((s) => s.trim()).filter(Boolean).join(' · '));
        setIframeImageSrc(doc, '.highlight-collage__main img', resolveInputMediaUrl(form, 'hl_image'));
    };

    const syncProjectToIframe = () => {
        const form = document.querySelector('[data-project-form]');
        const doc = getIframeDoc();
        if (!form || !doc) return;
        const val = (name) => form.querySelector(`[name="${name}"]`)?.value ?? '';

        const titleVal = val('title');
        setIframeText(doc, '[data-editable-key="title"]', titleVal);
        setIframeText(doc, '[data-project-title-crumb]', titleVal);

        const subtitleEl = doc.querySelector('[data-editable-key="subtitle"]');
        const subtitleVal = val('subtitle');
        if (subtitleEl) {
            subtitleEl.textContent = subtitleVal;
            subtitleEl.hidden = subtitleVal.trim() === '';
        }

        setIframeText(doc, '[data-editable-key="summary"]', val('summary'));
        setIframeText(doc, '[data-editable-key="discipline"]', val('discipline'));
        setIframeText(doc, '[data-editable-key="yearLabel"]', val('yearLabel'));

        const catSel = form.querySelector('select[name="category"]');
        const catLabel = catSel?.selectedOptions?.[0]?.textContent?.trim() || '';
        const catValue = catSel?.value || '';
        const badgeEl = doc.querySelector('[data-editable-key="category"]');
        if (badgeEl && catLabel) {
            badgeEl.textContent = catLabel;
            Array.from(badgeEl.classList).forEach((cls) => {
                if (cls.startsWith('badge--')) badgeEl.classList.remove(cls);
            });
            if (catValue) badgeEl.classList.add(`badge--${catValue}`);
        }

        const descContainer = doc.querySelector('[data-editable-key="description"]');
        if (descContainer) {
            const parts = val('description').split(/\n\s*\n/).map((s) => s.trim()).filter(Boolean);
            descContainer.textContent = '';
            parts.forEach((part) => {
                const p = doc.createElement('p');
                p.textContent = part;
                descContainer.appendChild(p);
            });
        }

        const localCoverImg = form.querySelector('[data-media-target-preview]');
        const coverUrl = (localCoverImg?.src && localCoverImg.src.startsWith('blob:'))
            ? localCoverImg.src
            : resolveInputMediaUrl(form, 'cover');
        setIframeImageSrc(doc, '[data-editable-key="cover"]', coverUrl);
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
        if (pendingRestoreScrollY !== null) {
            const restoreY = pendingRestoreScrollY;
            pendingRestoreScrollY = null;
            window.requestAnimationFrame(() => {
                iframe?.contentWindow?.scrollTo({ top: restoreY, behavior: 'auto' });
            });
        }
        if (lastSpotKey) {
            window.requestAnimationFrame(() => spotlightInIframe(lastSpotKey, false));
        } else if (focusParam) {
            window.requestAnimationFrame(() => spotlightInIframe(focusParam, true));
        }
    };

    iframe?.addEventListener('load', initLoadedIframe);
    const initialIframeDoc = getIframeDoc();
    if (initialIframeDoc?.readyState === 'complete' && initialIframeDoc.body && initialIframeDoc.location?.href !== 'about:blank') {
        initLoadedIframe();
    }

    const bindSpotlightFields = (form) => {
        if (!form) return;
        ['focusin', 'input', 'change'].forEach((evt) => {
            form.addEventListener(evt, (event) => {
                const target = event.target;
                const name = target?.getAttribute?.('name') || '';
                if (name === 'contentBlocksJson') {
                    return;
                }
                if (name === 'theme' || name === 'accent') {
                    const iframeWin = iframe?.contentWindow;
                    iframeWin?.scrollTo({ top: 0, behavior: 'smooth' });
                    return;
                }
                const key = resolveEditableKeyFromElement(target);
                if (key) spotlightInIframe(key, true, target);
            });
        });
    };

    document.querySelectorAll('[data-contents-form]').forEach((contentsForm) => {
        const handleContentsChange = () => {
            contentsEdited = true;
            syncContentsToIframe(contentsForm);
        };
        contentsForm.addEventListener('input', handleContentsChange);
        contentsForm.addEventListener('change', handleContentsChange);
        bindSpotlightFields(contentsForm);
    });

    document.querySelectorAll('[data-ajax-editor-form][data-contents-tab]').forEach((form) => {
        const handleChange = () => {
            contentsEdited = true;
            syncContentsToIframe(form);
        };
        form.addEventListener('input', handleChange);
        form.addEventListener('change', handleChange);
        bindSpotlightFields(form);
    });

    const highlightForm = document.querySelector('[data-highlight-form]');
    if (highlightForm) {
        highlightForm.addEventListener('input', syncHighlightToIframe);
        highlightForm.addEventListener('change', syncHighlightToIframe);
        bindSpotlightFields(highlightForm);
    }

    const projectForm = document.querySelector('[data-project-form]');
    if (projectForm) {
        projectForm.addEventListener('input', syncProjectToIframe);
        projectForm.addEventListener('change', syncProjectToIframe);
        bindSpotlightFields(projectForm);
    }

    const homeDisplayForm = document.querySelector('[data-ajax-editor-form][data-section="home_display"]');
    if (homeDisplayForm) {
        const syncHomeDisplay = () => {
            const doc = getIframeDoc();
            if (!doc) return;
            const showSkills = homeDisplayForm.querySelector('input[name="showSkillsSection"]')?.checked ?? true;
            const showNextSteps = homeDisplayForm.querySelector('input[name="showNextStepsSection"]')?.checked ?? true;
            const skillsSection = doc.querySelector('[data-editable-section="skills"]') || doc.querySelector('#skills-title')?.closest('section');
            if (skillsSection) skillsSection.hidden = !showSkills;
            const nextStepsSection = doc.querySelector('[data-editable-section="next-steps"]') || doc.querySelector('section.next-steps');
            if (nextStepsSection) nextStepsSection.hidden = !showNextSteps;
        };
        homeDisplayForm.addEventListener('change', syncHomeDisplay);
        bindSpotlightFields(homeDisplayForm);
    }

    const qpLiveForm = document.querySelector('[data-quick-project-form]');
    if (qpLiveForm) {
        const syncQuickProjectCard = () => {
            const doc = getIframeDoc();
            const id = qpLiveForm.querySelector('[data-qp-id]')?.value || '';
            if (!doc || !id) return;
            const card = doc.querySelector(`[data-editable-key="project_${CSS.escape(id)}"]`);
            if (!card) return;
            const titleEl = card.querySelector('h2, h3, .recipe-row__title, .carte-grid-card__title, .carte-story__project-title');
            const titleTarget = titleEl?.querySelector('a') || titleEl;
            const summaryEl = card.querySelector('.carte-story__summary, .carte-grid-card__body > p');
            const val = (sel) => qpLiveForm.querySelector(sel)?.value ?? '';
            if (titleTarget && val('[data-qp-title]')) titleTarget.textContent = val('[data-qp-title]');
            if (summaryEl && val('[data-qp-summary]')) summaryEl.textContent = val('[data-qp-summary]');
            const coverUrl = resolveInputMediaUrl(qpLiveForm, 'cover');
            const img = card.querySelector('img');
            if (img && coverUrl && img.getAttribute('src') !== coverUrl) img.src = coverUrl;
        };
        qpLiveForm.addEventListener('input', syncQuickProjectCard);
        qpLiveForm.addEventListener('change', syncQuickProjectCard);
    }

    const qjLiveForm = document.querySelector('[data-quick-journey-form]');
    if (qjLiveForm) {
        const syncQuickJourneyCard = () => {
            const doc = getIframeDoc();
            const id = qjLiveForm.querySelector('[data-qj-id]')?.value || '';
            if (!doc || !id) return;
            const card = doc.querySelector(`[data-editable-key="journey_${CSS.escape(id)}"]`);
            if (!card) return;
            const titleEl = card.querySelector('.timeline-item__role, h3');
            const orgEl = card.querySelector('.timeline-item__org');
            const periodEl = card.querySelector('.timeline-item__period');
            const val = (sel) => qjLiveForm.querySelector(sel)?.value ?? '';
            if (titleEl && val('[data-qj-title]')) titleEl.textContent = val('[data-qj-title]');
            if (orgEl && val('[data-qj-org]')) orgEl.textContent = val('[data-qj-org]');
            if (periodEl && val('[data-qj-period]')) periodEl.textContent = val('[data-qj-period]');
        };
        qjLiveForm.addEventListener('input', syncQuickJourneyCard);
        qjLiveForm.addEventListener('change', syncQuickJourneyCard);
    }

    const appearanceForm = document.querySelector('[data-appearance-form]');
    if (appearanceForm && statusBar && statusText && !selectModeBtn) {
        setPreviewStatus('idle', 'Aperçu en direct · toutes vos modifications apparaissent instantanément');
    }

    // Aperçu live des blocs modulaires via POST /admin/apercu/blocs (debouncé 400ms)
    const blocksPreviewUrl = document.body?.getAttribute('data-blocks-preview-url') || '';
    const blocksPreviewCsrf = document.body?.getAttribute('data-blocks-preview-csrf') || '';
    const blocksInput = document.querySelector('[data-blocks-input]');
    let blocksTimer = null;
    let blocksReqSeq = 0;

    if (blocksInput && blocksPreviewUrl && blocksPreviewCsrf && iframe) {
        const requestBlocksPreview = () => {
            const doc = getIframeDoc();
            const slot = doc?.querySelector('[data-live-blocks-container]');
            if (!doc || !slot) return;
            const currentSeq = ++blocksReqSeq;

            fetch(blocksPreviewUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    _csrf_token: blocksPreviewCsrf,
                    blocksJson: blocksInput.value || '[]',
                }),
            })
                .then(async (res) => {
                    const checked = await handleAdminFetchResponse(res);
                    if (checked.sessionExpired || !res.ok) return null;
                    return checked.data;
                })
                .then((data) => {
                    if (!data || currentSeq !== blocksReqSeq) return;
                    const liveDoc = getIframeDoc();
                    const liveSlot = liveDoc?.querySelector('[data-live-blocks-container]');
                    if (!liveDoc || !liveSlot) return;

                    const parsed = new DOMParser().parseFromString(String(data.html || ''), 'text/html');
                    liveSlot.textContent = '';
                    Array.from(parsed.body.childNodes).forEach((node) => {
                        liveSlot.appendChild(liveDoc.importNode(node, true));
                    });

                    const section = liveSlot.closest('[data-live-blocks-section]');
                    if (section) {
                        section.hidden = (data.count || 0) === 0;
                    }
                    if ((data.count || 0) > 0) {
                        scrollIframeToElement(iframe.contentWindow, liveDoc, liveSlot);
                        setPreviewStatus('active', 'Blocs mis à jour dans l’aperçu (non enregistrés)');
                    } else {
                        restoreIdleOrActiveStatus();
                    }
                })
                .catch((err) => {
                    console.error('[Studio Admin][Blocks Preview]', err);
                });
        };

        blocksInput.addEventListener('change', () => {
            if (blocksTimer !== null) window.clearTimeout(blocksTimer);
            blocksTimer = window.setTimeout(requestBlocksPreview, 400);
        });
    }

    return {
        onAppearanceEdited: () => {
            appearanceEdited = true;
            syncAppearanceToIframe();
        },
    };
}
