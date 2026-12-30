import { resolveInputMediaUrl } from './preview-sync.js';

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

export function initPreviewTools({
    panel,
    iframe,
    applyViewportScale,
    onAppearanceEdited,
}) {
    if (!panel) return;

    const pageNameEl = panel.querySelector('[data-preview-page-name]');
    const externalLink = panel.querySelector('[data-preview-open-tab]');
    const defaultPageName = pageNameEl?.textContent?.trim() || 'Accueil';

    // Mise à jour .is-active sur les onglets ancres (ex. Apparence : Palette / Google)
    const anchorTabs = Array.from(document.querySelectorAll('[data-anchor-tab]'));
    anchorTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            anchorTabs.forEach((t) => t.classList.toggle('is-active', t === tab));
        });
    });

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

    // Apparence : synchronisation temps réel + retour auto sur l'onglet site hors SEO
    const appearanceForm = document.querySelector('[data-appearance-form]');
    if (appearanceForm) {
        const handleAppearanceChange = (event) => {
            onAppearanceEdited?.();
            if (!event.target.closest?.('[data-seo-group]')) {
                activatePreviewPane('site');
            }
        };
        appearanceForm.addEventListener('input', handleAppearanceChange);
        appearanceForm.addEventListener('change', handleAppearanceChange);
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
            if (pageNameEl) pageNameEl.textContent = file.name;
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
            if (pageNameEl) pageNameEl.textContent = 'CV-Clara-Chopard.pdf';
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
}
