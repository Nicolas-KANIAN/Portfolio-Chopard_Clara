<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Mise à jour idempotente des contenus déjà en base de production (projets, compétences,
 * langues, parcours, Team JPO et rubrique Bénévolat), sans toucher à `admin_user` ni `contact_message`.
 */
final class Version20261228140500 extends AbstractMigration
{
    private const JSON_FLAGS = \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;

    public function getDescription(): string
    {
        return 'Mise à jour éditoriale et médias des projets, compétences, langues, Team JPO et Bénévolat (bases déjà peuplées)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('SELECT 1');
    }

    public function postUp(Schema $schema): void
    {
        $linkedinUrl = $_ENV['APP_LINKEDIN_URL'] ?? $_SERVER['APP_LINKEDIN_URL'] ?? 'https://www.linkedin.com/in/clara-chopard/';
        $this->syncProjects((string) $linkedinUrl);
        $this->syncJourney();
        $this->syncSiteContents();
    }

    public function down(Schema $schema): void
    {
        // Migration de données éditoriales idempotente : pas de retour arrière destructif.
        $this->addSql('SELECT 1');
    }

    private function syncProjects(string $linkedinUrl): void
    {
        $updates = [
            'couverture-comme-la-nonna' => [
                'year_label' => '2026',
                'skills' => [
                    'Direction artistique',
                    'Mise en page éditoriale',
                    'Design graphique',
                    'Identité visuelle',
                    'Typographie',
                    'Création de contenu',
                ],
            ],
            'pub-caudalie' => [
                'summary' => 'Réalisation d’un spot publicitaire de 28 secondes pour la marque de cosmétique naturelle Caudalie lors d’une semaine vidéo dédiée à la promotion de marque.',
                'context_short' => 'Promouvoir une marque lors d’une semaine vidéo en choisissant l’univers naturel et sensoriel de Caudalie.',
                'deliverables_short' => 'Film publicitaire HD 16:9 monté sur Premiere Pro, visible ici et sur LinkedIn.',
                'note_text' => 'Spot publicitaire visible ici et sur mon profil LinkedIn.',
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
                    'videoPath' => 'uploads/projets/pub-caudalie.mp4',
                    'videoNote' => 'Film publicitaire en HD (28 secondes), également disponible sur mon profil LinkedIn. Pensez à activer le son pour le regarder dans de bonnes conditions.',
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
                'external_url' => $linkedinUrl,
                'external_label' => 'Voir aussi sur LinkedIn',
            ],
            'magazine-vogue-france' => [
                'subtitle' => 'Maquette de couverture inspirée des codes de la presse mode',
                'summary' => 'Création d’une couverture de presse mode (Vogue France, août 2026, n° 1067) respectant la charte éditoriale du magazine.',
                'context_short' => 'Reprendre les codes graphiques et typographiques d’une couverture de presse mode.',
                'deliverables_short' => 'Maquette de couverture haute définition au format magazine.',
                'note_text' => 'Couverture n° 1067, août 2026.',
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
            'ecosysteme-digital-granola' => [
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
            ],
            'bande-annonce-babysitting' => [
                'media' => [
                    'videoPath' => 'uploads/projets/babysitting-bande-annonce.mp4',
                    'audioPath' => null,
                    'audioTitle' => null,
                    'audioDuration' => null,
                    'videoNote' => 'Bande-annonce exportée en MP4. Pensez à activer le son pour écouter le mixage.',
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
            'communication-digitale-spa' => [
                'subtitle' => 'Lancement TikTok, interview, diaporamas écoles et charte graphique Canva',
                'summary' => 'Stage d’un mois à la SPA de Strasbourg : lancement du compte TikTok officiel, interview d’un candidat aux élections municipales, refonte des diaporamas écoles et création de la charte graphique sur Canva.',
                'context_short' => 'Accompagner la communication du refuge à travers des contenus digitaux, print et vidéo pour sensibiliser à l’adoption.',
                'deliverables_short' => 'Compte TikTok lancé avec vidéos dynamiques, interview municipale, diaporamas écoles refondus et charte graphique Canva.',
                'note_text' => 'TikTok, interview, diaporamas et charte Canva.',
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

        $jsonColumns = ['description', 'ingredients', 'media', 'tools', 'skills'];

        foreach ($updates as $slug => $fields) {
            $exists = $this->connection->fetchOne('SELECT id FROM project WHERE slug = :slug', ['slug' => $slug]);
            if ($exists === false) {
                continue;
            }

            $sets = [];
            $params = ['slug' => $slug];
            foreach ($fields as $col => $value) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = \in_array($col, $jsonColumns, true)
                    ? json_encode($value, self::JSON_FLAGS | \JSON_THROW_ON_ERROR)
                    : $value;
            }

            $this->connection->executeStatement(
                'UPDATE project SET ' . implode(', ', $sets) . ' WHERE slug = :slug',
                $params
            );
        }
    }

    private function syncJourney(): void
    {
        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM journey_entry');
        if ($count === 0) {
            return;
        }

        // Stage SPA de Strasbourg : missions sans YouTube + compétences
        $this->connection->executeStatement(
            "UPDATE journey_entry SET bullets = :bullets, skills = :skills WHERE section = 'stages' AND organization LIKE :org",
            [
                'bullets' => json_encode([
                    'Réalisation d’une interview avec un candidat aux élections municipales.',
                    'Lancement du compte TikTok de la SPA de Strasbourg avec la création de vidéos dynamiques.',
                    'Refonte et mise à jour de l’ensemble des diaporamas destinés aux présentations dans les écoles (actualisation des contenus et refonte du design).',
                    'Création d’une charte graphique pour la SPA de Strasbourg sur Canva.',
                ], self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                'skills' => json_encode([
                    'Créativité',
                    'Gestion d’événements',
                    'Tournage de vidéos',
                    'Marketing sur les réseaux sociaux',
                    'Photographie',
                    'Communication',
                ], self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                'org' => '%SPA de Strasbourg%',
            ]
        );

        // Team JPO (nouveau poste en tête de la section Expériences professionnelles)
        $teamJpoExists = $this->connection->fetchOne(
            "SELECT id FROM journey_entry WHERE section = 'experiences' AND organization = :org AND title = :title",
            ['org' => 'Team JPO', 'title' => 'Graphiste']
        );
        if ($teamJpoExists === false) {
            $this->connection->executeStatement("UPDATE journey_entry SET position = position + 1 WHERE section = 'experiences'");
            $this->connection->executeStatement(
                'INSERT INTO journey_entry (section, title, organization, period, badge, bullets, skills, image, image_alt, is_portrait, is_upcoming, position, is_published) VALUES (:section, :title, :organization, :period, NULL, :bullets, :skills, NULL, NULL, 0, 0, 1, 1)',
                [
                    'section' => 'experiences',
                    'title' => 'Graphiste',
                    'organization' => 'Team JPO',
                    'period' => 'Septembre 2026 – Septembre 2027',
                    'bullets' => json_encode([
                        'Diaporamas de présentation pour les lycées.',
                        'Création de la charte graphique.',
                        'Présence sur les salons (Studyrama, Salon de l’Étudiant).',
                        'Création d’étiquettes pour les salons.',
                        'Création d’une affiche pour rechercher des bénévoles pour la JPO de janvier.',
                    ], self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                    'skills' => json_encode([
                        'Communication organisationnelle',
                        'Organisation d’événements',
                        'Communication interne',
                    ], self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                ]
            );
        }

        // Super U -> Extra en poissonnerie
        $this->connection->executeStatement(
            "UPDATE journey_entry SET title = :title WHERE section = 'experiences' AND organization LIKE :org",
            ['title' => 'Extra en poissonnerie', 'org' => '%Super U%']
        );

        // Hôtel ClapClap -> Août 2026 + compétences
        $this->connection->executeStatement(
            "UPDATE journey_entry SET period = :period, skills = :skills WHERE section = 'experiences' AND organization LIKE :org",
            [
                'period' => 'Août 2026',
                'skills' => json_encode(['Anglais', 'Service de bar', 'Serveuse', 'Esprit d’équipe', 'Adaptabilité'], self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                'org' => '%ClapClap%',
            ]
        );

        // Auchan -> Étés 2025 – 2026 + compétences
        $this->connection->executeStatement(
            "UPDATE journey_entry SET period = :period, skills = :skills WHERE section = 'experiences' AND organization LIKE :org",
            [
                'period' => 'Étés 2025 – 2026',
                'skills' => json_encode(['Responsabilité', 'Sens de l’organisation', 'Patience', 'Empathie', 'Anglais'], self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                'org' => '%Auchan%',
            ]
        );

        // Garde d'enfants -> compétence
        $this->connection->executeStatement(
            "UPDATE journey_entry SET skills = :skills WHERE section = 'experiences' AND title LIKE :title",
            [
                'skills' => json_encode(['Garde d’enfants'], self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                'title' => '%Garde d%enfants%',
            ]
        );

        // Nouvelle section Bénévolat
        $volunteers = [
            [
                'title' => 'Bénévole JPO',
                'organization' => 'IUT de Besançon-Vesoul, Besançon',
                'period' => 'Janvier 2026',
                'bullets' => [
                    'Accueil des futurs étudiants et de leurs familles.',
                    'Visite guidée de l’IUT et présentation de la formation.',
                    'Réponse aux questions sur les études et la vie étudiante.',
                    'Partage de mon expérience étudiante lors des JPO.',
                ],
                'position' => 1,
            ],
            [
                'title' => 'Bénévole SPA',
                'organization' => 'SPA de Strasbourg',
                'period' => '1 an à partir d’avril 2026',
                'bullets' => [
                    'Promenade des chiens.',
                    'Nourrissage.',
                    'Nettoyage.',
                ],
                'position' => 2,
            ],
        ];

        foreach ($volunteers as $v) {
            $exists = $this->connection->fetchOne(
                "SELECT id FROM journey_entry WHERE section = 'benevolat' AND title = :title",
                ['title' => $v['title']]
            );
            if ($exists !== false) {
                continue;
            }
            $this->connection->executeStatement(
                'INSERT INTO journey_entry (section, title, organization, period, badge, bullets, skills, image, image_alt, is_portrait, is_upcoming, position, is_published) VALUES (:section, :title, :organization, :period, NULL, :bullets, :skills, NULL, NULL, 0, 0, :position, 1)',
                [
                    'section' => 'benevolat',
                    'title' => $v['title'],
                    'organization' => $v['organization'],
                    'period' => $v['period'],
                    'bullets' => json_encode($v['bullets'], self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                    'skills' => '[]',
                    'position' => $v['position'],
                ]
            );
        }
    }

    private function syncSiteContents(): void
    {
        // Langues dans about.profile (Anglais B2, Allemand B1)
        $aboutRow = $this->connection->fetchAssociative(
            'SELECT id, payload FROM site_content WHERE content_key = :k',
            ['k' => 'about.profile']
        );
        if (is_array($aboutRow) && isset($aboutRow['payload'])) {
            $payload = json_decode((string) $aboutRow['payload'], true);
            if (is_array($payload)) {
                $payload['languages'] = [
                    ['name' => 'Anglais', 'level' => 'Niveau B2'],
                    ['name' => 'Allemand', 'level' => 'Niveau B1'],
                ];
                $this->connection->executeStatement(
                    'UPDATE site_content SET payload = :payload WHERE id = :id',
                    [
                        'payload' => json_encode($payload, self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                        'id' => $aboutRow['id'],
                    ]
                );
            }
        }

        // Expérience marquante SPA dans journey.highlight (sans mention de YouTube)
        $hlRow = $this->connection->fetchAssociative(
            'SELECT id, payload FROM site_content WHERE content_key = :k',
            ['k' => 'journey.highlight']
        );
        if (is_array($hlRow) && isset($hlRow['payload'])) {
            $payload = json_decode((string) $hlRow['payload'], true);
            if (is_array($payload)) {
                $payload['quote'] = '« Lancer le compte TikTok officiel d’un refuge et créer sa charte graphique m’a appris à trouver le bon ton, à tenir un rythme de publication régulier et à créer des contenus utiles pour faire adopter les animaux. »';
                $payload['description'] = 'Pendant un mois à la SPA de Strasbourg, j’ai lancé le compte TikTok officiel, réalisé l’interview d’un candidat aux élections municipales, refondu les diaporamas destinés aux écoles et créé la charte graphique sur Canva.';
                $this->connection->executeStatement(
                    'UPDATE site_content SET payload = :payload WHERE id = :id',
                    [
                        'payload' => json_encode($payload, self::JSON_FLAGS | \JSON_THROW_ON_ERROR),
                        'id' => $hlRow['id'],
                    ]
                );
            }
        }
    }
}
