<?php

declare(strict_types=1);

namespace App\Service;

use App\Data\PortfolioCatalog;
use App\Entity\JourneyEntry;
use App\Entity\SiteContent;
use App\Repository\JourneyEntryRepository;
use App\Repository\SiteContentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Lit et enregistre les contenus éditables du site depuis Doctrine (SiteContent, JourneyEntry)
 * avec fallback transparent vers PortfolioCatalog et les paramètres d'environnement.
 */
final class SiteContentProvider implements ResetInterface
{
    public const KEY_HOME_HERO = 'home.hero';
    public const KEY_HOME_BIO = 'home.bio';
    public const KEY_STATUS_ALTERNANCE = 'status.alternance';
    public const KEY_SKILLS_COLUMNS = 'skills.columns';
    public const KEY_ABOUT_PROFILE = 'about.profile';
    public const KEY_CONTACT_INFO = 'contact.info';
    public const KEY_JOURNEY_HIGHLIGHT = 'journey.highlight';
    public const KEY_APPEARANCE = 'site.appearance';
    public const KEY_HOME_BLOCKS = 'home.blocks';
    public const KEY_ABOUT_BLOCKS = 'about.blocks';
    public const KEY_JOURNEY_BLOCKS = 'journey.blocks';

    public const DEFAULT_BIO_IMAGES = [
        'dish' => 'images/gastronomie/assiette-dressage.jpg',
        'portrait' => 'images/clara-portrait.jpg',
        'spices' => 'images/gastronomie/plat-epices.jpg',
    ];

    public const DEFAULT_ABOUT_INTRO_PHOTO = 'images/clara-strasbourg.jpg';
    public const DEFAULT_HIGHLIGHT_IMAGE = 'images/parcours/spa-strasbourg.jpg';

    public const SEO_DEFAULTS = [
        'home' => [
            'urlPath' => '/',
            'title' => 'L’amuse-bouche | Clara Chopard',
            'description' => 'Portfolio de Clara Chopard, étudiante en BUT Info-Com à Besançon : direction artistique, édition, webdesign, montage vidéo et communication culinaire.',
        ],
        'about' => [
            'urlPath' => '/en-cuisine',
            'title' => 'En cuisine | Clara Chopard',
            'description' => 'Découvrez le profil de Clara Chopard, ses deux casquettes en direction artistique et communication culinaire, ses passions, ses qualités et ses outils.',
        ],
        'projects' => [
            'urlPath' => '/a-la-carte',
            'title' => 'À la carte | Clara Chopard',
            'description' => 'Découvrez les réalisations de Clara Chopard en direction artistique, édition, webdesign, montage vidéo et communication digitale.',
        ],
        'journey' => [
            'urlPath' => '/le-parcours',
            'title' => 'Le parcours | Clara Chopard',
            'description' => 'Parcours de Clara Chopard : stages SPA et Jacques Bockel, Team JPO, Super U, ClapClap, Auchan, bénévolat et BUT Info-Com. Alternance dès sept. 2027.',
        ],
        'contact' => [
            'urlPath' => '/la-reservation',
            'title' => 'La réservation | Clara Chopard',
            'description' => 'Contactez Clara Chopard pour une alternance dès septembre 2027, un projet ou une collaboration. Formulaire sécurisé et CV PDF téléchargeable.',
        ],
    ];

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $rawPayloads = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $defaultsCache = null;

    public function __construct(
        private readonly PortfolioCatalog $catalog,
        private readonly SiteContentRepository $contentRepository,
        private readonly JourneyEntryRepository $journeyRepository,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%app.contact_recipient_email%')]
        private readonly string $defaultEmail,
        #[Autowire('%app.contact_phone%')]
        private readonly string $defaultPhone,
        #[Autowire('%app.linkedin_url%')]
        private readonly string $defaultLinkedIn,
    ) {
    }

    public function reset(): void
    {
        $this->cache = [];
        $this->rawPayloads = null;
        $this->defaultsCache = null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getDefaults(): array
    {
        if ($this->defaultsCache !== null) {
            return $this->defaultsCache;
        }

        $about = $this->catalog->getAboutData();
        $journey = $this->catalog->getJourneyData();
        $defaultCity = 'Besançon (25000) / Strasbourg';

        return $this->defaultsCache = [
            self::KEY_HOME_HERO => [
                'eyebrow' => 'Portfolio · Clara Chopard',
                'title' => 'Faire du design le premier ingrédient de la dégustation.',
                'subtitle' => 'Direction artistique et communication culinaire',
                'lead' => 'Étudiante en deuxième année de BUT Information-Communication (parcours Publicité) à l’IUT de Besançon-Vesoul, je conçois des supports imprimés, des sites web et des vidéos pour des marques et des maisons exigeantes.',
            ],
            self::KEY_STATUS_ALTERNANCE => [
                'shortLabel' => 'Alternance · Sept. 2027',
                'heroMeta' => 'À la recherche d’une alternance à compter de septembre 2027 en communication, publicité ou direction artistique.',
                'contactTitle' => 'Alternance dès septembre 2027',
                'contactText' => 'je recherche une alternance en communication, publicité, édition ou direction artistique au sein d’une agence, d’une marque ou d’une maison gastronomique.',
            ],
            self::KEY_HOME_BIO => [
                'title' => 'Mais qui suis-je ?',
                'images' => self::DEFAULT_BIO_IMAGES,
                'paragraphs' => [
                    'Chaque dimanche, je sors mes livres de cuisine pour préparer mes repas de la semaine. Je choisis cinq recettes, je fais mes courses et je cuisine trois heures d’affilée. C’est ma façon de m’organiser, et je travaille exactement pareil sur un projet de communication.',
                    'Je m’appelle Clara Chopard. Après un baccalauréat général en mathématiques, physique et SES, j’ai continué à dessiner, coudre et fabriquer des bijoux à côté de mes études. Ce mélange d’esprit structuré et de travaux manuels m’aide aujourd’hui à construire des mises en page propres et des idées visuelles solides.',
                    'Au fil de mes stages et de mes jobs, j’ai géré le compte TikTok officiel de la SPA de Strasbourg, fait du service en salle à l’Hôtel ClapClap et travaillé au rayon poissonnerie chez Super U à Truchtersheim ainsi qu’en caisse chez Auchan. En 2027, je ferai mon prochain stage à la Chocolaterie Jacques Bockel à Monswiller.',
                    'Je présente ici mes travaux réalisés à l’IUT et en stage. Je cherche une alternance à compter de septembre 2027 dans une agence, une maison gastronomique ou une marque créative.',
                ],
            ],
            self::KEY_SKILLS_COLUMNS => [
                'columns' => $this->catalog->getSkillsColumns(),
            ],
            self::KEY_ABOUT_PROFILE => [
                'subtitle' => 'Derrière les fourneaux de la création',
                'introPhoto' => self::DEFAULT_ABOUT_INTRO_PHOTO,
                'introPhotoAlt' => 'Clara Chopard sur un pont de Strasbourg devant la cathédrale',
                'presentationParagraphs' => [
                    'Je m’appelle Clara Chopard. Étudiante en deuxième année de BUT Information-Communication, parcours Publicité à l’IUT de Besançon-Vesoul, je m’intéresse de près à la gastronomie française et aux métiers de l’image.',
                    'J’aimerais rejoindre une maison d’excellence ou une agence de communication culinaire pour réunir cet intérêt pour la cuisine et mon travail publicitaire. J’aime concevoir des identités visuelles et des supports imprimés ou digitaux qui racontent honnêtement l’histoire d’un produit.',
                    'Avec un baccalauréat scientifique (mathématiques, physique et SES) complété par l’option Arts plastiques, je fonctionne de façon simple. Je prépare chaque projet avec méthode avant de chercher les idées visuelles les plus justes.',
                    'Je recherche aujourd’hui une alternance à compter de septembre 2027 en agence, dans une maison gastronomique ou au sein d’une marque créative.',
                ],
                'hats' => $about['hats'],
                'passions' => $about['passions'],
                'qualities' => $about['qualities'],
                'values' => $about['values'],
                'technicalSkills' => $about['technicalSkills'],
                'languages' => $about['languages'],
            ],
            self::KEY_CONTACT_INFO => [
                'email' => $this->defaultEmail,
                'phone' => $this->defaultPhone,
                'linkedinUrl' => $this->defaultLinkedIn,
                'city' => $defaultCity,
                'mobility' => 'Permis B en cours',
            ],
            self::KEY_JOURNEY_HIGHLIGHT => $journey['highlight'],
            self::KEY_APPEARANCE => [
                'theme' => 'bordeaux',
                'paletteMode' => 'preset',
                'radiusStyle' => 'soft',
                'customPalette' => ThemePaletteService::DEFAULT_CUSTOM_PALETTE,
                'accent' => 'default',
                'typographyPreset' => 'editorial',
                'fontScale' => 'balanced',
                'buttonStyle' => 'solid',
                'cardStyle' => 'bordered',
                'spacingScale' => 'balanced',
                'motionLevel' => 'fluid',
                'heroLayout' => 'centered',
                'stickyHeader' => true,
                'homeProjectsStyle' => 'scrollytelling',
                'showSkillsSection' => true,
                'showNextStepsSection' => true,
                'seo' => [
                    'home' => ['title' => '', 'description' => ''],
                    'about' => ['title' => '', 'description' => ''],
                    'projects' => ['title' => '', 'description' => ''],
                    'journey' => ['title' => '', 'description' => ''],
                    'contact' => ['title' => '', 'description' => ''],
                ],
            ],
            self::KEY_HOME_BLOCKS => ['blocks' => []],
            self::KEY_ABOUT_BLOCKS => ['blocks' => []],
            self::KEY_JOURNEY_BLOCKS => ['blocks' => []],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $key): array
    {
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $defaults = $this->getDefaults();
        $fallback = $defaults[$key] ?? [];

        if ($this->rawPayloads === null) {
            $this->rawPayloads = [];
            try {
                foreach ($this->contentRepository->findAll() as $row) {
                    $this->rawPayloads[$row->getContentKey()] = $row->getPayload();
                }
            } catch (\Throwable) {
                // Fallback transparent si la table n'est pas encore migrée
            }
        }

        if (isset($this->rawPayloads[$key])) {
            return $this->cache[$key] = array_replace($fallback, $this->rawPayloads[$key]);
        }

        return $this->cache[$key] = $fallback;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function save(string $key, array $payload, bool $flush = true): void
    {
        $entity = $this->contentRepository->findOneByKey($key);
        if ($entity === null) {
            $entity = new SiteContent($key, $payload);
        } else {
            $entity->setPayload($payload);
        }

        $this->entityManager->persist($entity);
        if ($flush) {
            $this->entityManager->flush();
        }
        if ($this->rawPayloads !== null) {
            $this->rawPayloads[$key] = $payload;
        }
        unset($this->cache[$key]);
    }

    public function flush(): void
    {
        $this->entityManager->flush();
    }

    /**
     * @return array<string, mixed>
     */
    public function getHomeHero(): array
    {
        return $this->get(self::KEY_HOME_HERO);
    }

    /**
     * @return array<string, mixed>
     */
    public function getHomeBio(): array
    {
        return $this->get(self::KEY_HOME_BIO);
    }

    /**
     * @return array<string, mixed>
     */
    public function getAlternanceStatus(): array
    {
        return $this->get(self::KEY_STATUS_ALTERNANCE);
    }

    /**
     * @return array<string, list<string>>
     */
    public function getSkillsColumns(): array
    {
        $data = $this->get(self::KEY_SKILLS_COLUMNS);
        $columns = $data['columns'] ?? [];

        return is_array($columns) && $columns !== [] ? $columns : $this->catalog->getSkillsColumns();
    }

    /**
     * @return array<string, mixed>
     */
    public function getAboutData(): array
    {
        return $this->get(self::KEY_ABOUT_PROFILE);
    }

    /**
     * @return array{email: string, phone: string, linkedinUrl: string, city: string, mobility: string}
     */
    public function getContactInfo(): array
    {
        $info = $this->get(self::KEY_CONTACT_INFO);

        return [
            'email' => (string) ($info['email'] ?? $this->defaultEmail),
            'phone' => (string) ($info['phone'] ?? $this->defaultPhone),
            'linkedinUrl' => (string) ($info['linkedinUrl'] ?? $this->defaultLinkedIn),
            'city' => (string) ($info['city'] ?? 'Besançon (25000) / Strasbourg'),
            'mobility' => (string) ($info['mobility'] ?? 'Permis B en cours'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getAppearance(): array
    {
        $defaults = $this->getDefaults()[self::KEY_APPEARANCE];
        $saved = $this->get(self::KEY_APPEARANCE);

        $theme = in_array($saved['theme'] ?? 'bordeaux', ThemePaletteService::ALLOWED_THEMES, true)
            ? (string) $saved['theme']
            : 'bordeaux';
        $paletteMode = ($theme === 'custom' || ($saved['paletteMode'] ?? 'preset') === 'custom')
            ? 'custom'
            : 'preset';
        if ($paletteMode === 'custom') {
            $theme = 'custom';
        }
        $radiusStyle = in_array($saved['radiusStyle'] ?? 'soft', ThemePaletteService::ALLOWED_RADIUS_STYLES, true)
            ? (string) $saved['radiusStyle']
            : 'soft';
        $rawCustom = is_array($saved['customPalette'] ?? null) ? $saved['customPalette'] : [];
        $customSurface = trim((string) ($rawCustom['surface'] ?? ''));
        $customPalette = [
            'bg' => ThemePaletteService::normalizeHex((string) ($rawCustom['bg'] ?? ''), ThemePaletteService::DEFAULT_CUSTOM_PALETTE['bg']),
            'primary' => ThemePaletteService::normalizeHex((string) ($rawCustom['primary'] ?? ''), ThemePaletteService::DEFAULT_CUSTOM_PALETTE['primary']),
            'text' => ThemePaletteService::normalizeHex((string) ($rawCustom['text'] ?? ''), ThemePaletteService::DEFAULT_CUSTOM_PALETTE['text']),
            'secondary' => ThemePaletteService::normalizeHex((string) ($rawCustom['secondary'] ?? ''), ThemePaletteService::DEFAULT_CUSTOM_PALETTE['secondary']),
            'surface' => ThemePaletteService::isValidHex($customSurface) ? strtoupper($customSurface) : '',
        ];
        $accent = in_array($saved['accent'] ?? 'default', ThemePaletteService::ALLOWED_ACCENTS, true)
            ? (string) $saved['accent']
            : 'default';
        $typographyPreset = array_key_exists((string) ($saved['typographyPreset'] ?? 'editorial'), ThemePaletteService::TYPOGRAPHY_PRESETS)
            ? (string) ($saved['typographyPreset'] ?? 'editorial')
            : 'editorial';
        $fontScale = array_key_exists((string) ($saved['fontScale'] ?? 'balanced'), ThemePaletteService::FONT_SCALES)
            ? (string) ($saved['fontScale'] ?? 'balanced')
            : 'balanced';
        $buttonStyle = in_array($saved['buttonStyle'] ?? 'solid', ThemePaletteService::ALLOWED_BUTTON_STYLES, true)
            ? (string) $saved['buttonStyle']
            : 'solid';
        $cardStyle = in_array($saved['cardStyle'] ?? 'bordered', ThemePaletteService::ALLOWED_CARD_STYLES, true)
            ? (string) $saved['cardStyle']
            : 'bordered';
        $spacingScale = in_array($saved['spacingScale'] ?? 'balanced', ThemePaletteService::ALLOWED_SPACING_SCALES, true)
            ? (string) $saved['spacingScale']
            : 'balanced';
        $motionLevel = in_array($saved['motionLevel'] ?? 'fluid', ThemePaletteService::ALLOWED_MOTION_LEVELS, true)
            ? (string) $saved['motionLevel']
            : 'fluid';
        $heroLayout = in_array($saved['heroLayout'] ?? 'centered', ThemePaletteService::ALLOWED_HERO_LAYOUTS, true)
            ? (string) $saved['heroLayout']
            : 'centered';
        $homeProjectsStyle = in_array($saved['homeProjectsStyle'] ?? 'scrollytelling', ['scrollytelling', 'grid'], true)
            ? (string) $saved['homeProjectsStyle']
            : 'scrollytelling';

        $seo = $defaults['seo'];
        if (isset($saved['seo']) && is_array($saved['seo'])) {
            foreach (array_keys($seo) as $pageKey) {
                if (isset($saved['seo'][$pageKey]) && is_array($saved['seo'][$pageKey])) {
                    $seo[$pageKey] = [
                        'title' => trim((string) ($saved['seo'][$pageKey]['title'] ?? '')),
                        'description' => trim((string) ($saved['seo'][$pageKey]['description'] ?? '')),
                    ];
                }
            }
        }

        return [
            'theme' => $theme,
            'paletteMode' => $paletteMode,
            'radiusStyle' => $radiusStyle,
            'customPalette' => $customPalette,
            'accent' => $accent,
            'typographyPreset' => $typographyPreset,
            'fontScale' => $fontScale,
            'buttonStyle' => $buttonStyle,
            'cardStyle' => $cardStyle,
            'spacingScale' => $spacingScale,
            'motionLevel' => $motionLevel,
            'heroLayout' => $heroLayout,
            'stickyHeader' => (bool) ($saved['stickyHeader'] ?? true),
            'homeProjectsStyle' => $homeProjectsStyle,
            'showSkillsSection' => (bool) ($saved['showSkillsSection'] ?? true),
            'showNextStepsSection' => (bool) ($saved['showNextStepsSection'] ?? true),
            'seo' => $seo,
        ];
    }

    public function resetAppearance(): void
    {
        $this->save(self::KEY_APPEARANCE, $this->getDefaults()[self::KEY_APPEARANCE]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getPageBlocks(string $key): array
    {
        if (!in_array($key, [self::KEY_HOME_BLOCKS, self::KEY_ABOUT_BLOCKS, self::KEY_JOURNEY_BLOCKS], true)) {
            return [];
        }

        $data = $this->get($key);

        return is_array($data['blocks'] ?? null) ? array_values($data['blocks']) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getJourneyData(): array
    {
        $highlight = $this->get(self::KEY_JOURNEY_HIGHLIGHT);
        $fallback = $this->catalog->getJourneyData();

        try {
            $allPublished = $this->journeyRepository->findAllPublishedOrdered();
            if ($allPublished === [] && $this->journeyRepository->countAll() === 0) {
                return [
                    'highlight' => $highlight,
                    'internships' => $fallback['internships'],
                    'experiences' => $fallback['experiences'],
                    'volunteering' => $fallback['volunteering'],
                    'education' => $fallback['education'],
                ];
            }

            $grouped = [
                JourneyEntry::SECTION_STAGES => [],
                JourneyEntry::SECTION_EXPERIENCES => [],
                JourneyEntry::SECTION_BENEVOLAT => [],
                JourneyEntry::SECTION_FORMATIONS => [],
            ];
            foreach ($allPublished as $entry) {
                $section = $entry->getSection();
                if (isset($grouped[$section])) {
                    $grouped[$section][] = $entry->toViewArray();
                }
            }

            return [
                'highlight' => $highlight,
                'internships' => $grouped[JourneyEntry::SECTION_STAGES],
                'experiences' => $grouped[JourneyEntry::SECTION_EXPERIENCES],
                'volunteering' => $grouped[JourneyEntry::SECTION_BENEVOLAT],
                'education' => $grouped[JourneyEntry::SECTION_FORMATIONS],
            ];
        } catch (\Throwable) {
            return [
                'highlight' => $highlight,
                'internships' => $fallback['internships'],
                'experiences' => $fallback['experiences'],
                'volunteering' => $fallback['volunteering'],
                'education' => $fallback['education'],
            ];
        }
    }
}
