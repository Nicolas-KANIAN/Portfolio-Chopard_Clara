<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\SiteContent;
use App\Repository\SiteContentRepository;
use App\Service\SiteContentProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SiteContentProviderTest extends KernelTestCase
{
    public function testDefaultsAndAccessorsReturnExpectedStructures(): void
    {
        self::bootKernel();

        /** @var SiteContentProvider $provider */
        $provider = self::getContainer()->get(SiteContentProvider::class);
        $provider->reset();

        $defaults = $provider->getDefaults();
        self::assertArrayHasKey(SiteContentProvider::KEY_HOME_HERO, $defaults);
        self::assertArrayHasKey(SiteContentProvider::KEY_HOME_BIO, $defaults);
        self::assertArrayHasKey(SiteContentProvider::KEY_STATUS_ALTERNANCE, $defaults);
        self::assertArrayHasKey(SiteContentProvider::KEY_APPEARANCE, $defaults);

        $hero = $provider->getHomeHero();
        self::assertNotEmpty($hero['title'] ?? '');

        $bio = $provider->getHomeBio();
        self::assertNotEmpty($bio['images'] ?? []);

        $status = $provider->getAlternanceStatus();
        self::assertArrayHasKey('shortLabel', $status);

        self::assertSame([], $provider->get('cle.inexistante.test'));
    }

    public function testSaveResetAndCleanupPersistPayload(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        /** @var SiteContentProvider $provider */
        $provider = $container->get(SiteContentProvider::class);
        /** @var SiteContentRepository $repo */
        $repo = $container->get(SiteContentRepository::class);
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $testKey = 'test.lot2.unit.' . bin2hex(random_bytes(3));
        $payload = ['headline' => 'Titre de test', 'active' => true];

        try {
            $provider->save($testKey, $payload);
            $provider->reset();

            $loaded = $provider->get($testKey);
            self::assertSame($payload, $loaded);

            $updated = ['headline' => 'Titre modifié', 'active' => false];
            $provider->save($testKey, $updated);
            $provider->reset();

            self::assertSame($updated, $provider->get($testKey));
        } finally {
            $existing = $repo->findOneByKey($testKey);
            if ($existing instanceof SiteContent) {
                $em->remove($existing);
                $em->flush();
            }
            $provider->reset();
        }
    }
}
