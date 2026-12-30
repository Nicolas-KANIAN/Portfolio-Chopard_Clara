<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\ThemePaletteService;
use PHPUnit\Framework\TestCase;

final class ThemePaletteServiceTest extends TestCase
{
    public function testIsValidHexRejectsCssInjections(): void
    {
        self::assertTrue(ThemePaletteService::isValidHex('#7A1C1C'));
        self::assertTrue(ThemePaletteService::isValidHex('#f2ece4'));
        self::assertFalse(ThemePaletteService::isValidHex(null));
        self::assertFalse(ThemePaletteService::isValidHex(''));
        self::assertFalse(ThemePaletteService::isValidHex('#fff'));
        self::assertFalse(ThemePaletteService::isValidHex('7A1C1C'));
        self::assertFalse(ThemePaletteService::isValidHex('#FFFFFF; } body { background: red;'));
        self::assertFalse(ThemePaletteService::isValidHex('rgb(0,0,0)'));
    }

    public function testContrastRatioAndPickContrastText(): void
    {
        $service = new ThemePaletteService();
        self::assertEqualsWithDelta(21.0, $service->contrastRatio('#FFFFFF', '#000000'), 0.05);
        self::assertEqualsWithDelta(1.0, $service->contrastRatio('#7A1C1C', '#7A1C1C'), 0.01);
        self::assertSame('#FFFFFF', $service->pickContrastText('#7A1C1C'));
        self::assertSame('#1F1915', $service->pickContrastText('#F4EFE8'));
    }

    public function testBuildCssVariablesAndRenderCustomCss(): void
    {
        $service = new ThemePaletteService();

        // Preset doux par défaut -> aucune surcharge
        $presetCss = $service->renderCustomCss(['theme' => 'bordeaux', 'radiusStyle' => 'soft']);
        self::assertStringNotContainsString('--color-wine', $presetCss);

        // Palette sur mesure + arrondis carrés
        $custom = [
            'theme' => 'custom',
            'paletteMode' => 'custom',
            'radiusStyle' => 'square',
            'customPalette' => [
                'bg' => '#F7F3EC',
                'primary' => '#6E1F2A',
                'text' => '#231A16',
                'secondary' => '#B8935A',
                'surface' => '',
            ],
        ];
        $vars = $service->buildCssVariables($custom);
        self::assertSame('#F7F3EC', $vars['--color-sand']);
        self::assertSame('#6E1F2A', $vars['--color-wine']);
        self::assertSame('#FFFFFF', $vars['--color-on-primary']);
        self::assertSame('2px', $vars['--radius-sm']);

        $css = $service->renderCustomCss($custom);
        self::assertStringContainsString('body.theme-custom {', $css);
        self::assertStringContainsString(':root {', $css);
        self::assertStringContainsString('--color-sand: #F7F3EC;', $css);
        self::assertStringContainsString('--color-wine: #6E1F2A;', $css);
        self::assertStringContainsString('--radius-md: 4px;', $css);
    }

    public function testVersionHashChangesWhenPaletteChanges(): void
    {
        $service = new ThemePaletteService();
        $h1 = $service->getVersionHash(['theme' => 'bordeaux', 'radiusStyle' => 'soft']);
        $h2 = $service->getVersionHash(['theme' => 'custom', 'paletteMode' => 'custom', 'radiusStyle' => 'rounded', 'customPalette' => ['bg' => '#FFFFFF']]);
        self::assertNotSame($h1, $h2);
        self::assertSame(10, strlen($h1));
    }
}
