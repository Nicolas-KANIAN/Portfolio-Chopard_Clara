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

    const catalog = [
        { label: 'Accroche principale (accueil)', group: 'Textes', keywords: 'titre accroche hero accueil debut phrase', url: `${urls.contents}?onglet=accueil&focus=hero_title` },
        { label: 'Texte de présentation (accueil)', group: 'Textes', keywords: 'bio presentation qui suis je paragraphe accueil', url: `${urls.contents}?onglet=accueil&focus=bio_paragraphs` },
        { label: 'Statut d’alternance', group: 'Textes', keywords: 'alternance 2027 septembre recherche disponibilite statut', url: `${urls.contents}?onglet=accueil&focus=status_hero_meta` },
        { label: 'Photos de la mosaïque accueil', group: 'Photos', keywords: 'photo portrait assiette accueil image mosaique', url: `${urls.contents}?onglet=accueil&focus=bio-img-portrait` },
        { label: 'Savoir-faire (2 colonnes)', group: 'Textes', keywords: 'savoir faire competences methodes accueil', url: `${urls.contents}?onglet=accueil&focus=skill_title_0` },
        { label: 'Photo et présentation En cuisine', group: 'En cuisine', keywords: 'photo portrait strasbourg en cuisine propos presentation', url: `${urls.contents}?onglet=cuisine&focus=about-intro-photo` },
        { label: 'Mes deux casquettes', group: 'En cuisine', keywords: 'casquettes direction artistique communication culinaire photo', url: `${urls.contents}?onglet=cuisine&focus=hat_title_0` },
        { label: 'Passions, qualités, valeurs et langues', group: 'En cuisine', keywords: 'passions qualites valeurs langues anglais allemand outils', url: `${urls.contents}?onglet=cuisine&focus=passions` },
        { label: 'Adresse e-mail de contact', group: 'La réservation', keywords: 'mail email adresse contact courriel reservation', url: `${urls.contents}?onglet=reservation&focus=contact_email` },
        { label: 'Numéro de téléphone', group: 'La réservation', keywords: 'telephone tel numero mobile contact reservation', url: `${urls.contents}?onglet=reservation&focus=contact_phone` },
        { label: 'Lien LinkedIn et localisation', group: 'La réservation', keywords: 'linkedin ville besancon strasbourg mobilite permis', url: `${urls.contents}?onglet=reservation&focus=linkedin_url` },
        { label: 'Encadré disponibilité (La réservation)', group: 'La réservation', keywords: 'disponibilite alternance contact reservation encadre', url: `${urls.contents}?onglet=reservation&focus=status_contact_text` },
        { label: 'Expérience marquante (SPA)', group: 'Parcours', keywords: 'spa stage citation photo marquante parcours', url: `${urls.journey}?focus=hl_title` },
        { label: 'Couleurs et palette du site', group: 'Apparence', keywords: 'couleurs theme palette bordeaux terracotta sauge accent style', url: urls.appearance },
        { label: 'Apparence sur Google', group: 'Google', keywords: 'google seo titre description referencement resultat', url: `${urls.appearance}?focus=seo_title_home` },
        { label: 'Mon CV PDF', group: 'CV', keywords: 'cv pdf telecharger remplacer document curriculum', url: urls.cv },
        { label: 'Médiathèque (toutes les photos)', group: 'Photos', keywords: 'photos images mediatheque importer upload galerie', url: urls.medias },
        { label: 'Messages reçus', group: 'Messages', keywords: 'messages boite reception contact mail recu', url: urls.messages },
        { label: 'Liste des projets (À la carte)', group: 'Projets', keywords: 'projets realisations carte ajouter modifier ordre', url: urls.projects },
        { label: 'Mon parcours (stages, emplois, études)', group: 'Parcours', keywords: 'parcours stage bockel super u clapclap auchan formation benevole jpo', url: urls.journey },
    ];

    if (Array.isArray(projects) && urls.projectEdit) {
        projects.forEach((p) => {
            if (!p || !p.id || !p.title) return;
            catalog.push({
                label: `Projet : ${p.title}`,
                group: 'Projets',
                keywords: `projet realisation ${p.title.toLowerCase()}`,
                url: urls.projectEdit.replace('__ID__', encodeURIComponent(String(p.id))),
            });
        });
    }

    document.querySelectorAll('[data-quick-search]').forEach((wrap) => {
        const input = wrap.querySelector('[data-quick-search-input]');
        const list = wrap.querySelector('[data-quick-search-results]');
        if (!input || !list) return;

        let activeIndex = -1;
        let currentItems = [];

        const render = (query) => {
            const q = query.trim().toLowerCase();
            if (q === '') {
                list.hidden = true;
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

            if (currentItems.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'quick-search__empty';
                empty.textContent = 'Aucun résultat. Essayez « photo », « CV », « couleurs » ou « Google ».';
                list.appendChild(empty);
                list.hidden = false;
                return;
            }

            currentItems.forEach((item, idx) => {
                const a = document.createElement('a');
                a.href = item.url;
                a.className = 'quick-search__item';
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
        };

        const updateActive = () => {
            list.querySelectorAll('.quick-search__item').forEach((el, idx) => {
                el.classList.toggle('is-active', idx === activeIndex);
            });
        };

        input.addEventListener('input', () => render(input.value));
        input.addEventListener('focus', () => {
            if (input.value.trim() !== '') render(input.value);
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                list.hidden = true;
                input.blur();
            } else if (event.key === 'ArrowDown' && currentItems.length > 0) {
                event.preventDefault();
                activeIndex = (activeIndex + 1) % currentItems.length;
                updateActive();
            } else if (event.key === 'ArrowUp' && currentItems.length > 0) {
                event.preventDefault();
                activeIndex = (activeIndex - 1 + currentItems.length) % currentItems.length;
                updateActive();
            } else if (event.key === 'Enter' && activeIndex >= 0 && currentItems[activeIndex]) {
                event.preventDefault();
                window.location.href = currentItems[activeIndex].url;
            }
        });

        document.addEventListener('click', (event) => {
            if (!wrap.contains(event.target)) {
                list.hidden = true;
            }
        });
    });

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
