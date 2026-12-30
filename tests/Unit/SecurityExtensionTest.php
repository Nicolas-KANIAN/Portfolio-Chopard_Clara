<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Twig\SecurityExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SecurityExtensionTest extends KernelTestCase
{
    public function testRegistersExpectedFunctionsAndFilters(): void
    {
        self::bootKernel();

        /** @var SecurityExtension $ext */
        $ext = self::getContainer()->get(SecurityExtension::class);

        $fnNames = array_map(static fn ($f): string => $f->getName(), $ext->getFunctions());
        foreach (['protected_contact', 'site_contact_info', 'site_alternance_status', 'site_appearance', 'theme_palette_version'] as $expected) {
            self::assertContains($expected, $fnNames);
        }

        $filterNames = array_map(static fn ($f): string => $f->getName(), $ext->getFilters());
        self::assertContains('meta_truncate', $filterNames);

        $version = $ext->getThemePaletteVersion();
        self::assertNotSame('', $version);
    }

    public function testTruncateMetaDescriptionNormalizesAndRespectsWordBoundary(): void
    {
        self::bootKernel();

        /** @var SecurityExtension $ext */
        $ext = self::getContainer()->get(SecurityExtension::class);

        self::assertSame('', $ext->truncateMetaDescription(null));
        self::assertSame('', $ext->truncateMetaDescription("   \n\t  "));
        self::assertSame('Texte court propre.', $ext->truncateMetaDescription("  Texte   court\npropre.  ", 50));

        $long = 'Portfolio de Clara Chopard, étudiante en BUT Information-Communication à Besançon, direction artistique et communication culinaire pour des maisons exigeantes.';
        $truncated = $ext->truncateMetaDescription($long, 80);

        self::assertLessThanOrEqual(80, mb_strlen($truncated));
        self::assertStringEndsWith('…', $truncated);
        self::assertStringNotContainsString(',…', $truncated);
        self::assertStringNotContainsString(' …', $truncated);
    }

    public function testExtractIsoYearReturnsFirstFourDigitYear(): void
    {
        self::bootKernel();

        /** @var SecurityExtension $ext */
        $ext = self::getContainer()->get(SecurityExtension::class);

        self::assertSame('', $ext->extractIsoYear(null));
        self::assertSame('', $ext->extractIsoYear('En cours'));
        self::assertSame('2026', $ext->extractIsoYear('2026'));
        self::assertSame('2025', $ext->extractIsoYear('2025-2026'));
        self::assertSame('2027', $ext->extractIsoYear('Projet prévu en 2027'));
        self::assertArrayHasKey('projects', $ext->getSeoDefaults());
    }
}
