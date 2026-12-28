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

const hideEditChromeInIframe = (doc) => {
    if (!doc) return;
    doc.querySelector('.edit-mode-bar')?.remove();
    doc.body?.classList.remove('has-edit-bar');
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

export function initAdminPreview() {
    const panel = document.querySelector('[data-studio-preview]');
    const openDrawerBtn = document.querySelector('[data-preview-drawer-open]');
    const closeDrawerBtn = document.querySelector('[data-preview-drawer-close]');
    const backdrop = document.querySelector('[data-preview-backdrop]');

    const toggleDrawer = (open) => {
        if (!panel) return;
        panel.classList.toggle('is-open', open);
        backdrop?.classList.toggle('is-open', open);
        openDrawerBtn?.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    openDrawerBtn?.addEventListener('click', () => toggleDrawer(true));
    closeDrawerBtn?.addEventListener('click', () => toggleDrawer(false));
    backdrop?.addEventListener('click', () => toggleDrawer(false));

    if (!panel) return;

    const iframe = panel.querySelector('[data-preview-iframe]');
    const viewport = panel.querySelector('[data-preview-viewport]');
    const urlLabel = panel.querySelector('[data-preview-url]');
    const externalLink = panel.querySelector('[data-preview-open-tab]');
    const refreshBtn = panel.querySelector('[data-preview-refresh]');

    // Switch Desktop / Mobile (390px)
    panel.querySelectorAll('[data-preview-device]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const isMobile = btn.getAttribute('data-preview-device') === 'mobile';
            viewport?.classList.toggle('is-mobile', isMobile);
            panel.querySelectorAll('[data-preview-device]').forEach((b) => b.classList.toggle('is-active', b === btn));
        });
    });

    // Changement d'URL de l'iframe via onglets ou boutons « Aperçu » dans les listes
    const loadPreviewUrl = (url, label = '') => {
        if (!iframe || !url) return;
        iframe.src = url;
        if (urlLabel) urlLabel.textContent = label || url;
        if (externalLink) externalLink.href = url;
    };

    panel.querySelectorAll('[data-preview-src]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const url = btn.getAttribute('data-preview-src') || '';
            loadPreviewUrl(url);
            panel.querySelectorAll('[data-preview-src]').forEach((b) => b.classList.toggle('is-active', b === btn));
        });
    });

    // Bascule entre volets (ex. Carte live / Page réelle)
    panel.querySelectorAll('[data-preview-pane-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.getAttribute('data-preview-pane-toggle');
            panel.querySelectorAll('[data-preview-pane]').forEach((pane) => {
                pane.hidden = pane.getAttribute('data-preview-pane') !== target;
            });
            panel.querySelectorAll('[data-preview-pane-toggle]').forEach((b) => b.classList.toggle('is-active', b === btn));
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

    // Clic sur « Aperçu » dans les listes Projets / Le parcours
    document.querySelectorAll('[data-preview-load]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const url = btn.getAttribute('data-preview-load') || '';
            const title = btn.getAttribute('data-preview-title') || url;
            loadPreviewUrl(url, title);
            document.querySelectorAll('.admin-row.is-preview-active').forEach((r) => r.classList.remove('is-preview-active'));
            btn.closest('.admin-row')?.classList.add('is-preview-active');
            toggleDrawer(true);
        });
    });

    // Pont DOM same-origin sur chargement de l'iframe
    const getIframeDoc = () => {
        try {
            return iframe?.contentDocument || null;
        } catch {
            return null;
        }
    };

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

        const skillsSection = doc.querySelector('#skills-title')?.closest('section');
        if (skillsSection) skillsSection.style.display = showSkills ? '' : 'none';

        const nextStepsSection = doc.querySelector('section.next-steps');
        if (nextStepsSection) nextStepsSection.style.display = showNextSteps ? '' : 'none';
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
                const path = val(`bio_img_${key}`);
                const img = doc.querySelector(`.bio-mosaic__frame--${key} img`);
                if (img && path) img.src = path.startsWith('uploads/') ? `/${path}` : `/assets/${path}`;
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
            const introImg = doc.querySelector('.about-intro__photo img');
            const introPath = val('about_intro_photo');
            if (introImg && introPath) introImg.src = introPath.startsWith('uploads/') ? `/${introPath}` : `/assets/${introPath}`;

            const hatCards = doc.querySelectorAll('.hat-card');
            [0, 1].forEach((idx) => {
                const card = hatCards[idx];
                if (!card) return;
                const h3 = card.querySelector('h3');
                const p = card.querySelector('p');
                const img = card.querySelector('img');
                if (h3 && form.querySelector(`[name="hat_title_${idx}"]`)) h3.textContent = val(`hat_title_${idx}`);
                if (p && form.querySelector(`[name="hat_text_${idx}"]`)) p.textContent = val(`hat_text_${idx}`);
                const path = val(`hat_image_${idx}`);
                if (img && path) img.src = path.startsWith('uploads/') ? `/${path}` : `/assets/${path}`;
            });

            const pillarLists = doc.querySelectorAll('.pillar-card__list');
            if (pillarLists[0]) setIframeList(doc, '.pillar-card:nth-child(1) .pillar-card__list', val('passions'));
            if (doc.querySelector('.tag-list--centered')) setIframeList(doc, '.tag-list--centered', val('qualities'), 'tag-item');
            if (pillarLists[1]) setIframeList(doc, '.pillar-card:nth-child(3) .pillar-card__list', val('values'));
            const techList = doc.querySelector('.expertise-box .pillar-card__list');
            if (techList) setIframeList(doc, '.expertise-box .pillar-card__list', val('technical_skills'));
        } else if (tab === 'coordonnees') {
            setIframeText(doc, '#highlight-exp-title', val('hl_title'));
            setIframeText(doc, '.highlight-exp__quote', val('hl_quote'));
            const desc = doc.querySelector('.highlight-exp__text > p');
            if (desc) desc.textContent = val('hl_description');
            const badge = doc.querySelector('.highlight-exp .badge--terra');
            if (badge) badge.textContent = `${val('hl_badge')} · ${val('hl_period')}`;
            const hlImg = doc.querySelector('.highlight-collage__main img');
            const hlPath = val('hl_image');
            if (hlImg && hlPath) hlImg.src = hlPath.startsWith('uploads/') ? `/${hlPath}` : `/assets/${hlPath}`;
        }
    };

    iframe?.addEventListener('load', () => {
        const doc = getIframeDoc();
        if (!doc) return;
        hideEditChromeInIframe(doc);
        syncAppearanceToIframe();
        syncContentsToIframe();
    });

    // Liaisons en direct formulaire -> iframe
    const appearanceForm = document.querySelector('[data-appearance-form]');
    if (appearanceForm) {
        appearanceForm.addEventListener('input', syncAppearanceToIframe);
        appearanceForm.addEventListener('change', syncAppearanceToIframe);
    }

    const contentsForm = document.querySelector('[data-contents-form]');
    if (contentsForm) {
        contentsForm.addEventListener('input', syncContentsToIframe);
        contentsForm.addEventListener('change', syncContentsToIframe);
    }

    // Simulateur Google SERP temps réel (/admin/apparence)
    const serpTitle = panel.querySelector('[data-serp-title]');
    const serpDesc = panel.querySelector('[data-serp-desc]');
    const serpUrl = panel.querySelector('[data-serp-url]');
    const serpPageLabel = panel.querySelector('[data-serp-page-label]');
    const seoGroups = Array.from(document.querySelectorAll('[data-seo-group]'));

    const updateSerpForGroup = (group) => {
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
    };

    seoGroups.forEach((group, index) => {
        const pageKey = group.getAttribute('data-seo-group') || 'home';
        const titleInput = group.querySelector(`[name="seo_title_${pageKey}"]`);
        const descInput = group.querySelector(`[name="seo_desc_${pageKey}"]`);
        [titleInput, descInput].forEach((input) => {
            input?.addEventListener('focus', () => updateSerpForGroup(group));
            input?.addEventListener('input', () => updateSerpForGroup(group));
        });
        group.addEventListener('click', () => updateSerpForGroup(group));
        setCounterState(group.querySelector('[data-counter="title"]'), (titleInput?.value || '').trim().length, 60);
        setCounterState(group.querySelector('[data-counter="desc"]'), (descInput?.value || '').trim().length, 155);
        if (index === 0) updateSerpForGroup(group);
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
            if (urlLabel) urlLabel.textContent = file.name;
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
            if (urlLabel) urlLabel.textContent = 'CV-Clara-Chopard.pdf';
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
            const imgPath = val('cover') || val('imagePath');
            const localPreview = liveForm.querySelector('[data-media-target-preview]');
            if (imgEl && localPreview?.src && localPreview.src.startsWith('blob:')) {
                imgEl.src = localPreview.src;
                imgEl.hidden = false;
            } else if (imgEl && imgPath) {
                imgEl.src = imgPath.startsWith('uploads/') ? `/${imgPath}` : `/assets/${imgPath}`;
                imgEl.hidden = false;
            }
        };

        liveForm.addEventListener('input', updateLiveCard);
        liveForm.addEventListener('change', updateLiveCard);
        updateLiveCard();
    }
}
