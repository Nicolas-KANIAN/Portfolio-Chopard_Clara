<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AdminUser;
use App\Entity\Project;
use App\Entity\SiteContent;
use App\Enum\ProjectCategory;
use App\Enum\ProjectTemplate;
use App\Repository\AdminUserRepository;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Repository\SiteContentRepository;
use App\Service\SiteContentProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class Lot4PerfArchitectureSecurityTest extends WebTestCase
{
    private const TEST_EMAIL = 'lot4-admin@portfolio-clara.local';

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
        $admin->setPassword($hasher->hashPassword($admin, 'Lot4StrongPass2027!'));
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

    public function testDirectStylesheetsFontPreloadsAndMotionStaticGuards(): void
    {
        $client = static::createClient();
        $projectDir = (string) static::getContainer()->getParameter('kernel.project_dir');

        // app.css ne contient plus de cascade @import
        $appCss = (string) file_get_contents($projectDir . '/assets/styles/app.css');
        self::assertStringNotContainsString('@import', $appCss);

        // Preloads polices + feuilles CSS directes sur /
        $home = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame(3, $home->filter('link[rel="preload"][as="font"][type="font/woff2"]')->count());
        self::assertGreaterThanOrEqual(8, $home->filter('link[rel="stylesheet"]')->count());
        self::assertSame(1, $home->filter('img[fetchpriority="high"]')->count(), 'Une seule image LCP doit porter fetchpriority="high" sur /.');

        // CSS spécifique sur les pages secondaires
        $about = $client->request('GET', '/en-cuisine');
        self::assertResponseIsSuccessful();
        $aboutLinks = implode(' ', $about->filter('link[rel="stylesheet"]')->extract(['href']));
        self::assertStringContainsString('about', $aboutLinks);

        $journey = $client->request('GET', '/le-parcours');
        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(7, $journey->filter('link[rel="stylesheet"]')->count());

        $book = $client->request('GET', '/a-la-carte/couverture-comme-la-nonna');
        self::assertResponseIsSuccessful();
        $bookLinks = implode(' ', $book->filter('link[rel="stylesheet"]')->extract(['href']));
        self::assertStringContainsString('flipbook', $bookLinks);
        self::assertStringContainsString('projects', $bookLinks);

        // body.motion-static géré côté JS public
        $appJs = (string) file_get_contents($projectDir . '/assets/app.js');
        $storyJs = (string) file_get_contents($projectDir . '/assets/modules/scrollytelling.js');
        self::assertStringContainsString("classList.contains('motion-static')", $appJs);
        self::assertStringContainsString("classList.contains('motion-static')", $storyJs);

        // Règles CSS partagées rapatriées après le découpage Lot 4
        $projectsCss = (string) file_get_contents($projectDir . '/assets/styles/projects.css');
        $flipbookCss = (string) file_get_contents($projectDir . '/assets/styles/flipbook.css');
        $homeCss = (string) file_get_contents($projectDir . '/assets/styles/home.css');
        $componentsCss = (string) file_get_contents($projectDir . '/assets/styles/components.css');
        foreach (['.cinema-hero-card', '.timeline-board', '.audio-track', '.project-swiper-nav', '.project-thumbs-swiper', '.book-page-header'] as $selector) {
            self::assertStringContainsString($selector, $projectsCss);
            self::assertStringNotContainsString($selector, $flipbookCss);
        }
        foreach (['.swiper-nav-btn', '.home-projects-cta', '.recipe-row__meta'] as $selector) {
            self::assertStringContainsString($selector, $componentsCss);
        }
        self::assertStringNotContainsString('.swiper-nav-btn', $homeCss);
        self::assertStringNotContainsString('.home-projects-cta', $homeCss);
        self::assertStringNotContainsString('.recipe-row__meta', $projectsCss);

        // fonts.css sans BOM UTF-8 et plage italique Cormorant Garamond 400 700
        $fontsCss = (string) file_get_contents($projectDir . '/assets/styles/fonts.css');
        self::assertFalse(str_starts_with($fontsCss, "\xEF\xBB\xBF"), 'fonts.css ne doit pas commencer par un BOM UTF-8.');
        self::assertStringContainsString('font-weight: 400 700;', $fontsCss);
        self::assertStringNotContainsString('font-weight: 500 600;', $fontsCss);
    }

    public function testAdminErgonomicsPreviewHeadersAndIndexMigration(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $projectDir = (string) $container->getParameter('kernel.project_dir');

        // Bouton de connexion aligné sur .btn-primary
        $login = $client->request('GET', '/admin/connexion');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $login->filter('button[type="submit"].btn-primary')->count());

        $adminId = $this->loginTempAdmin($client);
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = $container->get(ProjectRepository::class);
        /** @var JourneyEntryRepository $journeyRepo */
        $journeyRepo = $container->get(JourneyEntryRepository::class);

        $draftSlug = 'lot4-draft-preview-' . bin2hex(random_bytes(3));
        $draft = (new Project())
            ->setSlug($draftSlug)
            ->setPosition($projectRepo->findNextPosition())
            ->setNumberLabel('Brouillon')
            ->setTitle('Projet Brouillon Lot 4')
            ->setSubtitle('Test aperçu brouillon')
            ->setCategory(ProjectCategory::Universitaire)
            ->setCategoryLabel(ProjectCategory::Universitaire->label())
            ->setDiscipline('Test')
            ->setYearLabel('2027')
            ->setSummary('Résumé.')
            ->setContextShort('Ctx.')
            ->setDeliverablesShort('Del.')
            ->setNoteLabel('Note')
            ->setNoteText('Texte')
            ->setCover('images/gastronomie/menu-editorial.jpg')
            ->setCoverAlt('Alt')
            ->setPublished(false);
        $em->persist($draft);
        $em->flush();
        $draftId = $draft->getId();

        try {
            // Tuiles Dashboard cliquables + bouton recherche mobile
            $dash = $client->request('GET', '/admin');
            self::assertResponseIsSuccessful();
            self::assertSame(3, $dash->filter('a.dashboard-glance-tile')->count());
            self::assertSame(1, $dash->filter('[data-mobile-search-toggle]')->count());

            // Aperçu actif même pour un projet brouillon sur /admin/projets (avec conservation de ?admin_preview=1)
            $projectsAdmin = $client->request('GET', '/admin/projets');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $projectsAdmin->filter('button[data-preview-load="/a-la-carte/' . $draftSlug . '"][data-keep-preview]')->count());

            // Boutons/formulaires CSRF de suppression présents dans l'Éditeur et les fiches complètes
            $editorCarte = $client->request('GET', '/admin/editeur/a-la-carte');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $editorCarte->filter('form[action="/admin/projets/' . $draftId . '/supprimer"][data-confirm] input[name="_csrf_token"]')->count());

            $projectEdit = $client->request('GET', '/admin/projets/' . $draftId . '/modifier');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $projectEdit->filter('form[action="/admin/projets/' . $draftId . '/supprimer"][data-confirm] input[name="_csrf_token"]')->count());

            $journeyEntries = $journeyRepo->findAllOrdered();
            if ($journeyEntries !== []) {
                $firstJourneyId = $journeyEntries[0]->getId();
                $editorParcours = $client->request('GET', '/admin/editeur/le-parcours');
                self::assertResponseIsSuccessful();
                self::assertSame(1, $editorParcours->filter('form[action="/admin/parcours/' . $firstJourneyId . '/supprimer"][data-confirm] input[name="_csrf_token"]')->count());

                $journeyEdit = $client->request('GET', '/admin/parcours/' . $firstJourneyId . '/modifier');
                self::assertResponseIsSuccessful();
                self::assertSame(1, $journeyEdit->filter('form[action="/admin/parcours/' . $firstJourneyId . '/supprimer"][data-confirm] input[name="_csrf_token"]')->count());
            }

            // Enregistrement /admin/apparence réussi sur un preset même si custom_bg est invalide
            /** @var SiteContentRepository $contentRepo */
            $contentRepo = $container->get(SiteContentRepository::class);
            $appearanceRow = $contentRepo->findOneBy(['contentKey' => SiteContentProvider::KEY_APPEARANCE]);
            $originalAppearancePayload = $appearanceRow instanceof SiteContent ? $appearanceRow->getPayload() : null;
            try {
                $appCrawler = $client->request('GET', '/admin/apparence');
                self::assertResponseIsSuccessful();
                $appForm = $appCrawler->filter('form[data-appearance-form]')->form();
                $appForm['theme'] = 'bordeaux';
                $appForm['custom_bg'] = '#ZZZ';
                $client->submit($appForm);
                self::assertResponseRedirects('/admin/apparence');
            } finally {
                $restoreContainer = static::getContainer();
                /** @var EntityManagerInterface $restoreEm */
                $restoreEm = $restoreContainer->get(EntityManagerInterface::class);
                $restoreEm->clear();
                /** @var SiteContentRepository $restoreRepo */
                $restoreRepo = $restoreEm->getRepository(SiteContent::class);
                $row = $restoreRepo->findOneBy(['contentKey' => SiteContentProvider::KEY_APPEARANCE]);
                if ($originalAppearancePayload !== null && $row instanceof SiteContent) {
                    $row->setPayload($originalAppearancePayload);
                    $restoreEm->flush();
                } elseif ($originalAppearancePayload === null && $row instanceof SiteContent) {
                    $restoreEm->remove($row);
                    $restoreEm->flush();
                }
                /** @var SiteContentProvider $restoreProvider */
                $restoreProvider = $restoreContainer->get(SiteContentProvider::class);
                $restoreProvider->reset();
            }

            // En-têtes no-store & noindex sur ?admin_preview=1 authentifié ROLE_ADMIN
            $client->request('GET', '/?admin_preview=1');
            self::assertResponseIsSuccessful();
            $previewResp = $client->getResponse();
            self::assertStringContainsString('no-store', (string) $previewResp->headers->get('Cache-Control'));
            self::assertSame('noindex, nofollow, noarchive', $previewResp->headers->get('X-Robots-Tag'));

            // findAllOrdered() retourne les entrées du parcours triées
            self::assertIsArray($journeyRepo->findAllOrdered());

            // Migration d'index SQLite + MariaDB
            $migration = (string) file_get_contents($projectDir . '/migrations/Version20261230150000.php');
            self::assertStringContainsString('idx_project_published_position', $migration);
            self::assertStringContainsString('idx_journey_section_published_position', $migration);
            self::assertStringContainsString('idx_contact_read_created', $migration);
            self::assertStringContainsString('AbstractMySQLPlatform', $migration);
            self::assertStringContainsString('DROP INDEX idx_project_published_position ON project', $migration);
        } finally {
            $this->removeTempAdmin($adminId);
            /** @var EntityManagerInterface $cleanupEm */
            $cleanupEm = static::getContainer()->get(EntityManagerInterface::class);
            $cleanupEm->clear();
            if ($draftId !== null) {
                $managed = $cleanupEm->find(Project::class, $draftId);
                if ($managed instanceof Project) {
                    $cleanupEm->remove($managed);
                    $cleanupEm->flush();
                }
            }
        }
    }
}
