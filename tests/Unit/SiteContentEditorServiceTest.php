<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Data\PortfolioCatalog;
use App\Entity\SiteContent;
use App\Repository\JourneyEntryRepository;
use App\Repository\SiteContentRepository;
use App\Service\ContentBlockSanitizer;
use App\Service\SiteContentEditorService;
use App\Service\SiteContentProvider;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class SiteContentEditorServiceTest extends TestCase
{
    public function testSanitizeAdminReturnUrl(): void
    {
        self::assertSame('/admin', SiteContentEditorService::sanitizeAdminReturnUrl('/admin'));
        self::assertSame('/admin/editeur/accueil', SiteContentEditorService::sanitizeAdminReturnUrl('/admin/editeur/accueil'));
        self::assertSame('/admin?foo=1', SiteContentEditorService::sanitizeAdminReturnUrl('/admin?foo=1'));

        self::assertNull(SiteContentEditorService::sanitizeAdminReturnUrl(''));
        self::assertNull(SiteContentEditorService::sanitizeAdminReturnUrl('https://evil.example'));
        self::assertNull(SiteContentEditorService::sanitizeAdminReturnUrl('//evil.example/admin'));
        self::assertNull(SiteContentEditorService::sanitizeAdminReturnUrl('/adminfoo'));
        self::assertNull(SiteContentEditorService::sanitizeAdminReturnUrl("/admin\r\nLocation: https://evil.example"));
        self::assertNull(SiteContentEditorService::sanitizeAdminReturnUrl('/admin\\evil'));
    }

    public function testToBool(): void
    {
        self::assertTrue(SiteContentEditorService::toBool(true));
        self::assertTrue(SiteContentEditorService::toBool(1));
        self::assertTrue(SiteContentEditorService::toBool('1'));
        self::assertTrue(SiteContentEditorService::toBool('on'));
        self::assertTrue(SiteContentEditorService::toBool('yes'));
        self::assertTrue(SiteContentEditorService::toBool('TRUE'));

        self::assertFalse(SiteContentEditorService::toBool(false));
        self::assertFalse(SiteContentEditorService::toBool(0));
        self::assertFalse(SiteContentEditorService::toBool('0'));
        self::assertFalse(SiteContentEditorService::toBool(''));
        self::assertFalse(SiteContentEditorService::toBool('no'));
    }

    public function testSaveSectionsValidationAndLinkedInPrefixing(): void
    {
        /** @var array<string, SiteContent> $persisted */
        $persisted = [];

        $contentRepo = $this->createStub(SiteContentRepository::class);
        $contentRepo->method('findAll')->willReturn([]);
        $contentRepo->method('findOneByKey')->willReturnCallback(
            static function (string $key) use (&$persisted): ?SiteContent {
                return $persisted[$key] ?? null;
            }
        );

        $journeyRepo = $this->createStub(JourneyEntryRepository::class);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(
            static function (object $entity) use (&$persisted): void {
                if ($entity instanceof SiteContent) {
                    $persisted[$entity->getContentKey()] = $entity;
                }
            }
        );

        $provider = new SiteContentProvider(
            new PortfolioCatalog(),
            $contentRepo,
            $journeyRepo,
            $em,
            'test@example.com',
            '06 00 00 00 00',
            'https://www.linkedin.com/in/clara-chopard',
        );
        $service = new SiteContentEditorService($provider, new ContentBlockSanitizer());

        // Section inconnue
        $unknown = $service->saveSection('inconnue', []);
        self::assertFalse($unknown['ok']);

        // E-mail invalide
        $badEmail = $service->saveSection('reservation_contact', ['contact_email' => 'pas-un-email']);
        self::assertFalse($badEmail['ok']);

        // LinkedIn sans https:// préfixé automatiquement
        $okContact = $service->saveSection('reservation_contact', [
            'contact_email' => 'clara@example.com',
            'linkedin_url' => 'www.linkedin.com/in/clara-chopard',
        ]);
        self::assertTrue($okContact['ok']);
        self::assertSame(
            'https://www.linkedin.com/in/clara-chopard',
            $persisted[SiteContentProvider::KEY_CONTACT_INFO]->getPayload()['linkedinUrl']
        );

        // Blocs de la page Le parcours
        $okBlocks = $service->saveSection('journey_blocks', [
            'contentBlocksJson' => json_encode([
                ['type' => 'text', 'heading' => 'Test', 'body' => 'Contenu'],
                ['type' => 'invalid_block'],
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::assertTrue($okBlocks['ok']);
        self::assertCount(1, $persisted[SiteContentProvider::KEY_JOURNEY_BLOCKS]->getPayload()['blocks']);
    }
}
