<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\DashboardHealthService;
use App\Service\SiteContentEditorService;
use App\Service\SiteContentProvider;
use App\Twig\MediaExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DashboardHealthServiceTest extends KernelTestCase
{
    public function testBuildReturnsEightChecksAndSingleScanMetrics(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        /** @var DashboardHealthService $service */
        $service = $container->get(DashboardHealthService::class);
        /** @var SiteContentProvider $provider */
        $provider = $container->get(SiteContentProvider::class);

        $result = $service->build([], 1, 0, 0, 0, $provider->getAppearance());

        self::assertSame(8, $result['healthTotal']);
        self::assertCount(8, $result['healthChecks']);
        self::assertArrayHasKey('cvExists', $result);
        self::assertArrayHasKey('mediaTotal', $result);
        self::assertArrayHasKey('mediaUsed', $result);
        self::assertGreaterThanOrEqual(0, $result['mediaTotal']);
        self::assertLessThanOrEqual($result['mediaTotal'], $result['mediaUsed']);
        self::assertSame($result['healthScore'], count(array_filter(
            $result['healthChecks'],
            static fn (array $check): bool => $check['status'] === 'ok'
        )));
    }

    public function testMediaExtensionImplementsResetAndClearsCache(): void
    {
        self::bootKernel();
        /** @var MediaExtension $ext */
        $ext = static::getContainer()->get(MediaExtension::class);

        self::assertInstanceOf(\Symfony\Contracts\Service\ResetInterface::class, $ext);
        $dims = $ext->getDimensions('images/gastronomie/menu-editorial.jpg');
        self::assertIsArray($dims);
        $ext->reset();
        self::assertSame($dims, $ext->getDimensions('images/gastronomie/menu-editorial.jpg'));
    }

    public function testSanitizeReturnUrlAllowsWhitelistedPublicAndAdminRoutesOnly(): void
    {
        self::assertSame('/admin/editeur/accueil', SiteContentEditorService::sanitizeReturnUrl('/admin/editeur/accueil'));
        self::assertSame('/', SiteContentEditorService::sanitizeReturnUrl('/'));
        self::assertSame('/a-la-carte', SiteContentEditorService::sanitizeReturnUrl('/a-la-carte'));
        self::assertSame('/a-la-carte/couverture-comme-la-nonna', SiteContentEditorService::sanitizeReturnUrl('/a-la-carte/couverture-comme-la-nonna'));
        self::assertSame('/la-reservation?source=edit', SiteContentEditorService::sanitizeReturnUrl('/la-reservation?source=edit'));

        self::assertNull(SiteContentEditorService::sanitizeReturnUrl('https://evil.example'));
        self::assertNull(SiteContentEditorService::sanitizeReturnUrl('//evil.example/a-la-carte'));
        self::assertNull(SiteContentEditorService::sanitizeReturnUrl('/inconnu'));
        self::assertNull(SiteContentEditorService::sanitizeReturnUrl("/a-la-carte\r\nLocation: https://evil.example"));
    }
}
