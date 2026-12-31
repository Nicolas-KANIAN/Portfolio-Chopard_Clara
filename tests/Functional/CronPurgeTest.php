<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ContactMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CronPurgeTest extends WebTestCase
{
    private const TEST_SECRET = 'test_cron_secret_portfolio_clara_2026_abcdefghijklmnopqrstuvwxyz';

    public function testUnauthorizedRequestsAreRejectedWith403WithoutDeletingMessages(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.9.0.10']);
        $oldId = $this->persistMessageWithAge('-14 months', 'Ancien sans auth');

        try {
            // Sans authentification
            $client->request('GET', '/cron/contact-purge');
            self::assertResponseStatusCodeSame(403);
            $resp = $client->getResponse();
            self::assertSame('forbidden', json_decode((string) $resp->getContent(), true, 512, JSON_THROW_ON_ERROR)['status']);
            self::assertStringContainsString('no-store', (string) $resp->headers->get('Cache-Control'));
            self::assertSame('noindex, nofollow', $resp->headers->get('X-Robots-Tag'));
            self::assertNull($resp->headers->get('Set-Cookie'), 'Aucune session PHP ne doit être ouverte sur /cron/.');

            // Mauvais mot de passe Basic Auth
            $client->request('GET', '/cron/contact-purge', [], [], [
                'PHP_AUTH_USER' => 'cron',
                'PHP_AUTH_PW' => 'mauvais-mot-de-passe',
            ]);
            self::assertResponseStatusCodeSame(403);

            // Mauvais utilisateur Basic Auth
            $client->request('GET', '/cron/contact-purge', [], [], [
                'PHP_AUTH_USER' => 'admin',
                'PHP_AUTH_PW' => self::TEST_SECRET,
            ]);
            self::assertResponseStatusCodeSame(403);

            $em = self::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            self::assertNotNull($em->find(ContactMessage::class, $oldId));
        } finally {
            $this->deleteMessagesByIds([$oldId]);
        }
    }

    public function testSecretInQueryStringIsStrictlyRefused(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.9.0.11']);
        $oldId = $this->persistMessageWithAge('-15 months', 'Ancien query token');

        try {
            // Token seul dans l'URL
            $client->request('GET', '/cron/contact-purge?token=' . self::TEST_SECRET);
            self::assertResponseStatusCodeSame(403);

            // Token dans l'URL même combiné avec un Basic Auth valide
            $client->request('GET', '/cron/contact-purge?token=' . self::TEST_SECRET, [], [], [
                'PHP_AUTH_USER' => 'cron',
                'PHP_AUTH_PW' => self::TEST_SECRET,
            ]);
            self::assertResponseStatusCodeSame(403);

            $em = self::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            self::assertNotNull($em->find(ContactMessage::class, $oldId));
        } finally {
            $this->deleteMessagesByIds([$oldId]);
        }
    }

    public function testValidBasicAuthDryRunReportsCountWithoutDeleting(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.9.0.12']);
        $oldId = $this->persistMessageWithAge('-14 months', 'Ancien dry-run');
        $recentId = $this->persistMessageWithAge('-2 months', 'Récent dry-run');

        try {
            // Via PHP_AUTH_USER / PHP_AUTH_PW
            $client->request('GET', '/cron/contact-purge?dry_run=1', [], [], [
                'PHP_AUTH_USER' => 'cron',
                'PHP_AUTH_PW' => self::TEST_SECRET,
            ]);
            self::assertResponseIsSuccessful();
            $resp = $client->getResponse();
            self::assertStringContainsString('no-store', (string) $resp->headers->get('Cache-Control'));
            self::assertStringContainsString('private', (string) $resp->headers->get('Cache-Control'));
            self::assertSame('noindex, nofollow', $resp->headers->get('X-Robots-Tag'));

            $data = json_decode((string) $resp->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('ok', $data['status']);
            self::assertTrue($data['dry_run']);
            self::assertSame(12, $data['months']);
            self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $data['cutoff']);
            self::assertGreaterThanOrEqual(1, $data['count']);

            // Via HTTP_AUTHORIZATION (repli PHP-FPM / Apache)
            $encoded = base64_encode('cron:' . self::TEST_SECRET);
            $client->request('POST', '/cron/contact-purge?dry_run=true', [], [], [
                'HTTP_AUTHORIZATION' => 'Basic ' . $encoded,
            ]);
            self::assertResponseIsSuccessful();
            $data2 = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('ok', $data2['status']);
            self::assertTrue($data2['dry_run']);

            $em = self::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            self::assertNotNull($em->find(ContactMessage::class, $oldId));
            self::assertNotNull($em->find(ContactMessage::class, $recentId));
        } finally {
            $this->deleteMessagesByIds([$oldId, $recentId]);
        }
    }

    public function testValidBasicAuthPurgesOldMessagesAndClampsMonths(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.9.0.13']);
        $oldId = $this->persistMessageWithAge('-14 months', 'Ancien à supprimer');
        $recentId = $this->persistMessageWithAge('-2 months', 'Récent à conserver');

        try {
            // Vérification du bornage de months (0 -> 1, 999 -> 120) en dry_run
            $client->request('GET', '/cron/contact-purge?dry_run=1&months=0', [], [], [
                'PHP_AUTH_USER' => 'cron',
                'PHP_AUTH_PW' => self::TEST_SECRET,
            ]);
            self::assertResponseIsSuccessful();
            self::assertSame(1, json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['months']);

            $client->request('GET', '/cron/contact-purge?dry_run=1&months=999', [], [], [
                'PHP_AUTH_USER' => 'cron',
                'PHP_AUTH_PW' => self::TEST_SECRET,
            ]);
            self::assertResponseIsSuccessful();
            self::assertSame(120, json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['months']);

            // Purge réelle (défaut 12 mois)
            $client->request('POST', '/cron/contact-purge', [], [], [
                'PHP_AUTH_USER' => 'cron',
                'PHP_AUTH_PW' => self::TEST_SECRET,
            ]);
            self::assertResponseIsSuccessful();
            $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('ok', $data['status']);
            self::assertFalse($data['dry_run']);
            self::assertSame(12, $data['months']);
            self::assertGreaterThanOrEqual(1, $data['count']);

            $em = self::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            self::assertNull($em->find(ContactMessage::class, $oldId));
            self::assertNotNull($em->find(ContactMessage::class, $recentId));
        } finally {
            $this->deleteMessagesByIds([$oldId, $recentId]);
        }
    }

    public function testValidXCronTokenHeaderIsAccepted(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.9.0.14']);
        $client->request('GET', '/cron/contact-purge?dry_run=1', [], [], [
            'HTTP_X_CRON_TOKEN' => self::TEST_SECRET,
        ]);

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('ok', $data['status']);
        self::assertTrue($data['dry_run']);
    }

    public function testFailClosedReturns503WhenCronSecretIsMissingOrTooShort(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.9.0.15']);
        $prevEnv = $_ENV['CRON_SECRET'] ?? null;
        $prevServer = $_SERVER['CRON_SECRET'] ?? null;
        $prevGetenv = getenv('CRON_SECRET');

        try {
            // Secret trop court (< 32 caractères)
            $_ENV['CRON_SECRET'] = 'trop-court';
            $_SERVER['CRON_SECRET'] = 'trop-court';
            putenv('CRON_SECRET=trop-court');

            $client->request('GET', '/cron/contact-purge', [], [], [
                'PHP_AUTH_USER' => 'cron',
                'PHP_AUTH_PW' => 'trop-court',
            ]);
            self::assertResponseStatusCodeSame(503);
            self::assertSame('disabled', json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['status']);

            // Secret vide
            $_ENV['CRON_SECRET'] = '';
            $_SERVER['CRON_SECRET'] = '';
            putenv('CRON_SECRET=');

            $client->request('GET', '/cron/contact-purge');
            self::assertResponseStatusCodeSame(503);
            self::assertSame('disabled', json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['status']);
        } finally {
            if ($prevEnv !== null) {
                $_ENV['CRON_SECRET'] = $prevEnv;
            } else {
                unset($_ENV['CRON_SECRET']);
            }
            if ($prevServer !== null) {
                $_SERVER['CRON_SECRET'] = $prevServer;
            } else {
                unset($_SERVER['CRON_SECRET']);
            }
            putenv($prevGetenv !== false ? 'CRON_SECRET=' . $prevGetenv : 'CRON_SECRET');
        }
    }

    private function persistMessageWithAge(string $modify, string $subject): int
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $msg = new ContactMessage(
            'Contact Cron Test',
            'cron-test@exemple.fr',
            null,
            $subject,
            'Message créé pour tester la purge RGPD via endpoint CRON.',
            true,
        );
        $em->persist($msg);
        $em->flush();

        $date = (new \DateTimeImmutable($modify))->format('Y-m-d H:i:s');
        $em->getConnection()->executeStatement(
            'UPDATE contact_message SET created_at = :dt WHERE id = :id',
            ['dt' => $date, 'id' => $msg->getId()]
        );

        return (int) $msg->getId();
    }

    /**
     * @param list<int> $ids
     */
    private function deleteMessagesByIds(array $ids): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($ids as $id) {
            $em->getConnection()->executeStatement('DELETE FROM contact_message WHERE id = :id', ['id' => $id]);
        }
    }
}
