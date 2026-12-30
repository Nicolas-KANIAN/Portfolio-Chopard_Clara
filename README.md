# Portfolio Clara Chopard

Portfolio éditorial, digital et audiovisuel développé avec **Symfony 7.4 LTS (PHP 8.4)**, Twig, AssetMapper (zéro CDN externe), Doctrine ORM, Symfony Form/Validator et Symfony Mailer.

> *« Faire du design le premier ingrédient de la dégustation. »* (Direction artistique et communication culinaire)

## Stack technique

- **Backend** : PHP 8.4, Symfony 7.4 LTS, Doctrine ORM / Migrations.
- **Base de données** : MariaDB 10.11 en production (Infomaniak) et SQLite en environnement de test local / CI rapide (avec suite PHPUnit également exécutée sur MariaDB 10.11 en CI).
- **Front-end (AssetMapper, sans build Node ni CDN)** :
  - 8 modules ES publics dans `assets/modules/*.js` (`animations`, `contact-form`, `contact-protection`, `filters`, `flipbook`, `header`, `lightbox`, `scrollytelling`).
  - 12 modules ES Studio Admin dans `assets/admin/*.js` (`block-builder`, `controls`, `media-library`, `messages`, `preview`, `preview-layout`, `preview-sync`, `preview-tools`, `quick-search`, `reorder`, `session-guard`, `site-editor`).
  - Compilation des imports ES hashés via `DigestedModuleImportCompiler` pour fonctionner sous CSP stricte (`script-src 'self'`, `style-src 'self'`).
- **Direction artistique & librairies auto-hébergées** : palette personnalisable (5 presets + thème sur mesure via `/theme-custom.css`), typographies auto-hébergées (*Cormorant Garamond*, *Dancing Script*, *Plus Jakarta Sans*), Swiper 11 et GLightbox 3.3 dans `assets/vendor/`.
- **Sécurité** : CSP stricte, protection CSRF sur toutes les routes mutantes, rate limiting et ban IP progressif sur `/admin/connexion`, honeypot + délai minimal HMAC + déduplication atomique sur `/la-reservation`, en-têtes `X-Robots-Tag` / `Cache-Control` / HSTS, sanitation XSS et validation stricte des uploads (MIME réel, dimensions max, suppression EXIF via GD).

## Pages publiques

| Route | Page | Description |
| :--- | :--- | :--- |
| `/` | **L'amuse-bouche** | Hero éditorial, biographie à lettrine, vitrine des projets (scrollytelling ou grille selon l'apparence) et savoir-faire. |
| `/en-cuisine` | **En cuisine** | Présentation, deux casquettes (direction artistique et communication culinaire), passions, qualités, valeurs, outils et langues. |
| `/a-la-carte` | **À la carte** | Catalogue filtrable (`Tous`, `Projets pros & universitaires`, `Projets persos`) avec mockups dédiés. |
| `/a-la-carte/{slug}` | **Fiche projet** | 8 gabarits Twig disponibles (`show_book`, `show_editorial`, `show_web`, `show_audiovisual`, `show_magazine`, `show_bento`, `show_social`, `show_custom`). |
| `/le-parcours` | **Le parcours** | Expérience marquante, stages, expériences professionnelles, bénévolat et formations. |
| `/la-reservation` | **La réservation** | Coordonnées protégées, téléchargement du CV PDF et formulaire de contact Symfony avec consentement RGPD. |
| `/mentions-legales` | **Mentions légales** | Éditrice, hébergement, propriété intellectuelle, RGPD et absence de traceurs publicitaires. |
| `/sitemap.xml` & `/robots.txt` | **SEO** | Plan du site dynamique (hors brouillons) et règles d'indexation. |
| `/theme-custom.css` | **Thème dynamique** | Feuille CSS servie avec `ETag` et `Cache-Control` conditionnel selon la palette et les options actives. |

## Projets intégrés (seeding idempotent)

1. **Livre de cuisine Comme la Nonna** (`couverture-comme-la-nonna`, gabarit `book`) : 8 pages consultables en flipbook interactif et illustrations vectorielles.
2. **Spot publicitaire Caudalie** (`pub-caudalie`, gabarit `audiovisual`) : vidéo optimisée `public/uploads/projets/pub-caudalie.mp4`.
3. **Magazine Vogue France** (`magazine-vogue-france`, gabarit `web`) : couverture N° 1067, focus accessoires et déclinaisons éditoriales.
4. **Site vitrine Granola (LU)** (`ecosysteme-digital-granola`, gabarit `web`) : captures HD et lien vers le site.
5. **Bande-annonce Babysitting** (`bande-annonce-babysitting`, gabarit `audiovisual`) : vidéo optimisée `public/uploads/projets/babysitting-bande-annonce.mp4`.
6. **Communication digitale, SPA de Strasbourg** (`communication-digitale-spa`, gabarit `editorial`) : stage SPA Strasbourg et campagne de communication.

## Studio Admin (`/admin`)

L'espace d'administration protégé (`ROLE_ADMIN`, connexion sur `/admin/connexion`) regroupe :

- **Tableau de bord** (`/admin`) : indicateurs clés, santé du site (8 contrôles) et accès rapides.
- **Éditeur du site** (`/admin/editeur/{page}`) : édition unifiée par page réelle (`accueil`, `en-cuisine`, `a-la-carte`, `le-parcours`, `la-reservation`) avec aperçu live adaptatif, sélection directe, drag & drop et éditeur de blocs (`block-builder`).
- **Médiathèque** (`/admin/medias`) : import sécurisé, inspecteur, détection des usages et suppression protégée.
- **Messages** (`/admin/messages`) : boîte de réception issue de `/la-reservation`, filtres lus/non lus et suppression confirmée.
- **Mon CV (PDF)** (`/admin/cv`) : remplacement et aperçu du fichier `public/documents/CV-Clara-Chopard.pdf`.
- **Apparence & Google** (`/admin/apparence`) : presets de palette, créateur de thème sur mesure, typographies, styles de cartes/boutons/espacements/animations et métadonnées SEO par page.
- **Routes héritées conservées** : `/admin/contenus`, `/admin/projets`, `/admin/parcours`.

## Commandes console utiles

| Commande | Rôle |
| :--- | :--- |
| `php bin/console app:portfolio:seed [--force]` | Initialise (ou met à jour avec `--force`) de façon idempotente les projets, le parcours et les contenus éditables. |
| `php bin/console app:admin:create <email>` | Crée ou met à jour un compte administrateur avec mot de passe sécurisé. |
| `php bin/console app:security:ip-status <ip>` | Affiche l'état du compteur anti brute-force pour une IP. |
| `php bin/console app:security:ip-unban <ip> [--email=<email>]` | Lève un ban IP temporaire et réinitialise les compteurs de rate limiting associés. |
| `php bin/console app:media:prune [--apply]` | Liste (ou supprime avec `--apply`) les médias orphelins importés dans `public/uploads/`. |
| `php bin/console app:contact:purge --months=12 [--dry-run]` | Supprime les messages de contact plus anciens que la durée RGPD choisie (ou simule sans supprimer avec `--dry-run`). |

## Développement local & vérifications

```bash
composer install
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:portfolio:seed
php bin/console asset-map:compile --env=prod --no-debug
```

Checks qualité et suite de tests :

```bash
php bin/console doctrine:schema:validate --env=test
php bin/console lint:twig templates
php bin/console lint:yaml config
php bin/console lint:yaml .github/workflows
php bin/console lint:container
php bin/console cache:pool:clear cache.rate_limiter --env=test
php vendor/bin/phpunit
```

## Déploiement en production

Le déploiement continu vers Infomaniak (atomique via `releases/` + `current/` + `shared/`, conditionné à la réussite de la CI sur SQLite et MariaDB 10.11) est documenté dans [docs/ci-cd-infomaniak.md](docs/ci-cd-infomaniak.md).

## Hygiène Git & sécurité

Le fichier `.gitignore` exclut impérativement :
- `Dossier original/` et `Projets/` (ressources sources brutes / lourdes)
- `.env.local` et tout secret SMTP local ou de production
- `/vendor/`, `/var/`, `/public/bundles/`, `/public/assets/`, `/node_modules/`, `/.phpunit.cache/`
