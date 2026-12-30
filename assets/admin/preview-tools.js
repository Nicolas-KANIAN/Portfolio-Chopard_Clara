import { contrastRatioHex, resolveInputMediaUrl } from './preview-sync.js';
import { showAdminToast } from './controls.js';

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

    // Apparence : studio palette sur mesure, contraste WCAG, arrondis et retour auto sur l'onglet site hors SEO
    const appearanceForm = document.querySelector('[data-appearance-form]');
    if (appearanceForm) {
        const customStudio = appearanceForm.querySelector('[data-custom-palette-studio]');
        const accentField = appearanceForm.querySelector('[data-accent-field]');
        const presetGrid = appearanceForm.querySelector('[data-theme-presets]');
        const isHex = (v) => /^#[0-9A-Fa-f]{6}$/.test(String(v || '').trim());

        let presetsData = {};
        let defaultCustom = { bg: '#F2ECE4', primary: '#6E1F2A', text: '#2A211C', secondary: '#B8935A', surface: '' };
        try {
            presetsData = JSON.parse(presetGrid?.getAttribute('data-theme-presets') || '{}') || {};
            defaultCustom = JSON.parse(presetGrid?.getAttribute('data-default-custom') || '{}') || defaultCustom;
        } catch (err) {
            console.error('[Studio Admin][Palette]', err);
        }

        const updateContrastPill = (el, prefix, ratio) => {
            if (!el) return;
            el.classList.remove('contrast-pill--ok', 'contrast-pill--warn', 'contrast-pill--fail');
            const rounded = ratio.toFixed(1).replace('.', ',');
            if (ratio >= 7) {
                el.classList.add('contrast-pill--ok');
                el.textContent = `${prefix} : ${rounded}:1 · Contraste excellent`;
            } else if (ratio >= 4.5) {
                el.classList.add('contrast-pill--ok');
                el.textContent = `${prefix} : ${rounded}:1 · Contraste correct`;
            } else if (ratio >= 3) {
                el.classList.add('contrast-pill--warn');
                el.textContent = `${prefix} : ${rounded}:1 · Contraste moyen`;
            } else {
                el.classList.add('contrast-pill--fail');
                el.textContent = `${prefix} : ${rounded}:1 · Attention : peu lisible`;
            }
        };

        const updateCustomPaletteUI = () => {
            const theme = appearanceForm.querySelector('input[name="theme"]:checked')?.value || 'bordeaux';
            if (customStudio) customStudio.hidden = theme !== 'custom';
            if (accentField) accentField.hidden = theme === 'custom';

            appearanceForm.querySelectorAll('.preset-card').forEach((card) => {
                const r = card.querySelector('input[name="theme"]');
                card.classList.toggle('is-selected', Boolean(r?.checked));
            });
            appearanceForm.querySelectorAll('.radius-choice').forEach((card) => {
                const r = card.querySelector('input[name="radiusStyle"]');
                card.classList.toggle('is-selected', Boolean(r?.checked));
            });

            const getColor = (k, fb) => {
                const v = appearanceForm.querySelector(`[data-color-hex="${k}"]`)?.value?.trim() || '';
                return isHex(v) ? v.toUpperCase() : fb;
            };
            const bg = getColor('bg', '#F2ECE4');
            const primary = getColor('primary', '#6E1F2A');
            const text = getColor('text', '#2A211C');
            const secondary = getColor('secondary', '#B8935A');

            const swatches = { bg, primary, text, secondary };
            Object.entries(swatches).forEach(([k, hex]) => {
                const dot = appearanceForm.querySelector(`[data-custom-swatch="${k}"]`);
                if (dot) dot.style.backgroundColor = hex;
            });

            const btnText = contrastRatioHex(primary, '#FFFFFF') >= contrastRatioHex(primary, '#1F1915') ? '#FFFFFF' : '#1F1915';
            const rawSurf = appearanceForm.querySelector('[data-color-hex="surface"]')?.value?.trim() || '';
            const effSurface = isHex(rawSurf) ? rawSurf.toUpperCase() : '#FAF7F4';
            updateContrastPill(appearanceForm.querySelector('[data-contrast-text-bg]'), 'Texte / fond', contrastRatioHex(text, bg));
            updateContrastPill(appearanceForm.querySelector('[data-contrast-text-surface]'), 'Texte / cartes', contrastRatioHex(text, effSurface));
            updateContrastPill(appearanceForm.querySelector('[data-contrast-primary-bg]'), 'Titres / fond', contrastRatioHex(primary, bg));
            updateContrastPill(appearanceForm.querySelector('[data-contrast-btn]'), 'Bouton', contrastRatioHex(btnText, primary));
        };

        const applyPaletteValues = (pal) => {
            if (!pal) return;
            ['bg', 'primary', 'text', 'secondary'].forEach((k) => {
                const hex = isHex(pal[k]) ? pal[k].toUpperCase() : '';
                if (!hex) return;
                const hexIn = appearanceForm.querySelector(`[data-color-hex="${k}"]`);
                const natIn = appearanceForm.querySelector(`[data-color-picker="${k}"]`);
                if (hexIn) hexIn.value = hex;
                if (natIn) natIn.value = hex;
            });
            const surfIn = appearanceForm.querySelector('[data-color-hex="surface"]');
            const surfNat = appearanceForm.querySelector('[data-color-picker="surface"]');
            if (surfIn) surfIn.value = isHex(pal.surface) ? pal.surface.toUpperCase() : '';
            if (surfNat && isHex(pal.surface)) surfNat.value = pal.surface.toUpperCase();

            const customRadio = appearanceForm.querySelector('input[name="theme"][value="custom"]');
            if (customRadio) customRadio.checked = true;
            updateCustomPaletteUI();
            onAppearanceEdited?.();
            activatePreviewPane('site');
        };

        appearanceForm.querySelectorAll('[data-color-picker]').forEach((picker) => {
            const key = picker.getAttribute('data-color-picker');
            picker.addEventListener('input', () => {
                const hexIn = appearanceForm.querySelector(`[data-color-hex="${key}"]`);
                if (hexIn) hexIn.value = picker.value.toUpperCase();
                updateCustomPaletteUI();
                onAppearanceEdited?.();
                activatePreviewPane('site');
            });
        });

        appearanceForm.querySelectorAll('[data-color-hex]').forEach((hexIn) => {
            const key = hexIn.getAttribute('data-color-hex');
            hexIn.addEventListener('input', () => {
                const val = hexIn.value.trim();
                const picker = appearanceForm.querySelector(`[data-color-picker="${key}"]`);
                if (picker && isHex(val)) picker.value = val;
                updateCustomPaletteUI();
                onAppearanceEdited?.();
                activatePreviewPane('site');
            });
        });

        appearanceForm.querySelectorAll('[data-copy-preset]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const pKey = btn.getAttribute('data-copy-preset') || '';
                if (presetsData[pKey]) applyPaletteValues(presetsData[pKey]);
            });
        });

        appearanceForm.querySelector('[data-reset-custom-palette]')?.addEventListener('click', () => {
            applyPaletteValues(defaultCustom);
        });

        appearanceForm.querySelector('[data-clear-surface]')?.addEventListener('click', () => {
            const surfIn = appearanceForm.querySelector('[data-color-hex="surface"]');
            if (surfIn) surfIn.value = '';
            updateCustomPaletteUI();
            onAppearanceEdited?.();
        });

        const handleAppearanceChange = (event) => {
            updateCustomPaletteUI();
            onAppearanceEdited?.();
            if (!event.target.closest?.('[data-seo-group]')) {
                activatePreviewPane('site');
            }
        };
        appearanceForm.addEventListener('input', handleAppearanceChange);
        appearanceForm.addEventListener('change', handleAppearanceChange);
        updateCustomPaletteUI();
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
    const cvEmptyEl = panel.querySelector('[data-cv-empty]');
    const cvMobileOpen = panel.querySelector('[data-cv-mobile-open]');
    let cvBlobUrl = null;
    const originalCvUrl = iframe?.getAttribute('data-original-src') || '';

    if (cvInput && iframe) {
        cvInput.addEventListener('change', () => {
            const file = cvInput.files?.[0];
            if (!file) return;
            const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
            if (!isPdf) {
                showAdminToast('Veuillez sélectionner un fichier au format PDF uniquement.', 'error');
                cvInput.value = '';
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                showAdminToast('Le fichier PDF dépasse la limite autorisée de 5 Mo.', 'error');
                cvInput.value = '';
                return;
            }
            if (cvBlobUrl) URL.revokeObjectURL(cvBlobUrl);
            cvBlobUrl = URL.createObjectURL(file);
            iframe.src = cvBlobUrl;
            iframe.hidden = false;
            if (cvEmptyEl) cvEmptyEl.hidden = true;
            if (pageNameEl) pageNameEl.textContent = file.name;
            if (externalLink) {
                externalLink.href = cvBlobUrl;
                externalLink.hidden = false;
            }
            if (cvMobileOpen) {
                cvMobileOpen.href = cvBlobUrl;
                cvMobileOpen.hidden = false;
            }
            if (cvBanner) cvBanner.hidden = false;
            panel.querySelector('[data-preview-dot]')?.classList.add('studio-preview__dot--draft');
            if (window.innerWidth < 1280) {
                window.dispatchEvent(new Event('studio:open-drawer'));
            }
        });

        cvResetBtn?.addEventListener('click', () => {
            cvInput.value = '';
            if (cvBlobUrl) {
                URL.revokeObjectURL(cvBlobUrl);
                cvBlobUrl = null;
            }
            if (originalCvUrl) {
                iframe.src = originalCvUrl;
                iframe.hidden = false;
                if (cvEmptyEl) cvEmptyEl.hidden = true;
                if (externalLink) {
                    externalLink.href = originalCvUrl;
                    externalLink.hidden = false;
                }
                if (cvMobileOpen) {
                    cvMobileOpen.href = originalCvUrl;
                    cvMobileOpen.hidden = false;
                }
            } else {
                iframe.src = 'about:blank';
                iframe.hidden = true;
                if (cvEmptyEl) cvEmptyEl.hidden = false;
                if (externalLink) externalLink.hidden = true;
                if (cvMobileOpen) cvMobileOpen.hidden = true;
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
