<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;

/**
 * Valide et normalise les réglages du studio Apparence & SEO envoyés depuis /admin/apparence.
 */
final class AppearanceSettingsService
{
    public const SEO_PAGES = [
        'home' => 'Accueil (L’amuse-bouche)',
        'about' => 'En cuisine (À propos)',
        'projects' => 'À la carte (Projets)',
        'journey' => 'Le parcours',
        'contact' => 'La réservation (Contact)',
    ];

    public function __construct(
        private readonly SiteContentProvider $contentProvider,
    ) {
    }

    /**
     * @return array{payload: array<string, mixed>, errors: list<string>}
     */
    public function processRequest(Request $request): array
    {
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
        if ($theme === 'custom') {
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

        return [
            'payload' => $payload,
            'errors' => $validationErrors,
        ];
    }
}
