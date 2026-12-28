<?php

declare(strict_types=1);

namespace App\Data;

/**
 * Contenu éditorial statique (accueil savoir-faire, En cuisine, Le parcours).
 *
 * Les projets sont exclusivement stockés et interrogés en base via Doctrine
 * (App\Entity\Project / App\Repository\ProjectRepository / App\DataFixtures\AppFixtures).
 */
final class PortfolioCatalog
{
    /**
     * @return array<string, list<string>>
     */
    public function getSkillsColumns(): array
    {
        return [
            'Stratégie et conception' => [
                'Positionnement et stratégie de marque',
                'Étude de cible et analyse des usages',
                'Conception-rédaction et storytelling',
                'Déploiement de campagnes print et digitales',
            ],
            'Création visuelle' => [
                'Identité visuelle et charte graphique',
                'Édition imprimée et mise en page',
                'Webdesign et montage vidéo',
                'Direction artistique et retouche photo',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getAboutData(): array
    {
        return [
            'hats' => [
                [
                    'title' => 'Direction artistique',
                    'image' => 'images/gastronomie/menu-editorial.jpg',
                    'alt' => 'Mise en page de direction artistique réunissant les projets Comme la Nonna, Vogue France et un nuancier papier',
                    'text' => 'Je construis des identités visuelles claires, avec une vraie attention portée à la typographie, aux couleurs et à la lisibilité. Je décline ensuite cet univers sur les supports imprimés, le web et la vidéo.',
                ],
                [
                    'title' => 'Communication culinaire',
                    'image' => 'images/gastronomie/tarte-meringuee.jpg',
                    'alt' => 'Tartelette au citron meringuée caramélisée sur assiette en grès, serviette bordeaux et fourchette dorée',
                    'text' => 'J’aime parler de cuisine, de produits et d’artisanat de façon simple et fidèle. Je conçois des campagnes, des contenus pour les réseaux sociaux et des supports éditoriaux adaptés à chaque maison.',
                ],
            ],
            'passions' => [
                'Cuisine faite maison et gastronomie',
                'Mode, défilés et presse magazine',
                'Voyages (Paris, Barcelone, Royaume-Uni)',
                'Sport (danse, musculation, natation)',
                'Lecture et romans contemporains',
                'Travaux manuels (couture, croquis, création de bijoux)',
            ],
            'qualities' => [
                'Organisée',
                'Créative',
                'Esprit d’équipe',
                'Curieuse',
                'Autonome',
                'Rigoureuse',
                'Réactive',
            ],
            'values' => [
                'Sincérité et respect du travail artisanal',
                'Soin du détail sur chaque support',
                'Écoute et entraide en équipe',
                'Curiosité et envie d’apprendre sur le terrain',
            ],
            'technicalSkills' => [
                'Animation de réseaux sociaux et stratégie digitale',
                'PAO sur la Suite Adobe (Photoshop, Illustrator, InDesign)',
                'Montage vidéo et habillage sonore sur Premiere Pro',
                'Gestion de projet et planning éditorial',
                'Conception-rédaction publicitaire',
                'Croquis préparatoires, maquettes et relation client',
            ],
            'languages' => [
                ['name' => 'Anglais', 'level' => 'Niveau B2'],
                ['name' => 'Allemand', 'level' => 'Niveau B1'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getJourneyData(): array
    {
        return [
            'highlight' => [
                'badge' => 'Expérience marquante',
                'title' => 'Stage en communication, SPA de Strasbourg',
                'period' => '2026 · 1 mois',
                'quote' => '« Lancer le compte TikTok officiel d’un refuge et créer sa charte graphique m’a appris à trouver le bon ton, à tenir un rythme de publication régulier et à créer des contenus utiles pour faire adopter les animaux. »',
                'description' => 'Pendant un mois à la SPA de Strasbourg, j’ai lancé le compte TikTok officiel, réalisé l’interview d’un candidat aux élections municipales, refondu les diaporamas destinés aux écoles et créé la charte graphique sur Canva.',
                'image' => 'images/parcours/spa-strasbourg.jpg',
                'imageAlt' => 'Clara Chopard au refuge de la SPA de Strasbourg avec un chien lors d’un tournage',
            ],
            'internships' => [
                [
                    'role' => 'Stage en communication, chocolaterie artisanale',
                    'org' => 'Chocolaterie Jacques Bockel, Monswiller',
                    'period' => '2027 · À venir',
                    'upcoming' => true,
                    'badge' => 'Stage à venir · 2027',
                    'image' => 'images/parcours/jacques-bockel-monswiller.jpg',
                    'imageAlt' => 'Façade de la Chocolaterie Jacques Bockel à Monswiller',
                    'bullets' => [
                        'Découverte du fonctionnement quotidien d’une chocolaterie artisanale alsacienne.',
                        'Création de contenus éditoriaux et digitaux autour des gammes de chocolats et des temps forts de la boutique.',
                        'Soutien aux actions de communication locale et à la mise en avant des produits.',
                    ],
                ],
                [
                    'role' => 'Stage en communication digitale (1 mois)',
                    'org' => 'SPA de Strasbourg',
                    'period' => '2026',
                    'upcoming' => false,
                    'portrait' => true,
                    'image' => 'images/parcours/spa-strasbourg.jpg',
                    'imageAlt' => 'Clara Chopard lors de son stage en communication à la SPA de Strasbourg',
                    'bullets' => [
                        'Réalisation d’une interview avec un candidat aux élections municipales.',
                        'Lancement du compte TikTok de la SPA de Strasbourg avec la création de vidéos dynamiques.',
                        'Refonte et mise à jour de l’ensemble des diaporamas destinés aux présentations dans les écoles (actualisation des contenus et refonte du design).',
                        'Création d’une charte graphique pour la SPA de Strasbourg sur Canva.',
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
            ],
            'experiences' => [
                [
                    'role' => 'Graphiste',
                    'org' => 'Team JPO',
                    'period' => 'Septembre 2026 – Septembre 2027',
                    'image' => 'images/parcours/team-jpo.jpg',
                    'imageAlt' => 'Bureau de création graphique avec nuancier crème, bordeaux et doré, esquisses d’affiches et supports de salon étudiant pour la Team JPO',
                    'bullets' => [
                        'Diaporamas de présentation pour les lycées.',
                        'Création de la charte graphique.',
                        'Présence sur les salons (Studyrama, Salon de l’Étudiant).',
                        'Création d’étiquettes pour les salons.',
                        'Création d’une affiche pour rechercher des bénévoles pour la JPO de janvier.',
                    ],
                    'skills' => [
                        'Communication organisationnelle',
                        'Organisation d’événements',
                        'Communication interne',
                    ],
                ],
                [
                    'role' => 'Extra en poissonnerie',
                    'org' => 'Supermarché Super U, Truchtersheim (Grand Est, sur site)',
                    'period' => 'Décembre 2026 · 1 mois',
                    'image' => 'images/parcours/super-u-poissonnerie.jpg',
                    'imageAlt' => 'Étal de poissonnerie fraîche sur glace pilée avec langoustines, gambas et crabe',
                    'bullets' => [
                        'Vente et conseil client sur les produits de la mer.',
                        'Découpe, préparation à la demande et remise des commandes de Noël.',
                        'Mise en rayon et nettoyage de l’étal selon les règles d’hygiène.',
                    ],
                    'skills' => [
                        'Gestion des pics d’activité',
                        'Vente',
                        'Relation client',
                        'Sécurité alimentaire',
                        'Travail d’équipe',
                    ],
                ],
                [
                    'role' => 'Extra en restauration',
                    'org' => 'Hôtel ClapClap, Strasbourg',
                    'period' => 'Août 2026',
                    'image' => 'images/parcours/hotel-clapclap.jpg',
                    'imageAlt' => 'Salon et bar de l’Hôtel ClapClap à Strasbourg',
                    'bullets' => [
                        'Accueil des clients et service en salle et au bar.',
                        'Préparation des cocktails et des boissons.',
                        'Mise en place des tables, débarrassage et coordination avec l’équipe.',
                    ],
                    'skills' => [
                        'Anglais',
                        'Service de bar',
                        'Serveuse',
                        'Esprit d’équipe',
                        'Adaptabilité',
                    ],
                ],
                [
                    'role' => 'Hôtesse de caisse (3 mois sur 2 ans)',
                    'org' => 'Auchan, Marlenheim',
                    'period' => 'Étés 2025 – 2026',
                    'image' => 'images/parcours/auchan-marlenheim.jpg',
                    'imageAlt' => 'Ligne de caisses et tapis d’encaissement en supermarché',
                    'bullets' => [
                        'Tenue de caisse et encaissement en autonomie.',
                        'Accueil et renseignement des clients en magasin.',
                        'Gestion du rythme aux heures d’affluence avec l’équipe de caisse.',
                    ],
                    'skills' => [
                        'Responsabilité',
                        'Sens de l’organisation',
                        'Patience',
                        'Empathie',
                        'Anglais',
                    ],
                ],
                [
                    'role' => 'Garde d’enfants (week-ends)',
                    'org' => 'Strasbourg et alentours',
                    'period' => '2020-2021',
                    'image' => 'images/parcours/babysitting.jpg',
                    'imageAlt' => 'Table d’activités créatives pour enfants avec carnet de dessins, crayons de couleur et blocs en bois',
                    'bullets' => [
                        'Garde d’enfants le week-end en veillant à leur sécurité.',
                        'Ateliers créatifs, jeux calmes et aide aux devoirs.',
                        'Gestion des imprévus et lien régulier avec les parents.',
                    ],
                    'skills' => [
                        'Garde d’enfants',
                    ],
                ],
            ],
            'volunteering' => [
                [
                    'role' => 'Bénévole JPO',
                    'org' => 'IUT de Besançon-Vesoul, Besançon',
                    'period' => 'Janvier 2026',
                    'bullets' => [
                        'Accueil des futurs étudiants et de leurs familles.',
                        'Visite guidée de l’IUT et présentation de la formation.',
                        'Réponse aux questions sur les études et la vie étudiante.',
                        'Partage de mon expérience étudiante lors des JPO.',
                    ],
                ],
                [
                    'role' => 'Bénévole SPA',
                    'org' => 'SPA de Strasbourg',
                    'period' => '1 an à partir d’avril 2026',
                    'bullets' => [
                        'Promenade des chiens.',
                        'Nourrissage.',
                        'Nettoyage.',
                    ],
                ],
            ],
            'education' => [
                [
                    'role' => 'BUT Information-Communication, parcours Publicité',
                    'org' => 'IUT de Besançon-Vesoul, Besançon',
                    'period' => '2025-2028',
                    'bullets' => [
                        'Stratégie de communication, marketing et analyse de cibles.',
                        'Créativité publicitaire et conception-rédaction.',
                        'PAO et mise en page sur Photoshop, Illustrator et InDesign.',
                        'Audiovisuel et montage vidéo sur Adobe Premiere Pro.',
                        'Campagne de sensibilisation pour la SPA de Saverne et projets de direction artistique.',
                    ],
                ],
                [
                    'role' => 'Baccalauréat général',
                    'org' => 'Lycée Saint-Étienne, Strasbourg',
                    'period' => '2025',
                    'bullets' => [
                        'Spécialités Mathématiques, Sciences économiques et sociales (SES) et Physique.',
                        'Option facultative Arts plastiques.',
                    ],
                ],
            ],
        ];
    }
}
