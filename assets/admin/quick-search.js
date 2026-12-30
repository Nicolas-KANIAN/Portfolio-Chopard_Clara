const parseJsonAttr = (name, fallback) => {
    try {
        return JSON.parse(document.body.getAttribute(name) || '') || fallback;
    } catch {
        return fallback;
    }
};

export function initQuickSearch() {
    const urls = parseJsonAttr('data-admin-urls', {});
    const projects = parseJsonAttr('data-admin-projects', []);
    const journeyEntries = parseJsonAttr('data-admin-journey', []);

    const ed = (page, query = '') => {
        if (urls.editorBase) {
            return `${urls.editorBase.replace('__PAGE__', page)}${query ? `?${query}` : ''}`;
        }
        return urls.contents || '/admin';
    };

    const catalog = [
        { label: 'Accroche principale (accueil)', group: 'Accueil', keywords: 'titre accroche hero accueil debut phrase', url: ed('accueil', 'section=home_hero&focus=hero_title') },
        { label: 'Texte de présentation (accueil)', group: 'Accueil', keywords: 'bio presentation qui suis je paragraphe accueil', url: ed('accueil', 'section=home_bio&focus=bio_paragraphs') },
        { label: 'Statut d’alternance (accueil & badge)', group: 'Accueil', keywords: 'alternance 2027 septembre recherche disponibilite statut badge', url: ed('accueil', 'section=home_hero&focus=status_hero_meta') },
        { label: 'Photos de la mosaïque accueil', group: 'Accueil', keywords: 'photo portrait assiette accueil image mosaique', url: ed('accueil', 'section=home_bio&focus=bio-img-portrait') },
        { label: 'Savoir-faire (2 colonnes)', group: 'Accueil', keywords: 'savoir faire competences methodes accueil', url: ed('accueil', 'section=home_skills&focus=skill_title_0') },
        { label: 'Affichage des sections d’accueil', group: 'Accueil', keywords: 'style grille scrollytelling sections accueil', url: ed('accueil', 'section=home_display') },
        { label: 'Photo et présentation En cuisine', group: 'En cuisine', keywords: 'photo portrait strasbourg en cuisine propos presentation', url: ed('en-cuisine', 'section=about_intro&focus=about-intro-photo') },
        { label: 'Mes deux casquettes', group: 'En cuisine', keywords: 'casquettes direction artistique communication culinaire photo', url: ed('en-cuisine', 'section=about_hats&focus=hat_title_0') },
        { label: 'Passions, qualités et valeurs', group: 'En cuisine', keywords: 'passions qualites valeurs en cuisine', url: ed('en-cuisine', 'section=about_pillars&focus=passions') },
        { label: 'Outils et langues', group: 'En cuisine', keywords: 'langues anglais allemand outils competences', url: ed('en-cuisine', 'section=about_expertise&focus=technical_skills') },
        { label: 'Encadré disponibilité (La réservation)', group: 'La réservation', keywords: 'disponibilite alternance contact reservation encadre', url: ed('la-reservation', 'section=reservation_availability&focus=status_contact_text') },
        { label: 'Adresse e-mail de contact', group: 'La réservation', keywords: 'mail email adresse contact courriel reservation', url: ed('la-reservation', 'section=reservation_contact&focus=contact_email') },
        { label: 'Numéro de téléphone', group: 'La réservation', keywords: 'telephone tel numero mobile contact reservation', url: ed('la-reservation', 'section=reservation_contact&focus=contact_phone') },
        { label: 'Lien LinkedIn et localisation', group: 'La réservation', keywords: 'linkedin ville besancon strasbourg mobilite permis', url: ed('la-reservation', 'section=reservation_contact&focus=linkedin_url') },
        { label: 'Expérience marquante (SPA)', group: 'Le parcours', keywords: 'spa stage citation photo marquante parcours', url: ed('le-parcours', 'section=journey_highlight&focus=hl_title') },
        { label: 'Liste des projets (À la carte)', group: 'À la carte', keywords: 'projets realisations carte ajouter modifier ordre', url: ed('a-la-carte') },
        { label: 'Mon parcours (stages, emplois, études)', group: 'Le parcours', keywords: 'parcours stage bockel super u clapclap auchan formation benevole jpo', url: ed('le-parcours') },
        { label: 'Couleurs et palette du site', group: 'Apparence', keywords: 'couleurs theme palette bordeaux terracotta sauge accent style', url: urls.appearance },
        { label: 'Apparence sur Google', group: 'Google', keywords: 'google seo titre description referencement resultat', url: `${urls.appearance}?focus=seo_title_home#apparence-seo` },
        { label: 'Mon CV PDF', group: 'CV', keywords: 'cv pdf telecharger remplacer document curriculum', url: urls.cv },
        { label: 'Médiathèque (toutes les photos)', group: 'Photos', keywords: 'photos images mediatheque importer upload galerie', url: urls.medias },
        { label: 'Messages reçus', group: 'Messages', keywords: 'messages boite reception contact mail recu', url: urls.messages },
    ];

    if (Array.isArray(projects)) {
        projects.forEach((p) => {
            if (!p || !p.id || !p.title) return;
            catalog.push({
                label: `Projet : ${p.title}`,
                group: 'À la carte',
                keywords: `projet realisation ${p.title.toLowerCase()}`,
                url: urls.editorBase
                    ? ed('a-la-carte', `projet=${encodeURIComponent(String(p.id))}`)
                    : urls.projectEdit.replace('__ID__', encodeURIComponent(String(p.id))),
            });
        });
    }

    if (Array.isArray(journeyEntries)) {
        journeyEntries.forEach((j) => {
            if (!j || !j.id || !j.title) return;
            catalog.push({
                label: `Parcours : ${j.title}`,
                group: 'Le parcours',
                keywords: `parcours stage experience formation ${j.title.toLowerCase()}`,
                url: urls.editorBase
                    ? ed('le-parcours', `etape=${encodeURIComponent(String(j.id))}`)
                    : urls.journeyEdit.replace('__ID__', encodeURIComponent(String(j.id))),
            });
        });
    }

    const navigateSafe = (url) => {
        if (!url) return;
        if (typeof window.__studioEditorGuardNav === 'function') {
            window.__studioEditorGuardNav(url);
        } else {
            window.location.href = url;
        }
    };

    document.querySelectorAll('[data-quick-search]').forEach((wrap) => {
        const input = wrap.querySelector('[data-quick-search-input]');
        const list = wrap.querySelector('[data-quick-search-results]');
        if (!input || !list) return;

        let activeIndex = -1;
        let currentItems = [];

        const closeList = () => {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        };

        const render = (query) => {
            const q = query.trim().toLowerCase();
            if (q === '') {
                closeList();
                list.textContent = '';
                currentItems = [];
                activeIndex = -1;
                return;
            }

            const terms = q.split(/\s+/).filter(Boolean);
            currentItems = catalog.filter((item) => {
                const hay = `${item.label} ${item.group} ${item.keywords}`.toLowerCase();
                return terms.every((t) => hay.includes(t));
            }).slice(0, 8);

            list.textContent = '';
            activeIndex = -1;
            input.removeAttribute('aria-activedescendant');

            if (currentItems.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'quick-search__empty';
                empty.setAttribute('role', 'option');
                empty.setAttribute('aria-disabled', 'true');
                empty.setAttribute('aria-selected', 'false');
                empty.textContent = 'Aucun résultat. Essayez « photo », « CV », « couleurs » ou « Google ».';
                list.appendChild(empty);
                list.hidden = false;
                input.setAttribute('aria-expanded', 'true');
                return;
            }

            currentItems.forEach((item, idx) => {
                const a = document.createElement('a');
                a.href = item.url;
                a.id = `quick-search-opt-${idx}`;
                a.className = 'quick-search__item';
                a.setAttribute('role', 'option');
                a.setAttribute('aria-selected', 'false');
                a.setAttribute('data-idx', String(idx));

                const labelSpan = document.createElement('span');
                labelSpan.textContent = item.label;

                const groupSpan = document.createElement('span');
                groupSpan.className = 'quick-search__group';
                groupSpan.textContent = item.group;

                a.appendChild(labelSpan);
                a.appendChild(groupSpan);
                list.appendChild(a);
            });
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        };

        const updateActive = () => {
            let activeId = '';
            list.querySelectorAll('.quick-search__item').forEach((el, idx) => {
                const isActive = idx === activeIndex;
                el.classList.toggle('is-active', isActive);
                el.setAttribute('aria-selected', isActive ? 'true' : 'false');
                if (isActive && el.id) activeId = el.id;
            });
            if (activeId) {
                input.setAttribute('aria-activedescendant', activeId);
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        };

        input.addEventListener('input', () => render(input.value));
        input.addEventListener('focus', () => {
            if (input.value.trim() !== '') render(input.value);
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.stopPropagation();
                closeList();
                input.blur();
            } else if (event.key === 'ArrowDown' && currentItems.length > 0) {
                event.preventDefault();
                activeIndex = (activeIndex + 1) % currentItems.length;
                updateActive();
            } else if (event.key === 'ArrowUp' && currentItems.length > 0) {
                event.preventDefault();
                activeIndex = (activeIndex - 1 + currentItems.length) % currentItems.length;
                updateActive();
            } else if (event.key === 'Enter' && currentItems.length > 0) {
                event.preventDefault();
                const targetItem = currentItems[activeIndex >= 0 ? activeIndex : 0];
                navigateSafe(targetItem.url);
            }
        });

        document.addEventListener('click', (event) => {
            if (!wrap.contains(event.target)) {
                closeList();
            }
        });
    });

    // Déclencheur compact sur mobile (<= 900px)
    const mobileToggle = document.querySelector('[data-mobile-search-toggle]');
    const topbarSearchWrap = document.querySelector('.quick-search--topbar');
    if (mobileToggle && topbarSearchWrap) {
        mobileToggle.addEventListener('click', () => {
            const isOpen = topbarSearchWrap.classList.toggle('is-mobile-open');
            mobileToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            if (isOpen) {
                const input = topbarSearchWrap.querySelector('[data-quick-search-input]');
                window.setTimeout(() => input?.focus(), 20);
            }
        });
        document.addEventListener('click', (event) => {
            if (window.innerWidth > 900 || !topbarSearchWrap.classList.contains('is-mobile-open')) return;
            if (!topbarSearchWrap.contains(event.target) && !mobileToggle.contains(event.target)) {
                topbarSearchWrap.classList.remove('is-mobile-open');
                mobileToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // Raccourci clavier global Ctrl+K / Cmd+K pour ouvrir la recherche rapide
    window.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            const inputs = Array.from(document.querySelectorAll('[data-quick-search-input]'));
            const visibleInput = inputs.find((el) => el.offsetParent !== null) || inputs[0];
            if (!visibleInput) return;
            event.preventDefault();
            visibleInput.focus();
            if (typeof visibleInput.select === 'function') {
                visibleInput.select();
            }
        }
    });
}
