<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Calcule les nuances CSS dérivées et les ratios de contraste WCAG 2.1
 * pour le créateur de palette sur mesure (100 % compatible CSP style-src 'self').
 */
final class ThemePaletteService
{
    public const HEX_PATTERN = '/^#[0-9A-Fa-f]{6}$/';

    public const PRESETS = [
        'bordeaux' => [
            'label' => 'Maison Bordeaux et Crème',
            'bg' => '#E6DAD0',
            'primary' => '#7A1C1C',
            'text' => '#362E25',
            'secondary' => '#C9A96E',
            'surface' => '#FAF7F4',
        ],
        'terracotta' => [
            'label' => 'Terracotta et Lin',
            'bg' => '#EADFD3',
            'primary' => '#9B432F',
            'text' => '#3A3028',
            'secondary' => '#C7A36B',
            'surface' => '#FCF9F5',
        ],
        'sauge' => [
            'label' => 'Sauge et Ivoire',
            'bg' => '#E3E7DF',
            'primary' => '#3B5B4A',
            'text' => '#2D332D',
            'secondary' => '#B99D6B',
            'surface' => '#F9FBF8',
        ],
        'encre' => [
            'label' => 'Encre & Parchemin',
            'bg' => '#ECE9E2',
            'primary' => '#1F3552',
            'text' => '#222730',
            'secondary' => '#B8955A',
            'surface' => '#F9F8F4',
        ],
        'prune' => [
            'label' => 'Prune & Lin',
            'bg' => '#EDE6E8',
            'primary' => '#5E2842',
            'text' => '#2E2429',
            'secondary' => '#B68A62',
            'surface' => '#FAF7F8',
        ],
    ];

    public const ALLOWED_THEMES = ['bordeaux', 'terracotta', 'sauge', 'encre', 'prune', 'custom'];
    public const ALLOWED_ACCENTS = ['default', 'wine', 'terracotta', 'sage', 'navy', 'espresso', 'plum'];
    public const ALLOWED_RADIUS_STYLES = ['soft', 'square', 'rounded'];
    public const ALLOWED_BUTTON_STYLES = ['solid', 'outline', 'pill'];
    public const ALLOWED_CARD_STYLES = ['bordered', 'shadow', 'minimal'];
    public const ALLOWED_SPACING_SCALES = ['compact', 'balanced', 'airy'];
    public const ALLOWED_MOTION_LEVELS = ['fluid', 'subtle', 'static'];
    public const ALLOWED_HERO_LAYOUTS = ['centered', 'editorial-left'];

    public const TYPOGRAPHY_PRESETS = [
        'editorial' => [],
        'gallery' => [
            '--font-serif' => "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
            '--font-script' => "'Cormorant Garamond', Georgia, 'Times New Roman', serif",
        ],
        'literary' => [
            '--font-sans' => "'Cormorant Garamond', Georgia, 'Times New Roman', serif",
        ],
    ];

    public const FONT_SCALES = [
        'compact' => '15px',
        'balanced' => '16px',
        'comfortable' => '17px',
    ];

    public const DEFAULT_CUSTOM_PALETTE = [
        'bg' => '#F2ECE4',
        'primary' => '#6E1F2A',
        'text' => '#2A211C',
        'secondary' => '#B8935A',
        'surface' => '',
    ];

    public const RADIUS_STYLES = [
        'soft' => [
            '--radius-sm' => '6px',
            '--radius-md' => '12px',
            '--radius-lg' => '18px',
            '--radius-pill' => '999px',
        ],
        'square' => [
            '--radius-sm' => '2px',
            '--radius-md' => '4px',
            '--radius-lg' => '6px',
            '--radius-pill' => '4px',
        ],
        'rounded' => [
            '--radius-sm' => '10px',
            '--radius-md' => '18px',
            '--radius-lg' => '26px',
            '--radius-pill' => '999px',
        ],
    ];

    public static function isValidHex(?string $hex): bool
    {
        if ($hex === null) {
            return false;
        }

        return preg_match(self::HEX_PATTERN, trim($hex)) === 1;
    }

    public static function normalizeHex(string $hex, string $fallback): string
    {
        $clean = strtoupper(trim($hex));

        return self::isValidHex($clean) ? $clean : strtoupper($fallback);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public function hexToRgb(string $hex): array
    {
        $norm = self::normalizeHex($hex, '#000000');

        return [
            (int) hexdec(substr($norm, 1, 2)),
            (int) hexdec(substr($norm, 3, 2)),
            (int) hexdec(substr($norm, 5, 2)),
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private function rgbToHex(array $rgb): string
    {
        $clamp = static fn (int $v): int => max(0, min(255, $v));

        return sprintf('#%02X%02X%02X', $clamp($rgb[0]), $clamp($rgb[1]), $clamp($rgb[2]));
    }

    public function mixHex(string $hexA, string $hexB, float $ratioB): string
    {
        $t = max(0.0, min(1.0, $ratioB));
        [$r1, $g1, $b1] = $this->hexToRgb($hexA);
        [$r2, $g2, $b2] = $this->hexToRgb($hexB);

        return $this->rgbToHex([
            (int) round($r1 + ($r2 - $r1) * $t),
            (int) round($g1 + ($g2 - $g1) * $t),
            (int) round($b1 + ($b2 - $b1) * $t),
        ]);
    }

    public function darkenHex(string $hex, float $amount): string
    {
        return $this->mixHex($hex, '#000000', $amount);
    }

    public function relativeLuminance(string $hex): float
    {
        [$r, $g, $b] = $this->hexToRgb($hex);
        $chan = static function (int $c): float {
            $s = $c / 255.0;

            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $chan($r) + 0.7152 * $chan($g) + 0.0722 * $chan($b);
    }

    public function contrastRatio(string $hexA, string $hexB): float
    {
        $l1 = $this->relativeLuminance($hexA);
        $l2 = $this->relativeLuminance($hexB);
        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    public function pickContrastText(string $bgHex): string
    {
        $whiteRatio = $this->contrastRatio($bgHex, '#FFFFFF');
        $darkRatio = $this->contrastRatio($bgHex, '#1F1915');

        return $whiteRatio >= $darkRatio ? '#FFFFFF' : '#1F1915';
    }

    /**
     * @param array<string, mixed> $appearance
     *
     * @return array<string, string>
     */
    public function buildCssVariables(array $appearance): array
    {
        $vars = [];
        $theme = (string) ($appearance['theme'] ?? 'bordeaux');
        $paletteMode = (string) ($appearance['paletteMode'] ?? ($theme === 'custom' ? 'custom' : 'preset'));

        if ($theme === 'custom' || $paletteMode === 'custom') {
            $raw = is_array($appearance['customPalette'] ?? null) ? $appearance['customPalette'] : [];
            $bg = self::normalizeHex((string) ($raw['bg'] ?? ''), self::DEFAULT_CUSTOM_PALETTE['bg']);
            $primary = self::normalizeHex((string) ($raw['primary'] ?? ''), self::DEFAULT_CUSTOM_PALETTE['primary']);
            $text = self::normalizeHex((string) ($raw['text'] ?? ''), self::DEFAULT_CUSTOM_PALETTE['text']);
            $secondary = self::normalizeHex((string) ($raw['secondary'] ?? ''), self::DEFAULT_CUSTOM_PALETTE['secondary']);
            $rawSurface = trim((string) ($raw['surface'] ?? ''));
            $surface = self::isValidHex($rawSurface) ? strtoupper($rawSurface) : $this->mixHex($bg, '#FFFFFF', 0.72);

            [$pr, $pg, $pb] = $this->hexToRgb($primary);
            [$tr, $tg, $tb] = $this->hexToRgb($text);
            [$sr, $sg, $sb] = $this->hexToRgb($secondary);

            $terra = $this->mixHex($primary, $secondary, 0.38);
            [$trr, $trg, $trb] = $this->hexToRgb($terra);

            $vars = [
                '--color-sand' => $bg,
                '--color-sand-light' => $this->mixHex($bg, '#FFFFFF', 0.36),
                '--color-sand-dark' => $this->darkenHex($bg, 0.08),
                '--color-surface' => $surface,
                '--color-wine' => $primary,
                '--color-wine-dark' => $this->darkenHex($primary, 0.22),
                '--color-wine-soft' => sprintf('rgba(%d, %d, %d, 0.09)', $pr, $pg, $pb),
                '--color-on-primary' => $this->pickContrastText($primary),
                '--color-olive' => $text,
                '--color-olive-soft' => $this->mixHex($text, $bg, 0.20),
                '--color-olive-muted' => $this->mixHex($text, $bg, 0.36),
                '--color-border' => sprintf('rgba(%d, %d, %d, 0.14)', $tr, $tg, $tb),
                '--color-terra' => $terra,
                '--color-terra-text' => $this->darkenHex($terra, 0.18),
                '--color-terra-soft' => sprintf('rgba(%d, %d, %d, 0.14)', $trr, $trg, $trb),
                '--color-gold' => $secondary,
                '--color-gold-light' => sprintf('rgba(%d, %d, %d, 0.45)', $sr, $sg, $sb),
                '--color-accent-card' => $this->mixHex($surface, $secondary, 0.08),
                '--color-upcoming-bg' => $this->mixHex($surface, $secondary, 0.18),
                '--color-upcoming-text' => $this->darkenHex($this->mixHex($primary, $secondary, 0.42), 0.22),
            ];
        }

        $radiusStyle = (string) ($appearance['radiusStyle'] ?? 'soft');
        if ($radiusStyle !== 'soft' && isset(self::RADIUS_STYLES[$radiusStyle])) {
            $vars = array_merge($vars, self::RADIUS_STYLES[$radiusStyle]);
        }

        return $vars;
    }

    /**
     * @param array<string, mixed> $appearance
     */
    public function renderCustomCss(array $appearance): string
    {
        $vars = $this->buildCssVariables($appearance);
        if ($vars === []) {
            return "/* Portfolio theme: preset actif */\n";
        }

        $colorLines = [];
        $rootLines = [];
        $bodyLines = [];

        foreach ($vars as $name => $value) {
            if (!preg_match('/^--[a-z0-9-]+$/', $name)) {
                continue;
            }
            if (!preg_match('/^(#[0-9A-Fa-f]{6}|rgba\(\d{1,3},\s*\d{1,3},\s*\d{1,3},\s*0?\.\d+\)|\d+px)$/', $value)) {
                continue;
            }
            $line = sprintf('    %s: %s;', $name, $value);
            if (str_starts_with($name, '--radius-')) {
                $rootLines[] = $line;
            } else {
                $colorLines[] = $line;
            }
        }

        $typographyPreset = (string) ($appearance['typographyPreset'] ?? 'editorial');
        if ($typographyPreset !== 'editorial' && isset(self::TYPOGRAPHY_PRESETS[$typographyPreset])) {
            foreach (self::TYPOGRAPHY_PRESETS[$typographyPreset] as $fontVar => $fontStack) {
                $rootLines[] = sprintf('    %s: %s;', $fontVar, $fontStack);
            }
        }

        $motionLevel = (string) ($appearance['motionLevel'] ?? 'fluid');
        if ($motionLevel === 'subtle') {
            $rootLines[] = '    --transition-fast: 140ms var(--ease);';
            $rootLines[] = '    --transition-base: 200ms var(--ease);';
        }

        $fontScale = (string) ($appearance['fontScale'] ?? 'balanced');
        if ($fontScale !== 'balanced' && isset(self::FONT_SCALES[$fontScale])) {
            $bodyLines[] = sprintf('    font-size: %s;', self::FONT_SCALES[$fontScale]);
        }

        if ($colorLines === [] && $rootLines === [] && $bodyLines === []) {
            return "/* Portfolio theme: aucune variable active */\n";
        }

        $chunks = [];
        if ($colorLines !== []) {
            $chunks[] = "body.theme-custom {\n" . implode("\n", $colorLines) . "\n}";
        }
        if ($rootLines !== []) {
            $chunks[] = ":root {\n" . implode("\n", $rootLines) . "\n}";
        }
        if ($bodyLines !== []) {
            $chunks[] = "body {\n" . implode("\n", $bodyLines) . "\n}";
        }

        return implode("\n", $chunks) . "\n";
    }

    /**
     * @param array<string, mixed> $appearance
     */
    public function getVersionHash(array $appearance): string
    {
        $payload = json_encode([
            'theme' => $appearance['theme'] ?? 'bordeaux',
            'accent' => $appearance['accent'] ?? 'default',
            'paletteMode' => $appearance['paletteMode'] ?? 'preset',
            'radiusStyle' => $appearance['radiusStyle'] ?? 'soft',
            'typographyPreset' => $appearance['typographyPreset'] ?? 'editorial',
            'fontScale' => $appearance['fontScale'] ?? 'balanced',
            'buttonStyle' => $appearance['buttonStyle'] ?? 'solid',
            'cardStyle' => $appearance['cardStyle'] ?? 'bordered',
            'spacingScale' => $appearance['spacingScale'] ?? 'balanced',
            'motionLevel' => $appearance['motionLevel'] ?? 'fluid',
            'heroLayout' => $appearance['heroLayout'] ?? 'centered',
            'stickyHeader' => (bool) ($appearance['stickyHeader'] ?? true),
            'customPalette' => $appearance['customPalette'] ?? [],
        ]);

        return substr(hash('sha256', (string) $payload), 0, 10);
    }
}
