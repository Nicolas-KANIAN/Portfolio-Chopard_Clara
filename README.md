# Portfolio — Clara Chopard

Portfolio éditorial, digital et audiovisuel développé avec **Symfony 7.4 LTS (PHP 8.2+)**, Twig, AssetMapper, Symfony Form/Validator et Symfony Mailer.

> *« Faire du design le premier ingrédient de la dégustation. »* — Direction Artistique et Communication Culinaire.

## Stack front-end (Direction Artistique)
- **CSS modulaire (AssetMapper)** : palette crème `#E6DAD0`, bordeaux `#7A1C1C`, brun olive `#362E25`, terracotta `#A65B54`, doré `#C9A96E` + typographies *Cormorant Garamond*, *Dancing Script* et *Plus Jakarta Sans*.
- **Swiper 11** : carrousel d’accueil fluide et galeries synchronisées avec miniatures sur les fiches projets.
- **GLightbox 3.3** : ouverture plein écran haute définition des planches éditoriales, couvertures et maquettes.
- **GSAP 3.12 + ScrollTrigger** : micro-animations d’apparition subtiles et progressives (respecte `prefers-reduced-motion`).
- **Lucide Icons** : iconographie fine et homogène.

## Arborescence & Projets réels

| Route | Onglet / Page | Description |
| :--- | :--- | :--- |
| `/` | **L'amuse-bouche** | Hero asymétrique avec triptyque éditorial, biographie à lettrine, carrousel Swiper des 5 projets et savoir-faire. |
| `/en-cuisine` | **En cuisine** | Présentation, 2 casquettes (DA & Com culinaire), passions, qualités, valeurs, compétences & langues. |
| `/a-la-carte` | **À la carte** | Concept « Recette », filtres (`Tous`, `Projets Pros & Universitaires`, `Projets Persos`) et mockups éditoriaux (livre, navigateur, magazine, cinéma). |
| `/a-la-carte/{slug}` | **Fiche projet** | **3 gabarits distincts** : Éditorial / Print (`show_editorial`), Web / Multi-visuels (`show_web`) et Audiovisuel / Cinéma (`show_audiovisual`). |
| `/le-parcours` | **Le parcours** | Expérience marquante, stages, expériences pros / jobs d'été et formations. |
| `/la-reservation` | **La réservation** | Coordonnées (LinkedIn réel), téléchargement du CV PDF et formulaire Symfony avec RGPD. |
| `/mentions-legales` | **Mentions légales** | Éditrice, hébergement, propriété intellectuelle, RGPD et absence de cookies traceurs. |

### Projets intégrés
1. **Livre de cuisine « Comme la Nonna »** (`couverture-comme-la-nonna`) — 8 planches HD feuilletables en Swiper + GLightbox.
2. **Écosystème digital Granola (LU)** (`ecosysteme-digital-granola`) — captures HD + lien live vérifié.
3. **Magazine « Vogue France » & Épicerie fine** (`direction-artistique-luxe-epicerie-fine`) — couverture HD N° 1067, planche *Focus Accessoires : XXL Day bag* et étude packaging *ApéroChic*.
4. **Détournement de bande-annonce — « Babysitting »** (`bande-annonce-babysitting`) — fiche audiovisuelle cinéma avec architecture sonore Premiere Pro réelle. *(Pour activer la lecture vidéo HTML5 intégrée, déposez l'export MP4 dans `public/uploads/projets/bande-annonce-babysitting.mp4`.)*
5. **Communication & Contenus digitaux — SPA** (`communication-digitale-spa`) — stage SPA Strasbourg & projet campagne SPA de Saverne.

## Configuration locale WampServer (`C:\wamp64`)

- **Apache** : `2.4.65` (`mod_rewrite` activé, `httpd-vhosts.conf` inclus)
- **PHP actif sous Apache** : `8.3.28` (100 % compatible Symfony 7.4 LTS)
- **VirtualHost** : déjà ajouté dans `C:\wamp64\bin\apache\apache2.4.65\conf\extra\httpd-vhosts.conf` (sauvegarde `.bak-portfolio-clara`) pointant vers `c:/Portfolio-Chopard_Clara/public`.
- **Fichier `hosts` & démarrage du service Apache** (si nécessaire dans un PowerShell ouvert **en Administrateur**) :
  ```powershell
  Add-Content -Path "C:\Windows\System32\drivers\etc\hosts" -Value "`r`n127.0.0.1 portfolio-clara.local`r`n::1 portfolio-clara.local" -Encoding ASCII
  Start-Service wampapache64
  ```
  Puis ouvrir : `http://portfolio-clara.local/`.

## Vérifications & Tests

```powershell
php bin/console lint:twig templates
php bin/console lint:yaml config
php bin/console lint:container
php vendor/bin/phpunit
```

## Hygiène Git & Sécurité

Le fichier `.gitignore` exclut impérativement :
- `Dossier original/` et `Projets/` (ressources sources brutes / lourdes)
- `.env.local` et tout secret SMTP local ou de production
- `/vendor/`, `/var/`, `/public/bundles/`, `/public/assets/`, `/node_modules/`, `/.phpunit.cache/`
