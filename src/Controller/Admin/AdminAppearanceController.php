<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\SiteContentProvider;
use App\Service\ThemePaletteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/apparence')]
final class AdminAppearanceController extends AbstractController
{
    private const SEO_PAGES = [
        'home' => 'Accueil (L’amuse-bouche)',
        'about' => 'En cuisine (À propos)',
        'projects' => 'À la carte (Projets)',
        'journey' => 'Le parcours',
        'contact' => 'La réservation (Contact)',
    ];

    private const SEO_DEFAULTS = [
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

    public function __construct(
        private readonly SiteContentProvider $contentProvider,
    ) {
    }

    #[Route('', name: 'app_admin_appearance', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('appearance_save', (string) $request->request->get('_csrf_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $validationErrors = [];

            $theme = (string) $request->request->get('theme', 'bordeaux');
            if (!in_array($theme, ThemePaletteService::ALLOWED_THEMES, true)) {
                $validationErrors[] = 'La palette sélectionnée n’est pas valide.';
                $theme = 'bordeaux';
            }
            $paletteMode = $theme === 'custom' ? 'custom' : 'preset';

            $radiusStyle = (string) $request->request->get('radiusStyle', 'soft');
            if (!in_array($radiusStyle, ThemePaletteService::ALLOWED_RADIUS_STYLES, true)) {
                $validationErrors[] = 'Le style d’arrondis sélectionné n’est pas valide.';
                $radiusStyle = 'soft';
            }

            $accent = (string) $request->request->get('accent', 'default');
            if (!in_array($accent, ThemePaletteService::ALLOWED_ACCENTS, true)) {
                $validationErrors[] = 'La couleur d’accent sélectionnée n’est pas valide.';
                $accent = 'default';
            }

            $typographyPreset = (string) $request->request->get('typographyPreset', 'editorial');
            if (!array_key_exists($typographyPreset, ThemePaletteService::TYPOGRAPHY_PRESETS)) {
                $validationErrors[] = 'Le duo typographique sélectionné n’est pas valide.';
                $typographyPreset = 'editorial';
            }

            $fontScale = (string) $request->request->get('fontScale', 'balanced');
            if (!array_key_exists($fontScale, ThemePaletteService::FONT_SCALES)) {
                $validationErrors[] = 'L’échelle de texte sélectionnée n’est pas valide.';
                $fontScale = 'balanced';
            }

            $buttonStyle = (string) $request->request->get('buttonStyle', 'solid');
            if (!in_array($buttonStyle, ThemePaletteService::ALLOWED_BUTTON_STYLES, true)) {
                $validationErrors[] = 'Le style de boutons sélectionné n’est pas valide.';
                $buttonStyle = 'solid';
            }

            $cardStyle = (string) $request->request->get('cardStyle', 'bordered');
            if (!in_array($cardStyle, ThemePaletteService::ALLOWED_CARD_STYLES, true)) {
                $validationErrors[] = 'Le style de cartes sélectionné n’est pas valide.';
                $cardStyle = 'bordered';
            }

            $spacingScale = (string) $request->request->get('spacingScale', 'balanced');
            if (!in_array($spacingScale, ThemePaletteService::ALLOWED_SPACING_SCALES, true)) {
                $validationErrors[] = 'Le rythme d’espacement sélectionné n’est pas valide.';
                $spacingScale = 'balanced';
            }

            $motionLevel = (string) $request->request->get('motionLevel', 'fluid');
            if (!in_array($motionLevel, ThemePaletteService::ALLOWED_MOTION_LEVELS, true)) {
                $validationErrors[] = 'L’intensité d’animation sélectionnée n’est pas valide.';
                $motionLevel = 'fluid';
            }

            $heroLayout = (string) $request->request->get('heroLayout', 'centered');
            if (!in_array($heroLayout, ThemePaletteService::ALLOWED_HERO_LAYOUTS, true)) {
                $validationErrors[] = 'La disposition d’ouverture sélectionnée n’est pas valide.';
                $heroLayout = 'centered';
            }

            $homeStyle = (string) $request->request->get('homeProjectsStyle', 'scrollytelling');
            if (!in_array($homeStyle, ['scrollytelling', 'grid'], true)) {
                $validationErrors[] = 'Le style d’affichage « À la carte » n’est pas valide.';
                $homeStyle = 'scrollytelling';
            }

            $currentAppearance = $this->contentProvider->getAppearance();
            $currentCustom = is_array($currentAppearance['customPalette'] ?? null)
                ? $currentAppearance['customPalette']
                : ThemePaletteService::DEFAULT_CUSTOM_PALETTE;

            $nextCustom = $currentCustom;
            foreach (['bg' => 'Fond de page', 'primary' => 'Couleur principale', 'text' => 'Couleur du texte', 'secondary' => 'Couleur secondaire'] as $key => $label) {
                $rawHex = trim((string) $request->request->get('custom_' . $key, $currentCustom[$key] ?? ThemePaletteService::DEFAULT_CUSTOM_PALETTE[$key]));
                if (!ThemePaletteService::isValidHex($rawHex)) {
                    $validationErrors[] = sprintf('Code couleur invalide pour « %s » (format attendu : #RRGGBB).', $label);
                } else {
                    $nextCustom[$key] = strtoupper($rawHex);
                }
            }

            $rawSurface = trim((string) $request->request->get('custom_surface', ''));
            if ($rawSurface !== '') {
                if (!ThemePaletteService::isValidHex($rawSurface)) {
                    $validationErrors[] = 'Code couleur invalide pour « Fond des cartes » (format attendu : #RRGGBB).';
                } else {
                    $nextCustom['surface'] = strtoupper($rawSurface);
                }
            } else {
                $nextCustom['surface'] = '';
            }

            $seo = [];
            foreach (array_keys(self::SEO_PAGES) as $pageKey) {
                $seo[$pageKey] = [
                    'title' => mb_substr(trim((string) $request->request->get('seo_title_' . $pageKey, '')), 0, 140),
                    'description' => mb_substr(trim((string) $request->request->get('seo_desc_' . $pageKey, '')), 0, 260),
                ];
            }

            $payload = [
                'theme' => $theme,
                'paletteMode' => $paletteMode,
                'radiusStyle' => $radiusStyle,
                'customPalette' => $nextCustom,
                'accent' => $accent,
                'typographyPreset' => $typographyPreset,
                'fontScale' => $fontScale,
                'buttonStyle' => $buttonStyle,
                'cardStyle' => $cardStyle,
                'spacingScale' => $spacingScale,
                'motionLevel' => $motionLevel,
                'heroLayout' => $heroLayout,
                'stickyHeader' => $request->request->getBoolean('stickyHeader'),
                'homeProjectsStyle' => $homeStyle,
                'showSkillsSection' => $request->request->getBoolean('showSkillsSection'),
                'showNextStepsSection' => $request->request->getBoolean('showNextStepsSection'),
                'seo' => $seo,
            ];

            if ($validationErrors !== []) {
                foreach ($validationErrors as $err) {
                    $this->addFlash('error', $err);
                }

                return $this->render('admin/appearance/index.html.twig', [
                    'appearance' => $payload,
                    'seoPages' => self::SEO_PAGES,
                    'seoDefaults' => self::SEO_DEFAULTS,
                    'themePresets' => ThemePaletteService::PRESETS,
                    'defaultCustomPalette' => ThemePaletteService::DEFAULT_CUSTOM_PALETTE,
                    'initialDirty' => true,
                ], new Response('', Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->contentProvider->save(SiteContentProvider::KEY_APPEARANCE, $payload);

            $this->addFlash('success', 'Les réglages d’apparence et de référencement ont bien été enregistrés.');

            return $this->redirectToRoute('app_admin_appearance');
        }

        return $this->render('admin/appearance/index.html.twig', [
            'appearance' => $this->contentProvider->getAppearance(),
            'seoPages' => self::SEO_PAGES,
            'seoDefaults' => self::SEO_DEFAULTS,
            'themePresets' => ThemePaletteService::PRESETS,
            'defaultCustomPalette' => ThemePaletteService::DEFAULT_CUSTOM_PALETTE,
        ]);
    }

    #[Route('/reinitialiser', name: 'app_admin_appearance_reset', methods: ['POST'])]
    public function reset(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('appearance_reset', (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->contentProvider->resetAppearance();
        $this->addFlash('success', 'La charte d’origine (Maison Bordeaux et Crème) a été restaurée.');

        return $this->redirectToRoute('app_admin_appearance');
    }
}
