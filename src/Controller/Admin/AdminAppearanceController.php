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

            $theme = (string) $request->request->get('theme', 'bordeaux');
            if (!in_array($theme, ['bordeaux', 'terracotta', 'sauge', 'custom'], true)) {
                $theme = 'bordeaux';
            }
            $paletteMode = $theme === 'custom' ? 'custom' : 'preset';

            $radiusStyle = (string) $request->request->get('radiusStyle', 'soft');
            if (!in_array($radiusStyle, ['soft', 'square', 'rounded'], true)) {
                $radiusStyle = 'soft';
            }

            $accent = (string) $request->request->get('accent', 'default');
            if (!in_array($accent, ['default', 'wine', 'terracotta', 'sage', 'navy', 'espresso'], true)) {
                $accent = 'default';
            }

            $homeStyle = (string) $request->request->get('homeProjectsStyle', 'scrollytelling');
            if (!in_array($homeStyle, ['scrollytelling', 'grid'], true)) {
                $homeStyle = 'scrollytelling';
            }

            $currentAppearance = $this->contentProvider->getAppearance();
            $currentCustom = is_array($currentAppearance['customPalette'] ?? null)
                ? $currentAppearance['customPalette']
                : ThemePaletteService::DEFAULT_CUSTOM_PALETTE;

            $colorErrors = [];
            $nextCustom = $currentCustom;
            foreach (['bg' => 'Fond de page', 'primary' => 'Couleur principale', 'text' => 'Couleur du texte', 'secondary' => 'Couleur secondaire'] as $key => $label) {
                $rawHex = trim((string) $request->request->get('custom_' . $key, $currentCustom[$key] ?? ThemePaletteService::DEFAULT_CUSTOM_PALETTE[$key]));
                if (!ThemePaletteService::isValidHex($rawHex)) {
                    $colorErrors[] = sprintf('Code couleur invalide pour « %s » (format attendu : #RRGGBB).', $label);
                } else {
                    $nextCustom[$key] = strtoupper($rawHex);
                }
            }

            $rawSurface = trim((string) $request->request->get('custom_surface', ''));
            if ($rawSurface !== '') {
                if (!ThemePaletteService::isValidHex($rawSurface)) {
                    $colorErrors[] = 'Code couleur invalide pour « Fond des cartes » (format attendu : #RRGGBB).';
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

            if ($colorErrors !== []) {
                foreach ($colorErrors as $err) {
                    $this->addFlash('error', $err);
                }

                return $this->render('admin/appearance/index.html.twig', [
                    'appearance' => [
                        'theme' => $theme,
                        'paletteMode' => $paletteMode,
                        'radiusStyle' => $radiusStyle,
                        'customPalette' => $nextCustom,
                        'accent' => $accent,
                        'homeProjectsStyle' => $homeStyle,
                        'showSkillsSection' => $request->request->getBoolean('showSkillsSection'),
                        'showNextStepsSection' => $request->request->getBoolean('showNextStepsSection'),
                        'seo' => $seo,
                    ],
                    'seoPages' => self::SEO_PAGES,
                    'seoDefaults' => self::SEO_DEFAULTS,
                    'themePresets' => ThemePaletteService::PRESETS,
                    'defaultCustomPalette' => ThemePaletteService::DEFAULT_CUSTOM_PALETTE,
                ], new Response('', Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->contentProvider->save(SiteContentProvider::KEY_APPEARANCE, [
                'theme' => $theme,
                'paletteMode' => $paletteMode,
                'radiusStyle' => $radiusStyle,
                'customPalette' => $nextCustom,
                'accent' => $accent,
                'homeProjectsStyle' => $homeStyle,
                'showSkillsSection' => $request->request->getBoolean('showSkillsSection'),
                'showNextStepsSection' => $request->request->getBoolean('showNextStepsSection'),
                'seo' => $seo,
            ]);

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
