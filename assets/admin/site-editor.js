import { handleAdminFetchResponse, openStudioConfirm, showAdminToast } from './controls.js';

const KEY_TO_SECTION_MAP = {
    accueil: {
        hero_eyebrow: 'home_hero',
        hero_title: 'home_hero',
        hero_subtitle: 'home_hero',
        hero_lead: 'home_hero',
        status_hero_meta: 'home_hero',
        status_short: 'home_hero',
        bio_title: 'home_bio',
        bio_paragraphs: 'home_bio',
        'bio-img-dish': 'home_bio',
        'bio-img-portrait': 'home_bio',
        'bio-img-spices': 'home_bio',
        skill_title_0: 'home_skills',
        skill_title_1: 'home_skills',
        skill_items_0: 'home_skills',
        skill_items_1: 'home_skills',
        skills: 'home_display',
        'next-steps': 'home_display',
        'a-la-carte-showcase': 'home_display',
    },
    'en-cuisine': {
        about_subtitle: 'about_intro',
        about_presentation: 'about_intro',
        'about-intro-photo': 'about_intro',
        about_intro_photo_alt: 'about_intro',
        hat_title_0: 'about_hats',
        hat_title_1: 'about_hats',
        hat_text_0: 'about_hats',
        hat_text_1: 'about_hats',
        'hat-img-0': 'about_hats',
        'hat-img-1': 'about_hats',
        passions: 'about_pillars',
        qualities: 'about_pillars',
        values: 'about_pillars',
        technical_skills: 'about_expertise',
        languages: 'about_expertise',
    },
    'le-parcours': {
        hl_badge: 'journey_highlight',
        hl_period: 'journey_highlight',
        hl_title: 'journey_highlight',
        hl_quote: 'journey_highlight',
        hl_description: 'journey_highlight',
        'hl-image': 'journey_highlight',
    },
    'la-reservation': {
        status_contact_title: 'reservation_availability',
        status_contact_text: 'reservation_availability',
        contact_email: 'reservation_contact',
        contact_phone: 'reservation_contact',
        contact_city: 'reservation_contact',
        contact_mobility: 'reservation_contact',
        linkedin_url: 'reservation_contact',
    },
};

const parseJsonAttr = (el, name, fallback) => {
    try {
        return JSON.parse(el.getAttribute(name) || '') || fallback;
    } catch (err) {
        console.error(`[Studio Admin][Site Editor] Invalid JSON in ${name}`, err);
        return fallback;
    }
};

const renderAjaxErrors = (box, errors) => {
    if (!box) return;
    box.textContent = '';
    if (!Array.isArray(errors) || errors.length === 0) {
        box.hidden = true;
        return;
    }
    errors.forEach((msg) => {
        const p = document.createElement('p');
        p.textContent = String(msg);
        box.appendChild(p);
    });
    box.hidden = false;
};

const collectFormPayload = (form) => {
    const data = {};
    form.querySelectorAll('input, select, textarea').forEach((el) => {
        const name = el.getAttribute('name');
        if (!name || el.disabled) return;
        if (el.type === 'checkbox') {
            data[name] = el.checked ? '1' : '0';
        } else if (el.type === 'radio') {
            if (el.checked) data[name] = el.value;
        } else if (el.type !== 'file') {
            data[name] = el.value ?? '';
        }
    });
    return data;
};

const readControlVal = (el) => {
    if (el.type === 'checkbox' || el.type === 'radio') return el.checked ? '1' : '0';
    return el.value ?? '';
};

const writeControlVal = (el, val) => {
    if (el.type === 'checkbox' || el.type === 'radio') {
        el.checked = val === '1';
    } else if (el.type !== 'file') {
        el.value = val;
    }
};

const takeFormSnapshot = (form) => {
    if (!form) return null;
    const controls = [];
    form.querySelectorAll('input, select, textarea').forEach((el) => {
        const name = el.getAttribute('name');
        if (!name || el.type === 'button' || el.type === 'submit' || el.type === 'file') return;
        controls.push({
            el,
            value: readControlVal(el),
            resolvedUrl: el.hasAttribute('data-resolved-url') ? (el.getAttribute('data-resolved-url') || '') : null,
        });
    });
    const images = [];
    form.querySelectorAll('[data-media-target-preview]').forEach((img) => {
        images.push({
            el: img,
            src: img.getAttribute('src') || '',
            hidden: img.hidden,
        });
    });
    return { controls, images };
};

const isSnapshotDirty = (snapshot) => {
    if (!snapshot) return false;
    return snapshot.controls.some((item) => readControlVal(item.el) !== item.value);
};

const restoreFormSnapshot = (form, snapshot) => {
    if (!form || !snapshot) return;
    let blocksChanged = false;
    snapshot.controls.forEach((item) => {
        if (item.el.hasAttribute('data-blocks-input') && item.el.value !== item.value) {
            blocksChanged = true;
        }
        writeControlVal(item.el, item.value);
        if (item.resolvedUrl !== null) {
            item.el.setAttribute('data-resolved-url', item.resolvedUrl);
        }
    });
    snapshot.images.forEach((item) => {
        item.el.setAttribute('src', item.src);
        item.el.hidden = item.hidden;
    });
    if (blocksChanged) {
        form.querySelectorAll('[data-block-builder]').forEach((builder) => {
            builder.dispatchEvent(new CustomEvent('studio:blocks-restore'));
        });
    }
};

export function initSiteEditor() {
    const root = document.querySelector('[data-site-editor]');
    if (!root) return;

    const page = root.getAttribute('data-editor-page') || 'accueil';
    const saveContentUrl = root.getAttribute('data-save-content-url') || '';
    const saveContentCsrf = root.getAttribute('data-save-content-csrf') || '';
    const projQuickTpl = root.getAttribute('data-project-quick-url-tpl') || '';
    const projToggleTpl = root.getAttribute('data-project-toggle-url-tpl') || '';
    const projCsrf = root.getAttribute('data-project-quick-csrf') || '';
    const jourQuickTpl = root.getAttribute('data-journey-quick-url-tpl') || '';
    const jourToggleTpl = root.getAttribute('data-journey-toggle-url-tpl') || '';
    const jourCsrf = root.getAttribute('data-journey-quick-csrf') || '';

    const projectsMap = new Map();
    parseJsonAttr(root, 'data-editor-projects', []).forEach((p) => {
        if (p && p.id) projectsMap.set(String(p.id), p);
    });

    const journeyMap = new Map();
    parseJsonAttr(root, 'data-editor-journey', []).forEach((e) => {
        if (e && e.id) journeyMap.set(String(e.id), e);
    });

    const outline = root.querySelector('[data-editor-outline]');
    const inspector = root.querySelector('[data-editor-inspector]');
    const inspectorTitle = root.querySelector('[data-inspector-title]');
    const backBtn = root.querySelector('[data-editor-back]');
    const panels = Array.from(root.querySelectorAll('[data-inspector-panel]'));

    let activePanelId = '';
    let activeForm = null;
    let activeSnapshot = null;
    let activeTargetMeta = null; // { type: 'section'|'project'|'journey', id: string }
    let isSaving = false;

    const isInspectorOpen = () => Boolean(inspector && !inspector.hidden);
    const isActiveDirty = () => Boolean(isInspectorOpen() && activeForm && isSnapshotDirty(activeSnapshot));

    const updateInspectorDirtyUi = (form = activeForm) => {
        if (!form) return;
        const dirty = isSnapshotDirty(activeSnapshot);
        const pill = form.querySelector('[data-inspector-dirty-indicator]');
        const pillText = pill?.querySelector('[data-dirty-text]');
        const saveBtn = form.querySelector('[data-save-btn]');
        if (pill) {
            pill.classList.toggle('is-dirty', dirty);
        }
        if (pillText) {
            pillText.textContent = dirty ? 'Modifications non enregistrées' : 'Enregistré';
        }
        if (saveBtn) {
            saveBtn.classList.toggle('is-dirty', dirty);
        }
    };

    const pulseSavedRow = (meta) => {
        if (!meta) return;
        let targets = [];
        if (meta.type === 'section') {
            targets = Array.from(root.querySelectorAll(`[data-open-section="${CSS.escape(meta.id)}"]`));
        } else if (meta.type === 'project') {
            targets = Array.from(root.querySelectorAll(`[data-project-row="${CSS.escape(meta.id)}"]`));
        } else if (meta.type === 'journey') {
            targets = Array.from(root.querySelectorAll(`[data-journey-row="${CSS.escape(meta.id)}"]`));
        }
        targets.forEach((el) => {
            el.classList.remove('is-just-saved');
            void el.offsetWidth;
            el.classList.add('is-just-saved');
            window.setTimeout(() => el.classList.remove('is-just-saved'), 2400);
        });
    };

    const updateOutlinePreview = (sectionId, payload) => {
        const previewEl = root.querySelector(`[data-outline-preview="${CSS.escape(sectionId)}"]`);
        if (!previewEl || !payload) return;
        const map = {
            home_hero: payload.hero_title,
            home_bio: payload.bio_title,
            about_intro: payload.about_subtitle,
            journey_highlight: payload.hl_title,
            reservation_availability: payload.status_contact_title,
            reservation_contact: payload.contact_city,
        };
        const nextText = typeof map[sectionId] === 'string' ? map[sectionId].trim() : '';
        if (nextText) {
            previewEl.textContent = nextText;
        }
    };

    const setActiveFormState = (panel, meta) => {
        activePanelId = panel?.getAttribute('data-inspector-panel') || '';
        activeForm = panel?.querySelector('form') || null;
        activeTargetMeta = meta;
        activeSnapshot = takeFormSnapshot(activeForm);
        updateInspectorDirtyUi(activeForm);
    };

    const clearLeftPreviewHighlight = () => {
        root.querySelectorAll('.is-preview-active').forEach((el) => el.classList.remove('is-preview-active'));
    };

    const setLeftPreviewHighlight = (action) => {
        clearLeftPreviewHighlight();
        if (!action) return;
        const safeId = typeof CSS !== 'undefined' && typeof CSS.escape === 'function' ? CSS.escape(String(action.id)) : String(action.id);
        let selector = '';
        if (action.kind === 'section') {
            selector = `[data-open-section="${safeId}"]`;
        } else if (action.kind === 'project') {
            selector = `[data-project-row="${safeId}"]`;
        } else if (action.kind === 'journey') {
            selector = `[data-journey-row="${safeId}"]`;
        }
        if (!selector) return;
        root.querySelectorAll(selector).forEach((el) => el.classList.add('is-preview-active'));
    };

    const showOutline = (savedMeta = null) => {
        clearLeftPreviewHighlight();
        if (inspector) inspector.hidden = true;
        if (outline) outline.hidden = false;
        panels.forEach((p) => { p.hidden = true; });
        activePanelId = '';
        activeForm = null;
        activeSnapshot = null;
        activeTargetMeta = null;
        if (savedMeta) {
            window.requestAnimationFrame(() => pulseSavedRow(savedMeta));
        }
    };

    const refreshPreviewPreserveScroll = () => {
        if (typeof window.__portfolioRefreshPreview === 'function') {
            window.__portfolioRefreshPreview();
        }
    };

    const focusKeyInPanel = (panel, key) => {
        if (!panel) return;
        window.requestAnimationFrame(() => {
            const editorContainer = document.querySelector('.studio-editor');
            if (editorContainer && editorContainer.scrollTop > 0) {
                editorContainer.scrollTo({ top: 0, behavior: 'smooth' });
            } else {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
            const safeKey = key && typeof CSS !== 'undefined' && typeof CSS.escape === 'function' ? CSS.escape(key) : key;
            const field = safeKey
                ? (panel.querySelector(`#${safeKey}`) || panel.querySelector(`[name="${safeKey}"]`))
                : panel.querySelector('input:not([type="hidden"]), textarea, select');
            if (!field) return;
            const target = (field.type === 'hidden')
                ? (field.closest('[data-media-field]')?.querySelector('[data-open-media-picker]') || field)
                : field;
            if (target && typeof target.focus === 'function') {
                target.focus({ preventScroll: true });
            }
        });
    };

    const animateInspectorOpen = () => {
        if (!inspector) return;
        inspector.classList.remove('is-entering');
        void inspector.offsetWidth;
        inspector.classList.add('is-entering');
    };

    const openSection = (sectionId, explicitTitle = '', focusKey = '') => {
        const panel = root.querySelector(`[data-inspector-panel="${sectionId}"]`);
        if (!panel || !inspector || !outline) return false;

        outline.hidden = true;
        inspector.hidden = false;
        panels.forEach((p) => { p.hidden = p !== panel; });

        const btn = root.querySelector(`[data-open-section="${sectionId}"]`);
        const title = explicitTitle || btn?.getAttribute('data-section-title') || sectionId;
        if (inspectorTitle) inspectorTitle.textContent = title;
        renderAjaxErrors(panel.querySelector('[data-ajax-errors]'), []);
        setActiveFormState(panel, { type: 'section', id: sectionId });
        animateInspectorOpen();
        focusKeyInPanel(panel, focusKey);
        return true;
    };

    const openProjectQuick = (id) => {
        const proj = projectsMap.get(String(id));
        const panel = root.querySelector('[data-inspector-panel="quick_project"]');
        if (!proj || !panel || !inspector || !outline) return false;

        outline.hidden = true;
        inspector.hidden = false;
        panels.forEach((p) => { p.hidden = p !== panel; });

        if (inspectorTitle) inspectorTitle.textContent = `Projet : ${proj.title}`;
        const form = panel.querySelector('[data-quick-project-form]');
        if (!form) return false;
        renderAjaxErrors(form.querySelector('[data-ajax-errors]'), []);

        const setVal = (sel, val) => {
            const el = form.querySelector(sel);
            if (el) el.value = val ?? '';
        };
        setVal('[data-qp-id]', String(proj.id));
        setVal('[data-qp-title]', proj.title);
        setVal('[data-qp-subtitle]', proj.subtitle);
        setVal('[data-qp-category]', proj.category);
        setVal('[data-qp-year]', proj.yearLabel);
        setVal('[data-qp-discipline]', proj.discipline);
        setVal('[data-qp-summary]', proj.summary);
        setVal('[data-qp-cover]', proj.cover);

        const coverInput = form.querySelector('[data-qp-cover]');
        if (coverInput) coverInput.setAttribute('data-resolved-url', proj.coverUrl || '');
        const coverImg = form.querySelector('[data-qp-cover-preview]');
        if (coverImg) {
            if (proj.coverUrl) {
                coverImg.src = proj.coverUrl;
                coverImg.hidden = false;
            } else {
                coverImg.src = '';
                coverImg.hidden = true;
            }
        }
        const pubCheck = form.querySelector('[data-qp-published]');
        if (pubCheck) pubCheck.checked = Boolean(proj.published);
        const fullLink = form.querySelector('[data-qp-full-link]');
        if (fullLink) fullLink.href = proj.editUrl || '#';
        setActiveFormState(panel, { type: 'project', id: String(proj.id) });
        animateInspectorOpen();
        focusKeyInPanel(panel, 'qp_title');
        return true;
    };

    const openJourneyQuick = (id) => {
        const entry = journeyMap.get(String(id));
        const panel = root.querySelector('[data-inspector-panel="quick_journey"]');
        if (!entry || !panel || !inspector || !outline) return false;

        outline.hidden = true;
        inspector.hidden = false;
        panels.forEach((p) => { p.hidden = p !== panel; });

        if (inspectorTitle) inspectorTitle.textContent = `Parcours : ${entry.title}`;
        const form = panel.querySelector('[data-quick-journey-form]');
        if (!form) return false;
        renderAjaxErrors(form.querySelector('[data-ajax-errors]'), []);

        const setVal = (sel, val) => {
            const el = form.querySelector(sel);
            if (el) el.value = val ?? '';
        };
        setVal('[data-qj-id]', String(entry.id));
        setVal('[data-qj-title]', entry.title);
        setVal('[data-qj-org]', entry.organization);
        setVal('[data-qj-period]', entry.period);
        setVal('[data-qj-badge]', entry.badge);
        setVal('[data-qj-bullets]', entry.bulletsText);
        setVal('[data-qj-image]', entry.image);

        const imgInput = form.querySelector('[data-qj-image]');
        if (imgInput) imgInput.setAttribute('data-resolved-url', entry.imageUrl || '');
        const imgEl = form.querySelector('[data-qj-image-preview]');
        if (imgEl) {
            if (entry.imageUrl) {
                imgEl.src = entry.imageUrl;
                imgEl.hidden = false;
            } else {
                imgEl.src = '';
                imgEl.hidden = true;
            }
        }
        const pubCheck = form.querySelector('[data-qj-published]');
        if (pubCheck) pubCheck.checked = Boolean(entry.isPublished);
        const fullLink = form.querySelector('[data-qj-full-link]');
        if (fullLink) fullLink.href = entry.editUrl || '#';
        setActiveFormState(panel, { type: 'journey', id: String(entry.id) });
        animateInspectorOpen();
        focusKeyInPanel(panel, 'qj_title');
        return true;
    };

    const setBtnLoading = (btn, loading) => {
        if (!btn) return;
        btn.disabled = loading;
        btn.classList.toggle('is-loading', loading);
        btn.setAttribute('aria-busy', loading ? 'true' : 'false');
    };

    const updateEyeIcon = (btn, visible, titleOn, titleOff, labelOn, labelOff) => {
        if (!btn) return;
        btn.setAttribute('title', visible ? titleOn : titleOff);
        btn.setAttribute('aria-label', visible ? labelOn : labelOff);
        const oldSvg = btn.querySelector('svg');
        const svgNS = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '1.9');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        if (visible) {
            const p = document.createElementNS(svgNS, 'path');
            p.setAttribute('d', 'M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z');
            const c = document.createElementNS(svgNS, 'circle');
            c.setAttribute('cx', '12');
            c.setAttribute('cy', '12');
            c.setAttribute('r', '3');
            svg.append(p, c);
        } else {
            [
                'M9.88 9.88a3 3 0 1 0 4.24 4.24',
                'M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68',
                'M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61',
            ].forEach((d) => {
                const p = document.createElementNS(svgNS, 'path');
                p.setAttribute('d', d);
                svg.appendChild(p);
            });
            const l = document.createElementNS(svgNS, 'line');
            l.setAttribute('x1', '2');
            l.setAttribute('x2', '22');
            l.setAttribute('y1', '2');
            l.setAttribute('y2', '22');
            svg.appendChild(l);
        }
        if (oldSvg) {
            oldSvg.replaceWith(svg);
        } else {
            btn.appendChild(svg);
        }
    };

    const updateProjectRowDom = (proj) => {
        root.querySelectorAll(`[data-project-row="${proj.id}"]`).forEach((row) => {
            const titleEl = row.querySelector('[data-project-row-title]');
            if (titleEl) titleEl.textContent = proj.title;
            const metaEl = row.querySelector('[data-project-row-meta]');
            if (metaEl) {
                const parts = row.classList.contains('editor-outline__item--project')
                    ? [proj.categoryLabel, proj.yearLabel]
                    : [proj.discipline, proj.yearLabel];
                metaEl.textContent = parts.filter(Boolean).join(' · ');
            }
            const catEl = row.querySelector('[data-project-row-cat]');
            if (catEl) catEl.textContent = proj.categoryLabel;
            const badgeEl = row.querySelector('[data-project-row-badge]');
            if (badgeEl) {
                badgeEl.textContent = proj.published ? 'Publié' : 'Brouillon';
                badgeEl.classList.toggle('admin-badge--published', Boolean(proj.published));
                badgeEl.classList.toggle('admin-badge--draft', !proj.published);
            }
            row.classList.toggle('is-draft', !proj.published);
            updateEyeIcon(
                row.querySelector('[data-quick-toggle-project]'),
                Boolean(proj.published),
                'Passer en brouillon',
                'Publier',
                `Masquer ${proj.title}`,
                `Publier ${proj.title}`
            );
            const thumb = row.querySelector('[data-project-row-thumb]');
            if (thumb && proj.coverUrl) thumb.src = proj.coverUrl;
        });
    };

    const updateJourneyRowDom = (entry) => {
        root.querySelectorAll(`[data-journey-row="${entry.id}"]`).forEach((row) => {
            const titleEl = row.querySelector('[data-journey-row-title]');
            if (titleEl) titleEl.textContent = entry.title;
            const metaEl = row.querySelector('[data-journey-row-meta]');
            if (metaEl) metaEl.textContent = [entry.organization, entry.period].filter(Boolean).join(' · ');
            const badgeEl = row.querySelector('[data-journey-row-badge]');
            if (badgeEl) {
                badgeEl.textContent = entry.isPublished ? 'Visible' : 'Masqué';
                badgeEl.classList.toggle('admin-badge--published', Boolean(entry.isPublished));
                badgeEl.classList.toggle('admin-badge--draft', !entry.isPublished);
            }
            row.classList.toggle('is-draft', !entry.isPublished);
            updateEyeIcon(
                row.querySelector('[data-quick-toggle-journey]'),
                Boolean(entry.isPublished),
                'Masquer',
                'Afficher',
                `Masquer ${entry.title}`,
                `Afficher ${entry.title}`
            );
            const thumb = row.querySelector('[data-journey-row-thumb]');
            if (entry.image && entry.imageUrl) {
                if (thumb) {
                    thumb.src = entry.imageUrl;
                    thumb.alt = entry.title || '';
                } else {
                    const img = document.createElement('img');
                    img.src = entry.imageUrl;
                    img.alt = entry.title || '';
                    img.className = 'admin-row__thumb';
                    img.setAttribute('data-journey-row-thumb', '');
                    const handle = row.querySelector('[data-drag-handle]');
                    if (handle) {
                        handle.insertAdjacentElement('afterend', img);
                    } else {
                        row.prepend(img);
                    }
                }
                row.classList.remove('admin-row--no-thumb');
            } else {
                if (thumb) thumb.remove();
                row.classList.add('admin-row--no-thumb');
            }
        });
    };

    const saveContentForm = async (form, { returnToOutline = true } = {}) => {
        const section = form.getAttribute('data-section') || '';
        const errorBox = form.querySelector('[data-ajax-errors]');
        const submitBtn = form.querySelector('[data-save-btn]');
        renderAjaxErrors(errorBox, []);
        setBtnLoading(submitBtn, true);

        try {
            const formData = collectFormPayload(form);
            const payload = {
                ...formData,
                _csrf_token: saveContentCsrf,
                section,
            };
            const res = await fetch(saveContentUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify(payload),
            });
            const checked = await handleAdminFetchResponse(res);
            if (checked.sessionExpired) return false;
            const data = checked.data || {};
            if (!res.ok || !data.ok) {
                renderAjaxErrors(errorBox, data.errors || ['Impossible d’enregistrer cette section.']);
                return false;
            }
            updateOutlinePreview(section, formData);
            activeSnapshot = takeFormSnapshot(form);
            updateInspectorDirtyUi(form);
            const hasWarnings = Array.isArray(data.warnings) && data.warnings.length > 0;
            if (hasWarnings) {
                renderAjaxErrors(errorBox, data.warnings);
                showAdminToast(data.warnings[0], 'error');
            } else {
                showAdminToast(data.message || 'Section enregistrée.');
            }
            refreshPreviewPreserveScroll();
            if (returnToOutline && !hasWarnings) {
                showOutline({ type: 'section', id: section });
            }
            return true;
        } catch {
            renderAjaxErrors(errorBox, ['Erreur réseau pendant l’enregistrement. Veuillez réessayer.']);
            return false;
        } finally {
            setBtnLoading(submitBtn, false);
        }
    };

    const saveQuickProjectForm = async (form, { returnToOutline = true } = {}) => {
        const id = form.querySelector('[data-qp-id]')?.value || '';
        const errorBox = form.querySelector('[data-ajax-errors]');
        const submitBtn = form.querySelector('[data-save-btn]');
        if (!id || !projQuickTpl) return false;

        renderAjaxErrors(errorBox, []);
        setBtnLoading(submitBtn, true);
        try {
            const payload = { ...collectFormPayload(form), _csrf_token: projCsrf };
            const res = await fetch(projQuickTpl.replace('__ID__', encodeURIComponent(id)), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify(payload),
            });
            const checked = await handleAdminFetchResponse(res);
            if (checked.sessionExpired) return false;
            const data = checked.data || {};
            if (!res.ok || !data.ok) {
                renderAjaxErrors(errorBox, data.errors || ['Impossible de sauvegarder ce projet.']);
                return false;
            }
            const existing = projectsMap.get(String(id)) || {};
            const coverImg = form.querySelector('[data-qp-cover-preview]');
            const updated = {
                ...existing,
                ...data.project,
                coverUrl: (coverImg && !coverImg.hidden && coverImg.getAttribute('src')) || existing.coverUrl || '',
            };
            projectsMap.set(String(id), updated);
            updateProjectRowDom(updated);
            if (inspectorTitle) inspectorTitle.textContent = `Projet : ${updated.title}`;
            activeSnapshot = takeFormSnapshot(form);
            updateInspectorDirtyUi(form);
            showAdminToast(data.message || 'Projet mis à jour.');
            refreshPreviewPreserveScroll();
            if (returnToOutline) {
                showOutline({ type: 'project', id: String(updated.id) });
            }
            return true;
        } catch {
            renderAjaxErrors(errorBox, ['Erreur réseau pendant l’enregistrement du projet.']);
            return false;
        } finally {
            setBtnLoading(submitBtn, false);
        }
    };

    const saveQuickJourneyForm = async (form, { returnToOutline = true } = {}) => {
        const id = form.querySelector('[data-qj-id]')?.value || '';
        const errorBox = form.querySelector('[data-ajax-errors]');
        const submitBtn = form.querySelector('[data-save-btn]');
        if (!id || !jourQuickTpl) return false;

        renderAjaxErrors(errorBox, []);
        setBtnLoading(submitBtn, true);
        try {
            const payload = { ...collectFormPayload(form), _csrf_token: jourCsrf };
            const res = await fetch(jourQuickTpl.replace('__ID__', encodeURIComponent(id)), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify(payload),
            });
            const checked = await handleAdminFetchResponse(res);
            if (checked.sessionExpired) return false;
            const data = checked.data || {};
            if (!res.ok || !data.ok) {
                renderAjaxErrors(errorBox, data.errors || ['Impossible de sauvegarder cette étape.']);
                return false;
            }
            const existing = journeyMap.get(String(id)) || {};
            const imgEl = form.querySelector('[data-qj-image-preview]');
            const updated = {
                ...existing,
                ...data.entry,
                imageUrl: data.entry.image
                    ? ((imgEl && !imgEl.hidden && imgEl.getAttribute('src')) || existing.imageUrl || '')
                    : '',
            };
            journeyMap.set(String(id), updated);
            updateJourneyRowDom(updated);
            if (inspectorTitle) inspectorTitle.textContent = `Parcours : ${updated.title}`;
            activeSnapshot = takeFormSnapshot(form);
            updateInspectorDirtyUi(form);
            showAdminToast(data.message || 'Étape mise à jour.');
            refreshPreviewPreserveScroll();
            if (returnToOutline) {
                showOutline({ type: 'journey', id: String(updated.id) });
            }
            return true;
        } catch {
            renderAjaxErrors(errorBox, ['Erreur réseau pendant l’enregistrement de l’étape.']);
            return false;
        } finally {
            setBtnLoading(submitBtn, false);
        }
    };

    const saveActiveForm = async (opts = { returnToOutline: true }) => {
        if (!activeForm || isSaving) return false;
        if (typeof activeForm.checkValidity === 'function' && !activeForm.checkValidity()) {
            activeForm.reportValidity();
            return false;
        }
        isSaving = true;
        try {
            if (activeForm.hasAttribute('data-quick-project-form')) {
                return await saveQuickProjectForm(activeForm, opts);
            }
            if (activeForm.hasAttribute('data-quick-journey-form')) {
                return await saveQuickJourneyForm(activeForm, opts);
            }
            return await saveContentForm(activeForm, opts);
        } finally {
            isSaving = false;
        }
    };

    window.__studioEditorGuardNav = (href) => {
        guardExit(() => {
            window.location.href = href;
        });
    };

    const guardExit = async (proceedFn) => {
        if (!isActiveDirty()) {
            proceedFn();
            return;
        }
        const choice = await openStudioConfirm({
            title: 'Modifications non enregistrées',
            message: 'Vous avez des modifications en cours dans ce bloc. Que souhaitez-vous faire ?',
            primaryLabel: 'Enregistrer et continuer',
            secondaryLabel: 'Ignorer les modifications',
            cancelLabel: 'Rester ici',
        });
        if (choice === 'primary') {
            const ok = await saveActiveForm({ returnToOutline: false });
            if (ok) proceedFn();
        } else if (choice === 'secondary') {
            restoreFormSnapshot(activeForm, activeSnapshot);
            activeSnapshot = takeFormSnapshot(activeForm);
            updateInspectorDirtyUi(activeForm);
            refreshPreviewPreserveScroll();
            proceedFn();
        }
    };

    // Suivi en temps réel de l'état dirty sur tous les formulaires de l'éditeur
    root.querySelectorAll('[data-inspector-panel] form').forEach((form) => {
        const onFieldMutated = () => {
            if (form === activeForm) {
                renderAjaxErrors(form.querySelector('[data-ajax-errors]'), []);
                updateInspectorDirtyUi(form);
            }
        };
        form.addEventListener('input', onFieldMutated);
        form.addEventListener('change', onFieldMutated);
    });

    // Raccourci Ctrl+S / Cmd+S dans l'inspecteur actif
    window.addEventListener('keydown', (event) => {
        if (!((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's')) return;
        if (!isInspectorOpen() || !activeForm) return;
        event.preventDefault();
        saveActiveForm({ returnToOutline: true });
    });

    // Garde-fou fermeture / rechargement d'onglet
    window.addEventListener('beforeunload', (event) => {
        if (isActiveDirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // Liens Plan -> Inspecteur (+ synchronisation survol/clic vers l'aperçu droit)
    root.querySelectorAll('[data-open-section]').forEach((btn) => {
        btn.addEventListener('click', () => {
            openSection(btn.getAttribute('data-open-section') || '', btn.getAttribute('data-section-title') || '');
        });
    });
    root.querySelectorAll('[data-open-project]').forEach((btn) => {
        const pid = btn.getAttribute('data-open-project') || '';
        btn.addEventListener('mouseenter', () => {
            if (pid && typeof window.__portfolioSpotlightKey === 'function') {
                window.__portfolioSpotlightKey(`project_${pid}`, false);
            }
        });
        btn.addEventListener('click', () => {
            if (pid && typeof window.__portfolioSpotlightKey === 'function') {
                window.__portfolioSpotlightKey(`project_${pid}`, true);
            }
            openProjectQuick(pid);
        });
    });
    root.querySelectorAll('[data-open-journey]').forEach((btn) => {
        const jid = btn.getAttribute('data-open-journey') || '';
        btn.addEventListener('mouseenter', () => {
            if (jid && typeof window.__portfolioSpotlightKey === 'function') {
                window.__portfolioSpotlightKey(`journey_${jid}`, false);
            }
        });
        btn.addEventListener('click', () => {
            if (jid && typeof window.__portfolioSpotlightKey === 'function') {
                window.__portfolioSpotlightKey(`journey_${jid}`, true);
            }
            openJourneyQuick(jid);
        });
    });

    // Boutons Retour et Annuler protégés contre la perte de saisie
    backBtn?.addEventListener('click', () => {
        guardExit(() => showOutline());
    });
    root.querySelectorAll('[data-editor-cancel]').forEach((btn) => {
        btn.addEventListener('click', () => {
            guardExit(() => showOutline());
        });
    });

    // Retour via Échap quand aucune modale ni tiroir aperçu mobile n'est ouvert
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        const modalOpen = Boolean(document.querySelector('[data-media-modal]:not([hidden]), [data-studio-confirm-modal]:not([hidden])'));
        const drawerOpen = window.innerWidth < 1280 && Boolean(document.querySelector('.studio-preview.is-open'));
        if (modalOpen || drawerOpen) return;
        if (isInspectorOpen()) {
            event.preventDefault();
            guardExit(() => showOutline());
        }
    });

    // Garde-fou sur tous les liens de navigation (onglets de page, sidebar, topbar, fiche complète)
    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[href]');
        if (!link || !isActiveDirty()) return;
        if (event.ctrlKey || event.metaKey || event.shiftKey || link.target === '_blank') return;
        if (link.hasAttribute('data-preview-open-tab')) return;
        const href = link.getAttribute('href') || '';
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
        event.preventDefault();
        guardExit(() => {
            window.location.href = href;
        });
    });

    // Interception directe des clics dans l'aperçu (Sélection directe sans redirection)
    const resolveSelectAction = (key, targetSpec = '') => {
        const safeKey = String(key || '').trim();
        const safeSpec = String(targetSpec || '').trim();
        const [specType, specValue] = safeSpec.split(':');

        if (safeKey.startsWith('project_')) {
            const id = safeKey.slice('project_'.length);
            if (projectsMap.has(String(id))) return { kind: 'project', id, key: safeKey };
        }
        if (specType === 'project' && specValue && projectsMap.has(String(specValue))) {
            return { kind: 'project', id: specValue, key: safeKey };
        }
        if (safeKey.startsWith('journey_')) {
            const id = safeKey.slice('journey_'.length);
            if (journeyMap.has(String(id))) return { kind: 'journey', id, key: safeKey };
        }
        if (specType === 'journey' && specValue && journeyMap.has(String(specValue))) {
            return { kind: 'journey', id: specValue, key: safeKey };
        }
        if (specType === 'journey_highlight' && root.querySelector('[data-inspector-panel="journey_highlight"]')) {
            return { kind: 'section', id: 'journey_highlight', key: safeKey };
        }
        const pageMap = KEY_TO_SECTION_MAP[page] || {};
        const sectionId = pageMap[safeKey];
        if (sectionId && root.querySelector(`[data-inspector-panel="${sectionId}"]`)) {
            return { kind: 'section', id: sectionId, key: safeKey };
        }
        return null;
    };

    const runSelectAction = (action) => {
        if (action.kind === 'project') return openProjectQuick(action.id);
        if (action.kind === 'journey') return openJourneyQuick(action.id);
        return openSection(action.id, '', action.key);
    };

    const handlePreviewSelect = (key, targetSpec = '') => {
        const action = resolveSelectAction(key, targetSpec);
        if (!action) return false;

        const isSameOpenTarget = isInspectorOpen()
            && activeTargetMeta
            && activeTargetMeta.type === action.kind
            && activeTargetMeta.id === String(action.id);

        if (isSameOpenTarget) {
            if (action.kind === 'section') {
                focusKeyInPanel(root.querySelector(`[data-inspector-panel="${activePanelId}"]`), action.key);
            }
            return true;
        }

        if (isActiveDirty()) {
            guardExit(() => runSelectAction(action));
            return true;
        }

        return runSelectAction(action);
    };

    window.__studioEditorHandleSelect = handlePreviewSelect;
    window.addEventListener('studio:preview-select', (event) => {
        if (handlePreviewSelect(event.detail?.key || '', event.detail?.targetSpec || '')) {
            event.preventDefault();
        }
    });

    window.addEventListener('studio:preview-highlight', (event) => {
        const key = event.detail?.key || '';
        const mode = event.detail?.mode || 'clear';
        if (!key || mode === 'clear') {
            clearLeftPreviewHighlight();
            return;
        }
        const action = resolveSelectAction(key, event.detail?.targetSpec || '');
        setLeftPreviewHighlight(action);
    });

    // Soumission AJAX des sections de contenu (protégée par le verrou isSaving partagé)
    root.querySelectorAll('[data-ajax-editor-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            saveActiveForm({ returnToOutline: true });
        });
    });

    // Quick-Edit AJAX Projet
    const qpForm = root.querySelector('[data-quick-project-form]');
    qpForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        saveActiveForm({ returnToOutline: true });
    });

    // Quick-Edit AJAX Parcours
    const qjForm = root.querySelector('[data-quick-journey-form]');
    qjForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        saveActiveForm({ returnToOutline: true });
    });

    qjForm?.querySelector('[data-qj-clear-image]')?.addEventListener('click', () => {
        const input = qjForm.querySelector('[data-qj-image]');
        const img = qjForm.querySelector('[data-qj-image-preview]');
        if (input) {
            input.value = '';
            input.setAttribute('data-resolved-url', '');
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (img) {
            img.src = '';
            img.hidden = true;
        }
    });

    // Bascules de visibilité rapides AJAX (verrouillées contre le double-clic)
    root.querySelectorAll('[data-quick-toggle-project]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.getAttribute('data-quick-toggle-project') || '';
            if (!id || !projToggleTpl || btn.disabled) return;
            btn.disabled = true;
            try {
                const res = await fetch(projToggleTpl.replace('__ID__', encodeURIComponent(id)), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({ _csrf_token: projCsrf }),
                });
                const checked = await handleAdminFetchResponse(res);
                if (checked.sessionExpired) return;
                const data = checked.data || {};
                if (!res.ok || !data.ok) throw new Error('toggle_failed');
                const proj = projectsMap.get(String(id));
                if (proj) {
                    proj.published = Boolean(data.published);
                    updateProjectRowDom(proj);
                }
                showAdminToast(data.message || 'Visibilité mise à jour.');
                refreshPreviewPreserveScroll();
            } catch {
                showAdminToast('Impossible de changer la visibilité.', 'error');
            } finally {
                btn.disabled = false;
            }
        });
    });

    root.querySelectorAll('[data-quick-toggle-journey]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.getAttribute('data-quick-toggle-journey') || '';
            if (!id || !jourToggleTpl || btn.disabled) return;
            btn.disabled = true;
            try {
                const res = await fetch(jourToggleTpl.replace('__ID__', encodeURIComponent(id)), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({ _csrf_token: jourCsrf }),
                });
                const checked = await handleAdminFetchResponse(res);
                if (checked.sessionExpired) return;
                const data = checked.data || {};
                if (!res.ok || !data.ok) throw new Error('toggle_failed');
                const entry = journeyMap.get(String(id));
                if (entry) {
                    entry.isPublished = Boolean(data.isPublished);
                    updateJourneyRowDom(entry);
                }
                showAdminToast(data.message || 'Visibilité mise à jour.');
                refreshPreviewPreserveScroll();
            } catch {
                showAdminToast('Impossible de changer la visibilité.', 'error');
            } finally {
                btn.disabled = false;
            }
        });
    });

    // Ouverture automatique par paramètres URL (?section=, ?focus=, ?projet=, ?etape=)
    const params = new URLSearchParams(window.location.search);
    const sectionParam = params.get('section');
    const focusParam = params.get('focus');
    const projectParam = params.get('projet');
    const journeyParam = params.get('etape');

    if (projectParam) {
        openProjectQuick(projectParam);
    } else if (journeyParam) {
        openJourneyQuick(journeyParam);
    } else if (sectionParam) {
        openSection(sectionParam, '', focusParam || '');
    } else if (focusParam) {
        const mapped = (KEY_TO_SECTION_MAP[page] || {})[focusParam];
        if (mapped) openSection(mapped, '', focusParam);
    }
}
