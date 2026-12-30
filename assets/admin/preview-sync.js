const PAGE_LABELS = {
    '/': 'Accueil',
    '/en-cuisine': 'En cuisine',
    '/a-la-carte': 'À la carte',
    '/le-parcours': 'Le parcours',
    '/la-reservation': 'La réservation',
    '/mentions-legales': 'Mentions légales',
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

const resolveEditableKeyFromElement = (el) => {
    if (!el) return '';
    const name = el.getAttribute?.('name') || '';
    if (name && PHOTO_FIELD_TO_EDITABLE_KEY[name]) return PHOTO_FIELD_TO_EDITABLE_KEY[name];
    return name || el.id || '';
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
            window.setTimeout(() => highlightAndFocusField(target), 220);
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

    const loadPreviewUrl = (url, label = '') => {
        if (!iframe || !url) return;
        iframe.src = withAdminPreviewParam(url);
        const resolved = resolvePageLabel(url, label);
        if (pageNameEl) pageNameEl.textContent = resolved;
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

    const reloadIframe = () => {
        if (!iframe) return;
        try {
            iframe.contentWindow?.location.reload();
        } catch {
            iframe.src = iframe.src;
        }
    };

    refreshBtn?.addEventListener('click', reloadIframe);
    window.__portfolioRefreshPreview = reloadIframe;

    const getIframeDoc = () => {
        try {
            return iframe?.contentDocument || null;
        } catch {
            return null;
        }
    };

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

    const bindSpotlightFields = (form) => {
        if (!form) return;
        ['focusin', 'input', 'change'].forEach((evt) => {
            form.addEventListener(evt, (event) => {
                const key = resolveEditableKeyFromElement(event.target);
                if (key) spotlightInIframe(key, true);
            });
        });
    };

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

    return {
        onAppearanceEdited: () => {
            appearanceEdited = true;
            syncAppearanceToIframe();
        },
    };
}
