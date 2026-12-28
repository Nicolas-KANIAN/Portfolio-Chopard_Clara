<?php

declare(strict_types=1);

namespace App\Service;

use App\Data\PortfolioCatalog;
use App\Entity\JourneyEntry;
use App\Entity\Project;
use App\Entity\SiteContent;
use App\Enum\ProjectCategory;
use App\Enum\ProjectTemplate;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Repository\SiteContentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Source de vérité unique pour le seeding idempotent des réalisations, du parcours
 * et des contenus éditables. Utilisable en production (--no-dev) via
 * `php bin/console app:portfolio:seed [--force]`.
 * Ne touche jamais aux tables `contact_message` ni `admin_user`.
 */
final class ProjectSeeder
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProjectRepository $projectRepository,
        private readonly JourneyEntryRepository $journeyEntryRepository,
        private readonly SiteContentRepository $siteContentRepository,
        private readonly PortfolioCatalog $catalog,
        private readonly SiteContentProvider $contentProvider,
        #[Autowire('%app.granola_url%')]
        private readonly string $granolaUrl,
        #[Autowire('%app.granola_live%')]
        private readonly bool $granolaLive,
        #[Autowire('%app.linkedin_url%')]
        private readonly string $linkedinUrl,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @return array{created: int, updated: int, skipped: int, total: int, journeyCreated: int, contentsCreated: int}
     */
    public function seed(bool $force = false): array
    {
        $caudalieVideoRel = 'uploads/projets/pub-caudalie.mp4';
        $caudalieExists = is_file($this->projectDir . '/public/' . $caudalieVideoRel);

        $trailerVideoRel = 'uploads/projets/babysitting-bande-annonce.mp4';
        $trailerExists = is_file($this->projectDir . '/public/' . $trailerVideoRel);

        $trailerAudioRel = 'uploads/projets/bande-annonce-babysitting.mp3';
        $trailerAudioExists = is_file($this->projectDir . '/public/' . $trailerAudioRel);

        $records = [
            // 1. Livre de cuisine Comme la Nonna (Édition culinaire)
            [
                'position' => 1,
                'slug' => 'couverture-comme-la-nonna',
                'numberLabel' => 'Projet n° 01',
                'title' => 'Livre de cuisine Comme la Nonna',
                'subtitle' => 'Maquette, mise en page et illustrations pour Serena Giuliano (Mango Éditions)',
                'category' => 'universitaire',
                'categoryLabel' => 'Projet universitaire',
                'discipline' => 'Édition culinaire',
                'yearLabel' => '2026',
                'summary' => 'Création complète d’un livre de recettes italiennes de 8 pages, pensé comme un carnet de famille chaleureux et facile à lire.',
                'contextShort' => 'Concevoir un livre de recettes italiennes fidèle à l’esprit d’un cahier de famille.',
                'deliverablesShort' => 'Livre de 8 pages consultable en flipbook interactif et illustrations vectorielles.',
                'noteLabel' => 'Ouvrage complet',
                'noteText' => '8 pages feuilletables en ligne.',
                'mockup' => 'book',
                'template' => 'book',
                'cover' => 'images/projets/nonna-01-couverture.jpg',
                'coverAlt' => 'Première de couverture du livre de cuisine Comme la Nonna réalisée par Clara Chopard',
                'description' => [
                    'J’ai conçu Comme la Nonna comme un carnet de recettes transmis en famille. L’ensemble des 8 pages garde une mise en page aérée, avec une lecture claire pour donner envie de cuisiner.',
                    'La maquette associe des filets rouge carmin, un fond papier crème et quelques notes manuscrites. J’ai aussi dessiné sous Illustrator les illustrations des quatre recettes du livre (tagliatelles, lasagnes, tiramisu et amaretti).',
                ],
                'ingredients' => [
                    'Problématique' => 'Donner une identité graphique chaleureuse et lisible à un recueil de recettes italiennes traditionnelles.',
                    'Cible' => 'Lecteurs de livres de cuisine et amateurs de cuisine italienne faite maison.',
                    'Parti pris créatif' => 'Associer une mise en page d’édition propre (filets carmin, marges larges) à des notes manuscrites qui rappellent un cahier familial.',
                    'Livrables' => 'Ouvrage de 8 pages comprenant la couverture, la garde, le sommaire, 4 fiches recettes illustrées, la quatrième de couverture et une variante graphique.',
                    'Rôle' => 'Direction artistique, illustrations vectorielles, typographie et mise en page.',
                    'Cadre' => 'Projet réalisé en BUT Information-Communication.',
                ],
                'media' => [
                    'bookSheets' => [
                        [
                            'front' => [
                                'src' => 'images/projets/nonna-01-couverture.jpg',
                                'alt' => 'Première de couverture du livre Comme la Nonna',
                                'label' => '1re de couverture',
                                'caption' => 'Première de couverture. Sans chichis, les vraies recettes de la Nonna, enfin dévoilées.',
                            ],
                            'back' => [
                                'src' => 'images/projets/nonna-01b-garde.jpg',
                                'alt' => 'Page de garde intérieure crème à marge carmin',
                                'label' => 'Page 2 · Garde',
                                'caption' => 'Page 2. Page de garde crème encadrée par la marge carmin du livre.',
                            ],
                        ],
                        [
                            'front' => [
                                'src' => 'images/projets/nonna-02-sommaire.jpg',
                                'alt' => 'Sommaire du livre Comme la Nonna',
                                'label' => 'Page 3 · Sommaire',
                                'caption' => 'Page 3. Sommaire présentant les pâtes fraîches, les plats chauds et les desserts italiens.',
                            ],
                            'back' => [
                                'src' => 'images/projets/nonna-03-tagliatelles.jpg',
                                'alt' => 'Fiche recette Les tagliatelles maison sans machine',
                                'label' => 'Page 4 · Tagliatelles',
                                'caption' => 'Page 4. Tagliatelles maison sans machine, avec ingrédients et étapes illustrées.',
                            ],
                        ],
                        [
                            'front' => [
                                'src' => 'images/projets/nonna-04-lasagnes.jpg',
                                'alt' => 'Fiche recette Les vraies lasagnes de la Nonna',
                                'label' => 'Page 5 · Lasagnes',
                                'caption' => 'Page 5. Les lasagnes de la Nonna, avec sauce mijotée quatre heures et béchamel maison.',
                            ],
                            'back' => [
                                'src' => 'images/projets/nonna-05-tiramisu.jpg',
                                'alt' => 'Fiche recette Le vrai tiramisu de la Nonna',
                                'label' => 'Page 6 · Tiramisu',
                                'caption' => 'Page 6. Le tiramisu classique à la crème mascarpone, au café fort et au cacao amer.',
                            ],
                        ],
                        [
                            'front' => [
                                'src' => 'images/projets/nonna-06-amaretti.jpg',
                                'alt' => 'Fiche recette Les Amaretti moelleux à l’amande',
                                'label' => 'Page 7 · Amaretti',
                                'caption' => 'Page 7. Les amaretti moelleux à l’amande et leurs conseils de cuisson.',
                            ],
                            'back' => [
                                'src' => 'images/projets/nonna-07-quatrieme.jpg',
                                'alt' => 'Quatrième de couverture du livre Comme la Nonna',
                                'label' => '4e de couverture',
                                'caption' => 'Quatrième de couverture avec texte de présentation, médaillon amaretti, code-barres et prix éditeur (24,95 €).',
                            ],
                        ],
                    ],
                    'coverVariant' => [
                        'src' => 'images/projets/comme-la-nonna-cover.jpg',
                        'alt' => 'Variante de couverture sur nappe à carreaux vichy rouge pour Comme la Nonna',
                        'title' => 'Recherche graphique, variante de couverture',
                        'caption' => 'Première piste de recherche avec un motif vichy rouge, réalisée avant le choix de la couverture finale.',
                    ],
                ],
                'tools' => [
                    ['type' => 'ps', 'label' => 'Photoshop'],
                    ['type' => 'ai', 'label' => 'Illustrator'],
                    ['type' => 'id', 'label' => 'InDesign'],
                ],
                'skills' => [
                    'Direction artistique',
                    'Mise en page éditoriale',
                    'Design graphique',
                    'Identité visuelle',
                    'Typographie',
                    'Création de contenu',
                ],
            ],

            // 2. Spot publicitaire Caudalie (Cosmétique et audiovisuel)
            [
                'position' => 2,
                'slug' => 'pub-caudalie',
                'numberLabel' => 'Projet n° 02',
                'title' => 'Spot publicitaire Caudalie',
                'subtitle' => 'Conception vidéo, direction visuelle et montage pour une marque de cosmétique naturelle',
                'category' => 'universitaire',
                'categoryLabel' => 'Projet universitaire',
                'discipline' => 'Audiovisuel et publicité',
                'yearLabel' => '2026',
                'summary' => 'Réalisation d’un spot publicitaire de 28 secondes pour la marque de cosmétique naturelle Caudalie lors d’une semaine vidéo dédiée à la promotion de marque.',
                'contextShort' => 'Promouvoir une marque lors d’une semaine vidéo en choisissant l’univers naturel et sensoriel de Caudalie.',
                'deliverablesShort' => 'Film publicitaire HD 16:9 monté sur Premiere Pro, visible ici et sur LinkedIn.',
                'noteLabel' => 'Film HD · 28 s',
                'noteText' => 'Spot publicitaire visible ici et sur mon profil LinkedIn.',
                'mockup' => 'cinema',
                'template' => 'audiovisual',
                'cover' => 'images/projets/caudalie-poster.jpg',
                'coverAlt' => 'Image extraite du spot publicitaire Caudalie réalisé par Clara Chopard',
                'description' => [
                    'Ce spot a été réalisé lors d’une semaine vidéo dont la consigne était de promouvoir une marque. J’ai choisi Caudalie pour son univers de cosmétiques naturels, son positionnement sensoriel et écoresponsable ainsi que la cohérence de son identité visuelle.',
                    'Le tournage et la retouche ont été réalisés avec les réglages natifs d’un smartphone avant un montage posé sous Premiere Pro, avec des transitions douces et une lumière claire fidèles à la marque.',
                ],
                'ingredients' => [
                    'Problématique' => 'Promouvoir une marque en moins de 30 secondes dans le cadre d’une semaine vidéo, tout en respectant l’identité de Caudalie.',
                    'Cible' => 'Personnes intéressées par les soins du visage et les cosmétiques d’origine naturelle.',
                    'Parti pris créatif' => 'Une lumière claire, des plans serrés sur les produits et un rythme lent pour valoriser le côté sensoriel et naturel.',
                    'Livrables' => 'Film publicitaire monté et exporté en HD 16:9 (28 secondes), consultable ici et sur mon profil LinkedIn.',
                    'Rôle' => 'Conception-rédaction, tournage smartphone, cadrage, lumière et montage vidéo.',
                    'Cadre' => 'Semaine vidéo réalisée en BUT Information-Communication.',
                ],
                'media' => [
                    'videoPath' => $caudalieExists ? $caudalieVideoRel : null,
                    'videoNote' => $caudalieExists
                        ? 'Film publicitaire en HD (28 secondes), également disponible sur mon profil LinkedIn. Pensez à activer le son pour le regarder dans de bonnes conditions.'
                        : 'Spot publicitaire disponible sur mon profil LinkedIn.',
                    'audiovisualSpecs' => null,
                ],
                'tools' => [
                    ['type' => 'pr', 'label' => 'Premiere Pro'],
                    ['type' => 'camera', 'label' => 'Smartphone (réglages caméra et retouche)'],
                ],
                'skills' => [
                    'Direction artistique',
                    'Conception-rédaction publicitaire',
                    'Tournage vidéo',
                    'Cadrage & lumière',
                    'Montage vidéo',
                    'Storytelling de marque',
                ],
                'externalUrl' => $this->linkedinUrl,
                'externalLabel' => 'Voir aussi sur LinkedIn',
            ],

            // 3. Magazine Vogue France (Édition mode, couverture seule sans page accessoires)
            [
                'position' => 3,
                'slug' => 'magazine-vogue-france',
                'numberLabel' => 'Projet n° 03',
                'title' => 'Magazine Vogue France',
                'subtitle' => 'Maquette de couverture inspirée des codes de la presse mode',
                'category' => 'universitaire',
                'categoryLabel' => 'Projet universitaire',
                'discipline' => 'Édition mode',
                'yearLabel' => '2026',
                'summary' => 'Création d’une couverture de presse mode (Vogue France, août 2026, n° 1067) respectant la charte éditoriale du magazine.',
                'contextShort' => 'Reprendre les codes graphiques et typographiques d’une couverture de presse mode.',
                'deliverablesShort' => 'Maquette de couverture haute définition au format magazine.',
                'noteLabel' => 'Édition mode',
                'noteText' => 'Couverture n° 1067, août 2026.',
                'mockup' => 'magazine',
                'template' => 'web',
                'cover' => 'images/projets/vogue-clara.jpg',
                'coverAlt' => 'Maquette de couverture Vogue France août 2026 numéro 1067 réalisée par Clara Chopard',
                'description' => [
                    'Ce projet m’a permis de travailler les codes de la presse mode : la hiérarchie des titres, l’insertion du logo derrière le portrait et l’équilibre des espaces blancs autour de la photographie.',
                    'La couverture d’août 2026 (n° 1067) associe un portrait en lumière naturelle à une composition typographique sobre, fidèle à la charte éditoriale de Vogue France.',
                ],
                'ingredients' => [
                    'Problématique' => 'Respecter la charte éditoriale de Vogue France tout en créant une couverture originale.',
                    'Cible' => 'Lecteurs de presse mode et professionnels de l’édition visuelle.',
                    'Parti pris créatif' => 'Une typographie sobre, un portrait en lumière naturelle et un placement équilibré des accroches.',
                    'Livrables' => 'Maquette de couverture haute définition (août 2026, n° 1067).',
                    'Rôle' => 'Direction artistique, mise en page éditoriale, retouche photo et composition typographique.',
                    'Cadre' => 'Étude de cas éditoriale réalisée en BUT Information-Communication.',
                ],
                'media' => [
                    'gallery' => [
                        [
                            'src' => 'images/projets/vogue-clara.jpg',
                            'alt' => 'Couverture originale Vogue France août 2026 n° 1067, Clara Chopard au naturel',
                            'caption' => 'Couverture Vogue France août 2026, n° 1067 (Esprit d’équipe, Clara Chopard au naturel).',
                        ],
                    ],
                ],
                'tools' => [
                    ['type' => 'ps', 'label' => 'Photoshop'],
                    ['type' => 'id', 'label' => 'InDesign'],
                ],
                'skills' => [
                    'Direction artistique',
                    'Mise en page éditoriale',
                    'Retouche photo',
                    'Hiérarchie typographique',
                    'Respect d’une charte éditoriale',
                ],
            ],

            // 4. Site vitrine Granola (LU) (Webdesign)
            [
                'position' => 4,
                'slug' => 'ecosysteme-digital-granola',
                'numberLabel' => 'Projet n° 04',
                'title' => 'Site vitrine Granola (LU)',
                'subtitle' => 'Webdesign et pages produits pour une marque de biscuits',
                'category' => 'universitaire',
                'categoryLabel' => 'Projet universitaire',
                'discipline' => 'Webdesign et digital',
                'yearLabel' => '2025-2026',
                'summary' => 'Création d’un site vitrine pour Granola (LU), fidèle à la charte graphique bleue et à l’esprit convivial de la marque.',
                'contextShort' => 'Décliner la charte LU sur le web en s’adressant aux familles.',
                'deliverablesShort' => 'Site vitrine WordPress avec page d’accueil, rubrique Nos ingrédients et catalogue cookies.',
                'noteLabel' => 'Site web',
                'noteText' => 'Charte LU déclinée sous WordPress.',
                'mockup' => 'browser',
                'template' => 'web',
                'cover' => 'images/projets/granola-hero.jpg',
                'coverAlt' => 'Page d’accueil du site vitrine Granola conçu par Clara Chopard',
                'description' => [
                    'Ce projet m’a appris à travailler à partir d’une marque connue et de sa charte existante, sans dénaturer ses repères visuels.',
                    'J’ai construit l’accueil, la rubrique sur les ingrédients et le catalogue des cookies en gardant une navigation simple dans le bleu habituel de Granola.',
                ],
                'ingredients' => [
                    'Problématique' => 'Adapter l’identité visuelle de Granola (LU) à un site vitrine clair et actuel.',
                    'Cible' => 'Familles et jeunes adultes qui achètent les produits de la gamme.',
                    'Parti pris créatif' => 'Des photos chaleureuses, une structure de page facile à parcourir et le respect strict du bleu LU.',
                    'Livrables' => 'Arborescence, maquettes des pages clés, rédaction des textes et mise en ligne sous WordPress.',
                    'Rôle' => 'Webdesign, intégration WordPress et rédaction des contenus.',
                    'Cadre' => 'Projet réalisé en BUT Information-Communication.',
                ],
                'media' => [
                    'gallery' => [
                        [
                            'src' => 'images/projets/granola-hero.jpg',
                            'alt' => 'Bannière principale du site vitrine Granola montrant une famille et des cookies',
                            'caption' => 'Page d’accueil du site vitrine autour des moments de partage.',
                        ],
                        [
                            'src' => 'images/projets/granola-ingredients.jpg',
                            'alt' => 'Section Nos ingrédients et gamme cookies du site Granola',
                            'caption' => 'Section Nos ingrédients et catalogue cookies dans le bleu de la marque.',
                        ],
                    ],
                ],
                'tools' => [
                    ['type' => 'wp', 'label' => 'WordPress'],
                    ['type' => 'canva', 'label' => 'Canva (maquettes)'],
                ],
                'skills' => [
                    'Webdesign',
                    'Maquettage UI/UX',
                    'Intégration WordPress',
                    'Respect d’une charte de marque',
                    'Architecture de l’information',
                ],
                'externalUrl' => $this->granolaLive ? $this->granolaUrl : null,
                'externalLabel' => 'Visiter le site Granola',
                'externalNote' => $this->granolaLive
                    ? null
                    : 'Les aperçus sont présentés ci-dessus, l’hébergement externe du site étant momentanément hors ligne.',
            ],

            // 5. Bande-annonce Babysitting (Montage cinéma, sans jargon culinaire)
            [
                'position' => 5,
                'slug' => 'bande-annonce-babysitting',
                'numberLabel' => 'Projet n° 05',
                'title' => 'Bande-annonce Babysitting',
                'subtitle' => 'Détournement d’une comédie en thriller horrifique par le montage et le son',
                'category' => 'universitaire',
                'categoryLabel' => 'Projet universitaire',
                'discipline' => 'Audiovisuel et montage',
                'yearLabel' => '2026',
                'summary' => 'Transformation de la comédie française Babysitting (2014) en bande-annonce de thriller horrifique grâce au découpage et au travail sonore.',
                'contextShort' => 'Changer complètement le ton d’un film existant sans tourner de nouvelles images.',
                'deliverablesShort' => 'Montage rythmique sur Premiere Pro, cartons found-footage et mixage sur 7 pistes audio.',
                'noteLabel' => 'Premiere Pro',
                'noteText' => 'Comédie détournée en thriller · 7 pistes son.',
                'mockup' => 'cinema',
                'template' => 'audiovisual',
                'cover' => 'images/projets/bande-annonce-poster.jpg',
                'coverAlt' => 'Affiche du détournement thriller de Babysitting monté sous Adobe Premiere Pro',
                'description' => [
                    'Ce travail de montage montre à quel point le rythme et le son changent la lecture d’un film. Il suffit de recadrer certaines scènes, d’ajouter des cartons et de retravailler la bande-son pour passer du rire à la tension.',
                    'À partir des images de Babysitting (2014), j’ai monté sous Adobe Premiere Pro une bande-annonce de thriller avec une ouverture style vidéo retrouvée, des coupes de plus en plus courtes et un mixage qui mêle nappes graves, percussions et silences.',
                ],
                'ingredients' => [
                    'Problématique' => 'Faire passer une comédie connue vers les codes d’un thriller horrifique.',
                    'Cible' => 'Enseignants du module Image et Web et amateurs de montage vidéo.',
                    'Parti pris créatif' => 'Suggérer la peur plutôt que tout montrer, en jouant sur les bandes retrouvées et la musique.',
                    'Livrables' => 'Séquence de bande-annonce montée, 3 cartons texte et mixage sur Adobe Premiere Pro.',
                    'Rôle' => 'Réécriture narrative, montage image, titrage et habillage sonore.',
                    'Cadre' => 'Module Image et Web en BUT Information-Communication.',
                ],
                'media' => [
                    'videoPath' => $trailerExists ? $trailerVideoRel : null,
                    'audioPath' => $trailerAudioExists ? $trailerAudioRel : null,
                    'audioTitle' => $trailerAudioExists ? 'Bande sonore et sound design, Babysitting (version thriller)' : null,
                    'audioDuration' => null,
                    'videoNote' => $trailerExists
                        ? 'Bande-annonce exportée en MP4. Pensez à activer le son pour écouter le mixage.'
                        : ($trailerAudioExists
                            ? 'La bande sonore est disponible ci-dessous. L’export vidéo complet n’est pas encore en ligne.'
                            : 'Seul le fichier projet Adobe Premiere Pro est archivé dans les sources pour le moment. Vous trouverez ci-dessous le détail des pistes sonores et des cartons.'),
                    'audiovisualSpecs' => [
                        'titleCards' => [
                            'Carton 01. D’après les bandes vidéo retrouvées le 15 août.',
                            'Carton 02. Coupes rapides style found-footage et montage alterné.',
                            'Carton 03. Chute sonore finale et apparition du titre dans le silence.',
                        ],
                        'audioTracks' => [
                            ['track' => 'Piste A1 · Musique', 'label' => 'Myuu, Disintegrating', 'role' => 'Installation calme qui installe le malaise'],
                            ['track' => 'Piste A2 · Musique', 'label' => 'Ticking Tension Trailer', 'role' => 'Pulsation régulière qui fait monter le suspense'],
                            ['track' => 'Piste A3 · Musique', 'label' => 'Myuu, Tension Nonstop', 'role' => 'Accélération du rythme des coupes'],
                            ['track' => 'Piste A4 · Musique', 'label' => 'Horror Piano et Music Box', 'role' => 'Mélodie enfantine décalée'],
                            ['track' => 'Piste A5 · Effets', 'label' => 'Sub Bass Rumble et Subdrops', 'role' => 'Impacts graves sur les coupes sèches'],
                            ['track' => 'Piste A6 · Effets', 'label' => 'Risers et transitions cinéma', 'role' => 'Montée sonore avant les fondus au noir'],
                            ['track' => 'Piste A7 · Ambiance', 'label' => 'Grincements et chuchotements', 'role' => 'Bruits de fond réalistes'],
                        ],
                    ],
                ],
                'tools' => [
                    ['type' => 'pr', 'label' => 'Premiere Pro'],
                ],
                'skills' => [
                    'Montage vidéo',
                    'Détournement de genre (recut)',
                    'Rythme narratif',
                    'Sound design & mixage audio',
                    'Étalonnage noir et blanc',
                    'Habillage graphique & titrage',
                ],
            ],

            // 6. Communication digitale, SPA de Strasbourg (Associatif et réseaux sociaux)
            [
                'position' => 6,
                'slug' => 'communication-digitale-spa',
                'numberLabel' => 'Projet n° 06',
                'title' => 'Communication digitale, SPA de Strasbourg',
                'subtitle' => 'Lancement TikTok, interview, diaporamas écoles et charte graphique Canva',
                'category' => 'entreprise',
                'categoryLabel' => 'Projet en entreprise',
                'discipline' => 'Réseaux sociaux',
                'yearLabel' => '2026',
                'summary' => 'Stage d’un mois à la SPA de Strasbourg : lancement du compte TikTok officiel, interview d’un candidat aux élections municipales, refonte des diaporamas écoles et création de la charte graphique sur Canva.',
                'contextShort' => 'Accompagner la communication du refuge à travers des contenus digitaux, print et vidéo pour sensibiliser à l’adoption.',
                'deliverablesShort' => 'Compte TikTok lancé avec vidéos dynamiques, interview municipale, diaporamas écoles refondus et charte graphique Canva.',
                'noteLabel' => 'Stage de 1 mois',
                'noteText' => 'TikTok, interview, diaporamas et charte Canva.',
                'mockup' => 'editorial',
                'template' => 'editorial',
                'cover' => 'images/parcours/spa-strasbourg.jpg',
                'coverAlt' => 'Clara Chopard au refuge de la SPA de Strasbourg avec un chien lors d’un tournage',
                'description' => [
                    'Pendant ce stage à la SPA de Strasbourg, j’ai mené plusieurs missions concrètes pour faire connaître le refuge : lancement du compte TikTok officiel avec des vidéos dynamiques, réalisation d’une interview avec un candidat aux élections municipales et création d’une charte graphique complète sur Canva.',
                    'J’ai également refondu et mis à jour l’ensemble des diaporamas destinés aux présentations dans les écoles, en actualisant les contenus et en modernisant le design pour mieux sensibiliser le jeune public.',
                ],
                'ingredients' => [
                    'Problématique' => 'Structurer et dynamiser la communication locale du refuge de Strasbourg pour sensibiliser à l’adoption responsable.',
                    'Cible' => 'Habitants du secteur présents sur TikTok, établissements scolaires, familles et futurs adoptants.',
                    'Parti pris créatif' => 'Des vidéos dynamiques tournées au refuge et une charte graphique Canva lisible et cohérente sur tous les supports.',
                    'Livrables' => 'Interview avec un candidat aux élections municipales, lancement du compte TikTok, refonte complète des diaporamas écoles et charte graphique sur Canva.',
                    'Rôle' => 'Stagiaire en communication digitale pendant un mois.',
                    'Cadre' => 'Stage en entreprise à la SPA de Strasbourg (2026).',
                ],
                'media' => [
                    'gallery' => [
                        [
                            'src' => 'images/parcours/spa-strasbourg.jpg',
                            'alt' => 'Clara Chopard équipée d’un micro-cravate avec un chien au refuge de la SPA de Strasbourg',
                            'caption' => 'Tournage au refuge de la SPA de Strasbourg pour présenter les animaux à adopter.',
                        ],
                    ],
                ],
                'tools' => [
                    ['type' => 'canva', 'label' => 'Canva'],
                    ['type' => 'web', 'label' => 'TikTok'],
                    ['type' => 'strategy', 'label' => 'Planning éditorial'],
                ],
                'skills' => [
                    'Créativité',
                    'Gestion d’événements',
                    'Tournage de vidéos',
                    'Marketing sur les réseaux sociaux',
                    'Photographie',
                    'Communication',
                ],
            ],
        ];

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($records as $data) {
            $project = $this->projectRepository->findOneBy(['slug' => $data['slug']]);
            $isNew = $project === null;
            if (!$isNew && !$force) {
                $skipped++;
                continue;
            }
            if ($isNew) {
                $project = (new Project())->setSlug($data['slug']);
                $created++;
            } else {
                $updated++;
            }

            $category = ProjectCategory::from($data['category']);
            $template = ProjectTemplate::from($data['template']);

            $project
                ->setPosition($data['position'])
                ->setNumberLabel($data['numberLabel'])
                ->setTitle($data['title'])
                ->setSubtitle($data['subtitle'])
                ->setCategory($category)
                ->setCategoryLabel($category->label())
                ->setDiscipline($data['discipline'])
                ->setYearLabel($data['yearLabel'])
                ->setSummary($data['summary'])
                ->setContextShort($data['contextShort'])
                ->setDeliverablesShort($data['deliverablesShort'])
                ->setNoteLabel($data['noteLabel'])
                ->setNoteText($data['noteText'])
                ->setMockup($data['mockup'])
                ->setTemplate($template)
                ->setCover($data['cover'])
                ->setCoverAlt($data['coverAlt'])
                ->setDescription($data['description'])
                ->setIngredients($data['ingredients'])
                ->setMedia($data['media'])
                ->setTools($data['tools'])
                ->setSkills($data['skills'] ?? [])
                ->setExternalUrl($data['externalUrl'] ?? null)
                ->setExternalLabel($data['externalLabel'] ?? null)
                ->setExternalNote($data['externalNote'] ?? null)
                ->setPublished(true);

            if ($isNew) {
                $this->entityManager->persist($project);
            }
        }

        // Initialisation idempotente des entrées du parcours (ne remplace pas les éditions admin sans --force)
        $journeyCreated = $this->seedJourneyEntries($force);

        // Initialisation idempotente des blocs de contenus éditables
        $contentsCreated = $this->seedSiteContents($force);

        $this->entityManager->flush();

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'total' => count($records),
            'journeyCreated' => $journeyCreated,
            'contentsCreated' => $contentsCreated,
        ];
    }

    private function seedJourneyEntries(bool $force): int
    {
        $existingCount = $this->journeyEntryRepository->countAll();
        if ($existingCount > 0 && !$force) {
            return 0;
        }

        if ($force && $existingCount > 0) {
            foreach ($this->journeyEntryRepository->findAll() as $existing) {
                $this->entityManager->remove($existing);
            }
            $this->entityManager->flush();
        }

        $journey = $this->catalog->getJourneyData();
        $sections = [
            JourneyEntry::SECTION_STAGES => $journey['internships'],
            JourneyEntry::SECTION_EXPERIENCES => $journey['experiences'],
            JourneyEntry::SECTION_BENEVOLAT => $journey['volunteering'],
            JourneyEntry::SECTION_FORMATIONS => $journey['education'],
        ];

        $created = 0;
        foreach ($sections as $sectionKey => $items) {
            $pos = 1;
            foreach ($items as $item) {
                $entry = (new JourneyEntry())
                    ->setSection($sectionKey)
                    ->setTitle((string) $item['role'])
                    ->setOrganization((string) $item['org'])
                    ->setPeriod((string) $item['period'])
                    ->setBadge(isset($item['badge']) ? (string) $item['badge'] : null)
                    ->setBullets($item['bullets'] ?? [])
                    ->setSkills($item['skills'] ?? [])
                    ->setImage(isset($item['image']) ? (string) $item['image'] : null)
                    ->setImageAlt(isset($item['imageAlt']) ? (string) $item['imageAlt'] : null)
                    ->setIsPortrait((bool) ($item['portrait'] ?? false))
                    ->setIsUpcoming((bool) ($item['upcoming'] ?? false))
                    ->setPosition($pos++)
                    ->setIsPublished(true);

                $this->entityManager->persist($entry);
                $created++;
            }
        }

        return $created;
    }

    private function seedSiteContents(bool $force): int
    {
        $created = 0;
        foreach ($this->contentProvider->getDefaults() as $key => $payload) {
            $existing = $this->siteContentRepository->findOneByKey($key);
            if ($existing !== null) {
                if ($force) {
                    $existing->setPayload($payload);
                    $this->entityManager->persist($existing);
                }
                continue;
            }

            $this->entityManager->persist(new SiteContent($key, $payload));
            $created++;
        }

        return $created;
    }
}
