<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\SiteContentEditorService;
use App\Service\SiteContentProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SiteContentEditorServiceTest extends KernelTestCase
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
        self::bootKernel();
        $container = self::getContainer();

        /** @var SiteContentProvider $provider */
        $provider = $container->get(SiteContentProvider::class);
        /** @var SiteContentEditorService $service */
        $service = $container->get(SiteContentEditorService::class);
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        try {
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
                $provider->getContactInfo()['linkedinUrl']
            );

            // Blocs de la page Le parcours (préchargement explicite avant save sans flush)
            $provider->getPageBlocks(SiteContentProvider::KEY_JOURNEY_BLOCKS);
            $okBlocks = $service->saveSection('journey_blocks', [
                'contentBlocksJson' => json_encode([
                    ['type' => 'text', 'heading' => 'Test', 'body' => 'Contenu'],
                    ['type' => 'invalid_block'],
                ], \JSON_THROW_ON_ERROR),
            ]);
            self::assertTrue($okBlocks['ok']);
            self::assertCount(1, $provider->getPageBlocks(SiteContentProvider::KEY_JOURNEY_BLOCKS));
        } finally {
            $em->clear();
            $provider->reset();
        }
    }
}
