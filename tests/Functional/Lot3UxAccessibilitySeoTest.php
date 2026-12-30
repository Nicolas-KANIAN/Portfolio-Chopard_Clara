<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AdminUser;
use App\Entity\JourneyEntry;
use App\Entity\Project;
use App\Enum\ProjectCategory;
use App\Enum\ProjectTemplate;
use App\Repository\AdminUserRepository;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class Lot3UxAccessibilitySeoTest extends WebTestCase
{
    private const TEST_EMAIL = 'lot3-admin@portfolio-clara.local';

    private function loginTempAdmin(KernelBrowser $client): ?int
    {
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var AdminUserRepository $repo */
        $repo = $container->get(AdminUserRepository::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $existing = $repo->findOneByEmail(self::TEST_EMAIL);
        if ($existing instanceof AdminUser) {
            $client->loginUser($existing);

            return null;
        }

        $admin = new AdminUser(self::TEST_EMAIL);
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPassword($hasher->hashPassword($admin, 'Lot3StrongPass2027!'));
        $em->persist($admin);
        $em->flush();

        $client->loginUser($admin);

        return $admin->getId();
    }

    private function removeTempAdmin(?int $adminId): void
    {
        if ($adminId === null) {
            return;
        }
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $user = $em->find(AdminUser::class, $adminId);
        if ($user instanceof AdminUser) {
            $em->remove($user);
            $em->flush();
        }
    }

    public function testContactHidesCvButtonWhenPdfIsMissing(): void
    {
        $client = static::createClient();
        $projectDir = (string) static::getContainer()->getParameter('kernel.project_dir');
        $cvPath = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        $hadOriginal = is_file($cvPath);
        $backupPath = $cvPath . '.lot3.bak';

        try {
            if ($hadOriginal) {
                rename($cvPath, $backupPath);
            }

            $crawlerMissing = $client->request('GET', '/la-reservation');
            self::assertResponseIsSuccessful();
            self::assertStringNotContainsString('Télécharger mon CV (PDF)', $crawlerMissing->text());

            if ($hadOriginal) {
                rename($backupPath, $cvPath);
                $crawlerPresent = $client->request('GET', '/la-reservation');
                self::assertResponseIsSuccessful();
                self::assertStringContainsString('Télécharger mon CV (PDF)', $crawlerPresent->text());
            }
        } finally {
            if ($hadOriginal && is_file($backupPath)) {
                rename($backupPath, $cvPath);
            }
        }
    }

    public function testPublicEmptyStatesForZeroProjectsAndZeroJourneyEntries(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = $container->get(ProjectRepository::class);
        /** @var JourneyEntryRepository $journeyRepo */
        $journeyRepo = $container->get(JourneyEntryRepository::class);

        $publishedProjectIds = array_values(array_filter(array_map(
            static fn (Project $p): ?int => $p->getId(),
            $projectRepo->findPublished()
        )));
        $publishedJourneyIds = array_values(array_filter(array_map(
            static fn (JourneyEntry $j): ?int => $j->getId(),
            $journeyRepo->findAllPublishedOrdered()
        )));

        try {
            foreach ($publishedProjectIds as $pid) {
                $p = $em->find(Project::class, $pid);
                if ($p instanceof Project) {
                    $p->setPublished(false);
                }
            }
            foreach ($publishedJourneyIds as $jid) {
                $j = $em->find(JourneyEntry::class, $jid);
                if ($j instanceof JourneyEntry) {
                    $j->setIsPublished(false);
                }
            }
            $em->flush();

            $home = $client->request('GET', '/');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $home->filter('.public-empty-state')->count());

            $projectsPage = $client->request('GET', '/a-la-carte');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $projectsPage->filter('.public-empty-state')->count());
            self::assertSame(0, $projectsPage->filter('[data-filter-bar]')->count());

            $journeyPage = $client->request('GET', '/le-parcours');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $journeyPage->filter('.public-empty-state')->count());
            self::assertSame(0, $journeyPage->filter('.journey-block')->count());
        } finally {
            /** @var EntityManagerInterface $cleanupEm */
            $cleanupEm = static::getContainer()->get(EntityManagerInterface::class);
            $cleanupEm->clear();
            foreach ($publishedProjectIds as $pid) {
                $p = $cleanupEm->find(Project::class, $pid);
                if ($p instanceof Project) {
                    $p->setPublished(true);
                }
            }
            foreach ($publishedJourneyIds as $jid) {
                $j = $cleanupEm->find(JourneyEntry::class, $jid);
                if ($j instanceof JourneyEntry) {
                    $j->setIsPublished(true);
                }
            }
            $cleanupEm->flush();
        }
    }

    public function testAudiovisualExternalLinkBreadcrumbJsonLdIsoYearAndRealSitemapLastmod(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = $container->get(ProjectRepository::class);

        $slug = 'lot3-av-seo-' . bin2hex(random_bytes(3));
        $fixedDate = new \DateTimeImmutable('2025-02-14 10:00:00');
        $project = (new Project())
            ->setSlug($slug)
            ->setPosition($projectRepo->findNextPosition())
            ->setNumberLabel('Projet Test')
            ->setTitle('Film Lot 3 SEO')
            ->setSubtitle('Test lien externe et JSON-LD')
            ->setCategory(ProjectCategory::Universitaire)
            ->setCategoryLabel(ProjectCategory::Universitaire->label())
            ->setDiscipline('Audiovisuel')
            ->setYearLabel('2025-2026')
            ->setSummary('Résumé test audiovisual Lot 3.')
            ->setContextShort('Contexte test.')
            ->setDeliverablesShort('Film court.')
            ->setNoteLabel('Note')
            ->setNoteText('Texte')
            ->setMockup('cinema')
            ->setTemplate(ProjectTemplate::Audiovisual)
            ->setCover('images/gastronomie/menu-editorial.jpg')
            ->setCoverAlt('Affiche test')
            ->setMedia([
                'audiovisualSpecs' => [
                    'audioTracks' => [
                        ['track' => 'A1', 'label' => 'Voix off', 'role' => 'Narration'],
                    ],
                    'titleCards' => ['Ouverture'],
                ],
                'videoTranscript' => "Première ligne.\nDeuxième ligne.",
            ])
            ->setExternalUrl('https://example.com/film-lot3')
            ->setExternalLabel('Voir sur Vimeo')
            ->setPublished(true)
            ->setUpdatedAt($fixedDate);

        $em->persist($project);
        $em->flush();
        $projectId = $project->getId();

        $adminId = $this->loginTempAdmin($client);

        try {
            $crawler = $client->request('GET', '/a-la-carte/' . $slug);
            self::assertResponseIsSuccessful();
            self::assertSame(1, $crawler->filter('a[href="https://example.com/film-lot3"][rel="noopener noreferrer"]')->count());
            self::assertSame(1, $crawler->filter('[data-edit-href]')->count());

            $jsonLdScripts = $crawler->filter('script[type="application/ld+json"]');
            self::assertSame(2, $jsonLdScripts->count());
            $workData = json_decode($jsonLdScripts->eq(0)->text(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('2025', $workData['dateCreated']);
            $breadcrumb = json_decode($jsonLdScripts->eq(1)->text(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('BreadcrumbList', $breadcrumb['@type']);

            // Vérifie le vrai lastmod dans /sitemap.xml
            $client->request('GET', '/sitemap.xml');
            self::assertResponseIsSuccessful();
            $parsed = simplexml_load_string((string) $client->getResponse()->getContent());
            self::assertNotFalse($parsed);
            $foundLastmod = null;
            foreach ($parsed->url as $entry) {
                if (str_contains((string) $entry->loc, $slug)) {
                    $foundLastmod = (string) $entry->lastmod;
                    break;
                }
            }
            self::assertNotNull($foundLastmod);
            self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $foundLastmod);
            self::assertGreaterThanOrEqual('2025-02-14', $foundLastmod);
        } finally {
            $this->removeTempAdmin($adminId);
            /** @var EntityManagerInterface $cleanupEm */
            $cleanupEm = static::getContainer()->get(EntityManagerInterface::class);
            $cleanupEm->clear();
            if ($projectId !== null) {
                $managed = $cleanupEm->find(Project::class, $projectId);
                if ($managed instanceof Project) {
                    $cleanupEm->remove($managed);
                    $cleanupEm->flush();
                }
            }
        }
    }

    public function testAdminWaiAriaAndMigrationCompatibility(): void
    {
        $client = static::createClient();
        $adminId = $this->loginTempAdmin($client);

        try {
            $dashboard = $client->request('GET', '/admin');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $dashboard->filter('a.admin-skip-link[href="#admin-main-content"]')->count());
            self::assertSame(1, $dashboard->filter('main#admin-main-content')->count());
            self::assertSame(1, $dashboard->filter('.admin-nav__link[aria-current="page"]')->count());
            self::assertSame(1, $dashboard->filter('input[role="combobox"][aria-controls="quick-search-listbox"][data-quick-search-input]')->count());
            self::assertSame(1, $dashboard->filter('#quick-search-listbox[role="listbox"]')->count());
            self::assertSame(1, $dashboard->filter('[data-media-modal-search][aria-label="Rechercher un média"]')->count());

            $appearance = $client->request('GET', '/admin/apparence');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $appearance->filter('[role="tablist"]')->count());
            self::assertSame(4, $appearance->filter('[role="tab"][aria-controls]')->count());
            self::assertSame(4, $appearance->filter('[role="tabpanel"][aria-labelledby]')->count());

            $medias = $client->request('GET', '/admin/medias');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $medias->filter('h2[data-insp-name]')->count());

            $messages = $client->request('GET', '/admin/messages');
            self::assertResponseIsSuccessful();
            self::assertSame(0, $messages->filter('.admin-empty-state h3')->count());

            $projectDir = (string) static::getContainer()->getParameter('kernel.project_dir');
            $migrationSql = (string) file_get_contents($projectDir . '/migrations/Version20261230120000.php');
            self::assertStringContainsString('AbstractMySQLPlatform', $migrationSql);
            self::assertStringContainsString('ALTER TABLE project ADD updated_at DATETIME DEFAULT NULL', $migrationSql);
            self::assertStringContainsString('ALTER TABLE journey_entry ADD updated_at DATETIME DEFAULT NULL', $migrationSql);
            self::assertStringContainsString('ALTER TABLE project ADD COLUMN updated_at DATETIME DEFAULT NULL', $migrationSql);
            self::assertStringContainsString('ALTER TABLE journey_entry ADD COLUMN updated_at DATETIME DEFAULT NULL', $migrationSql);
        } finally {
            $this->removeTempAdmin($adminId);
        }
    }
}
