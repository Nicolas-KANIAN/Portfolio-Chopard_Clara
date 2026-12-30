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
use App\Service\SiteContentProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminLot2CoverageTest extends WebTestCase
{
    private const TEST_EMAIL = 'lot2-admin@portfolio-clara.local';

    private function loginTempAdmin(KernelBrowser $client): AdminUser
    {
        $container = self::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var AdminUserRepository $repo */
        $repo = $container->get(AdminUserRepository::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $existing = $repo->findOneByEmail(self::TEST_EMAIL);
        if ($existing instanceof AdminUser) {
            $em->remove($existing);
            $em->flush();
        }

        $admin = new AdminUser(self::TEST_EMAIL);
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPassword($hasher->hashPassword($admin, 'Lot2StrongPass2027!'));
        $em->persist($admin);
        $em->flush();

        $client->loginUser($admin);

        return $admin;
    }

    private function removeTempAdmin(string $email = self::TEST_EMAIL): void
    {
        $container = self::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var AdminUserRepository $repo */
        $repo = $container->get(AdminUserRepository::class);
        $user = $repo->findOneByEmail($email);
        if ($user instanceof AdminUser) {
            $em->remove($user);
            $em->flush();
        }
    }

    public function testAppearanceSeoRoundTripUpdatesAboutPageHead(): void
    {
        $client = static::createClient();
        $this->loginTempAdmin($client);

        /** @var SiteContentProvider $provider */
        $provider = self::getContainer()->get(SiteContentProvider::class);
        $original = $provider->getAppearance();

        try {
            $crawler = $client->request('GET', '/admin/apparence');
            self::assertResponseIsSuccessful();

            $csrf = (string) $crawler->filter('form[data-appearance-form] input[name="_csrf_token"]')->attr('value');
            self::assertNotSame('', $csrf);

            $seoTitle = 'Titre SEO Lot 2 Test';
            $seoDesc = 'Description SEO unique pour validation Lot 2 sur En cuisine.';

            $client->request('POST', '/admin/apparence', [
                '_csrf_token' => $csrf,
                'theme' => (string) ($original['theme'] ?? 'bordeaux'),
                'radiusStyle' => (string) ($original['radiusStyle'] ?? 'soft'),
                'accent' => (string) ($original['accent'] ?? 'default'),
                'typographyPreset' => (string) ($original['typographyPreset'] ?? 'editorial'),
                'fontScale' => (string) ($original['fontScale'] ?? 'balanced'),
                'buttonStyle' => (string) ($original['buttonStyle'] ?? 'solid'),
                'cardStyle' => (string) ($original['cardStyle'] ?? 'bordered'),
                'spacingScale' => (string) ($original['spacingScale'] ?? 'balanced'),
                'motionLevel' => (string) ($original['motionLevel'] ?? 'fluid'),
                'heroLayout' => (string) ($original['heroLayout'] ?? 'centered'),
                'homeProjectsStyle' => (string) ($original['homeProjectsStyle'] ?? 'scrollytelling'),
                'stickyHeader' => ($original['stickyHeader'] ?? true) ? '1' : '0',
                'showSkillsSection' => ($original['showSkillsSection'] ?? true) ? '1' : '0',
                'showNextStepsSection' => ($original['showNextStepsSection'] ?? true) ? '1' : '0',
                'seo_title_about' => $seoTitle,
                'seo_desc_about' => $seoDesc,
            ]);
            self::assertResponseRedirects('/admin/apparence');

            $provider->reset();
            $about = $client->request('GET', '/en-cuisine');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString($seoTitle, $about->filter('title')->text());
            self::assertSame($seoDesc, (string) $about->filter('meta[name="description"]')->attr('content'));
        } finally {
            $provider->save(SiteContentProvider::KEY_APPEARANCE, $original);
            $provider->reset();
            $this->removeTempAdmin();
        }
    }

    public function testSitemapExcludesDraftProjectsAndIncludesPublishedOnes(): void
    {
        $client = static::createClient();
        $container = self::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = $container->get(ProjectRepository::class);

        $slug = 'lot2-brouillon-sitemap-' . bin2hex(random_bytes(3));
        $project = (new Project())
            ->setSlug($slug)
            ->setPosition($projectRepo->findNextPosition())
            ->setNumberLabel('Projet Test')
            ->setTitle('Projet Brouillon Sitemap')
            ->setSubtitle('Vérification exclusion sitemap')
            ->setCategory(ProjectCategory::Universitaire)
            ->setCategoryLabel(ProjectCategory::Universitaire->label())
            ->setDiscipline('Test')
            ->setYearLabel('2027')
            ->setSummary('Résumé test.')
            ->setContextShort('Contexte test.')
            ->setDeliverablesShort('Livrables test.')
            ->setNoteLabel('Note')
            ->setNoteText('Texte')
            ->setMockup('editorial')
            ->setTemplate(ProjectTemplate::Editorial)
            ->setCover('images/gastronomie/menu-editorial.jpg')
            ->setCoverAlt('Image test')
            ->setPublished(false);

        $em->persist($project);
        $em->flush();

        try {
            $client->request('GET', '/sitemap.xml');
            self::assertResponseIsSuccessful();
            self::assertStringNotContainsString($slug, (string) $client->getResponse()->getContent());

            $project->setPublished(true);
            $em->flush();

            $client->request('GET', '/sitemap.xml');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString($slug, (string) $client->getResponse()->getContent());
        } finally {
            $toDelete = $projectRepo->findOneBy(['slug' => $slug]);
            if ($toDelete instanceof Project) {
                $em->remove($toDelete);
                $em->flush();
            }
        }
    }

    public function testAdminMediaUploadAcceptsValidPngAndRejectsInvalidFile(): void
    {
        $client = static::createClient();
        $this->loginTempAdmin($client);
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');

        $tmpValid = tempnam(sys_get_temp_dir(), 'lot2_png_');
        $tmpInvalid = tempnam(sys_get_temp_dir(), 'lot2_bad_');
        self::assertIsString($tmpValid);
        self::assertIsString($tmpInvalid);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        self::assertIsString($pngBytes);
        file_put_contents($tmpValid, $pngBytes);
        file_put_contents($tmpInvalid, 'ceci nest pas une image valide');

        $uploadedRelPath = null;

        try {
            $crawler = $client->request('GET', '/admin/medias');
            self::assertResponseIsSuccessful();
            $csrf = (string) $crawler->filter('form[action="/admin/medias/upload"] input[name="_csrf_token"]')->attr('value');
            self::assertNotSame('', $csrf);

            // Upload valide (AJAX JSON)
            $validUpload = new UploadedFile($tmpValid, 'lot2-valid.png', 'image/png', null, true);
            $client->request(
                'POST',
                '/admin/medias/upload',
                ['_csrf_token' => $csrf, 'folder' => 'projects'],
                ['files' => [$validUpload]],
                ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
            );
            self::assertResponseIsSuccessful();
            $data = json_decode((string) $client->getResponse()->getContent(), true);
            self::assertIsArray($data);
            self::assertCount(1, $data['uploaded'] ?? []);
            self::assertSame([], $data['errors'] ?? []);
            $uploadedRelPath = (string) ($data['uploaded'][0]['path'] ?? '');
            self::assertFileExists($projectDir . '/public/' . $uploadedRelPath);

            // Upload invalide (fichier texte déguisé)
            $invalidUpload = new UploadedFile($tmpInvalid, 'fake.png', 'image/png', null, true);
            $client->request(
                'POST',
                '/admin/medias/upload',
                ['_csrf_token' => $csrf, 'folder' => 'projects'],
                ['files' => [$invalidUpload]],
                ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
            );
            self::assertResponseStatusCodeSame(400);
            $badData = json_decode((string) $client->getResponse()->getContent(), true);
            self::assertIsArray($badData);
            self::assertSame([], $badData['uploaded'] ?? []);
            self::assertNotEmpty($badData['errors'] ?? []);
        } finally {
            @unlink($tmpValid);
            @unlink($tmpInvalid);
            if ($uploadedRelPath !== null && $uploadedRelPath !== '') {
                @unlink($projectDir . '/public/' . $uploadedRelPath);
            }
            $this->removeTempAdmin();
        }
    }

    public function testAdminCvUploadAcceptsValidPdfAndRejectsInvalidFile(): void
    {
        $client = static::createClient();
        $this->loginTempAdmin($client);
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');
        $cvPath = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        $hadOriginal = is_file($cvPath);
        $originalBytes = $hadOriginal ? (string) file_get_contents($cvPath) : null;

        $tmpInvalid = tempnam(sys_get_temp_dir(), 'lot2_badcv_');
        $tmpValid = tempnam(sys_get_temp_dir(), 'lot2_pdf_');
        self::assertIsString($tmpInvalid);
        self::assertIsString($tmpValid);

        file_put_contents($tmpInvalid, 'faux fichier pdf');
        $minimalPdf = "%PDF-1.4\n"
            . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
            . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>\nendobj\n"
            . "xref\n0 4\n"
            . "0000000000 65535 f \n"
            . "0000000009 00000 n \n"
            . "0000000058 00000 n \n"
            . "0000000115 00000 n \n"
            . "trailer\n<< /Size 4 /Root 1 0 R >>\n"
            . "startxref\n184\n%%EOF\n";
        file_put_contents($tmpValid, $minimalPdf);

        try {
            $crawler = $client->request('GET', '/admin/cv');
            self::assertResponseIsSuccessful();
            $csrf = (string) $crawler->filter('form[enctype="multipart/form-data"] input[name="_csrf_token"]')->attr('value');
            self::assertNotSame('', $csrf);

            // Rejet fichier invalide
            $badFile = new UploadedFile($tmpInvalid, 'not-a-pdf.pdf', 'application/pdf', null, true);
            $client->request('POST', '/admin/cv', ['_csrf_token' => $csrf], ['cvFile' => $badFile]);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('PDF', (string) $client->getResponse()->getContent());
            if ($hadOriginal) {
                self::assertSame($originalBytes, (string) file_get_contents($cvPath));
            }

            // Acceptation PDF valide
            $validFile = new UploadedFile($tmpValid, 'CV-Test.pdf', 'application/pdf', null, true);
            $client->request('POST', '/admin/cv', ['_csrf_token' => $csrf], ['cvFile' => $validFile]);
            self::assertResponseRedirects('/admin/cv');
            self::assertSame($minimalPdf, (string) file_get_contents($cvPath));
        } finally {
            @unlink($tmpInvalid);
            @unlink($tmpValid);
            if ($hadOriginal && $originalBytes !== null) {
                file_put_contents($cvPath, $originalBytes);
            } else {
                @unlink($cvPath);
            }
            $this->removeTempAdmin();
        }
    }

    public function testProjectAndJourneyMoveToggleDeleteWorkflows(): void
    {
        $client = static::createClient();
        $this->loginTempAdmin($client);
        $container = self::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = $container->get(ProjectRepository::class);
        /** @var JourneyEntryRepository $journeyRepo */
        $journeyRepo = $container->get(JourneyEntryRepository::class);

        $suffix = bin2hex(random_bytes(3));
        $nextProjPos = $projectRepo->findNextPosition();
        $projA = (new Project())
            ->setSlug('lot2-move-a-' . $suffix)
            ->setPosition($nextProjPos)
            ->setNumberLabel('Test A')
            ->setTitle('Projet Lot2 A')
            ->setSubtitle('Sub A')
            ->setCategory(ProjectCategory::Universitaire)
            ->setCategoryLabel(ProjectCategory::Universitaire->label())
            ->setDiscipline('Test')
            ->setYearLabel('2027')
            ->setSummary('Sum A')
            ->setContextShort('Ctx A')
            ->setDeliverablesShort('Del A')
            ->setNoteLabel('Note')
            ->setNoteText('Text')
            ->setMockup('editorial')
            ->setTemplate(ProjectTemplate::Editorial)
            ->setCover('images/gastronomie/menu-editorial.jpg')
            ->setCoverAlt('Alt A')
            ->setPublished(true);
        $projB = (new Project())
            ->setSlug('lot2-move-b-' . $suffix)
            ->setPosition($nextProjPos + 1)
            ->setNumberLabel('Test B')
            ->setTitle('Projet Lot2 B')
            ->setSubtitle('Sub B')
            ->setCategory(ProjectCategory::Universitaire)
            ->setCategoryLabel(ProjectCategory::Universitaire->label())
            ->setDiscipline('Test')
            ->setYearLabel('2027')
            ->setSummary('Sum B')
            ->setContextShort('Ctx B')
            ->setDeliverablesShort('Del B')
            ->setNoteLabel('Note')
            ->setNoteText('Text')
            ->setMockup('editorial')
            ->setTemplate(ProjectTemplate::Editorial)
            ->setCover('images/gastronomie/menu-editorial.jpg')
            ->setCoverAlt('Alt B')
            ->setPublished(false);

        $nextJourneyPos = $journeyRepo->findNextPosition(JourneyEntry::SECTION_BENEVOLAT);
        $jA = (new JourneyEntry())
            ->setSection(JourneyEntry::SECTION_BENEVOLAT)
            ->setTitle('Étape Lot2 A')
            ->setOrganization('Org A')
            ->setPeriod('2026')
            ->setPosition($nextJourneyPos)
            ->setIsPublished(true);
        $jB = (new JourneyEntry())
            ->setSection(JourneyEntry::SECTION_BENEVOLAT)
            ->setTitle('Étape Lot2 B')
            ->setOrganization('Org B')
            ->setPeriod('2027')
            ->setPosition($nextJourneyPos + 1)
            ->setIsPublished(false);

        $em->persist($projA);
        $em->persist($projB);
        $em->persist($jA);
        $em->persist($jB);
        $em->flush();

        $projAId = (int) $projA->getId();
        $projBId = (int) $projB->getId();
        $jAId = (int) $jA->getId();
        $jBId = (int) $jB->getId();

        try {
            // Projets : move up, toggle, delete
            $crawler = $client->request('GET', '/admin/projets');
            self::assertResponseIsSuccessful();

            $moveCsrf = (string) $crawler->filter("form[action=\"/admin/projets/{$projBId}/deplacer/up\"] input[name=\"_csrf_token\"]")->attr('value');
            $client->request('POST', "/admin/projets/{$projBId}/deplacer/up", ['_csrf_token' => $moveCsrf]);
            self::assertResponseRedirects('/admin/projets');

            $em->clear();
            self::assertLessThan(
                (int) $projectRepo->find($projAId)?->getPosition(),
                (int) $projectRepo->find($projBId)?->getPosition()
            );

            $toggleCsrf = (string) $crawler->filter("form[action=\"/admin/projets/{$projAId}/publier\"] input[name=\"_csrf_token\"]")->attr('value');
            $client->request('POST', "/admin/projets/{$projAId}/publier", ['_csrf_token' => $toggleCsrf]);
            self::assertResponseRedirects('/admin/projets');
            $em->clear();
            self::assertFalse($projectRepo->find($projAId)?->isPublished());

            $delACsrf = (string) $crawler->filter("form[action=\"/admin/projets/{$projAId}/supprimer\"] input[name=\"_csrf_token\"]")->attr('value');
            $delBCsrf = (string) $crawler->filter("form[action=\"/admin/projets/{$projBId}/supprimer\"] input[name=\"_csrf_token\"]")->attr('value');
            $client->request('POST', "/admin/projets/{$projAId}/supprimer", ['_csrf_token' => $delACsrf]);
            self::assertResponseRedirects('/admin/projets');
            $client->request('POST', "/admin/projets/{$projBId}/supprimer", ['_csrf_token' => $delBCsrf]);
            self::assertResponseRedirects('/admin/projets');

            $em->clear();
            self::assertNull($projectRepo->find($projAId));
            self::assertNull($projectRepo->find($projBId));

            // Parcours : move up, toggle, delete
            $jCrawler = $client->request('GET', '/admin/parcours');
            self::assertResponseIsSuccessful();

            $jMoveCsrf = (string) $jCrawler->filter("form[action=\"/admin/parcours/{$jBId}/deplacer/up\"] input[name=\"_csrf_token\"]")->attr('value');
            $client->request('POST', "/admin/parcours/{$jBId}/deplacer/up", ['_csrf_token' => $jMoveCsrf]);
            self::assertResponseRedirects('/admin/parcours');
            $em->clear();
            self::assertLessThan(
                (int) $journeyRepo->find($jAId)?->getPosition(),
                (int) $journeyRepo->find($jBId)?->getPosition()
            );

            $jToggleCsrf = (string) $jCrawler->filter("form[action=\"/admin/parcours/{$jAId}/publier\"] input[name=\"_csrf_token\"]")->attr('value');
            $client->request('POST', "/admin/parcours/{$jAId}/publier", ['_csrf_token' => $jToggleCsrf]);
            self::assertResponseRedirects('/admin/parcours');
            $em->clear();
            self::assertFalse($journeyRepo->find($jAId)?->isPublished());

            $jDelACsrf = (string) $jCrawler->filter("form[action=\"/admin/parcours/{$jAId}/supprimer\"] input[name=\"_csrf_token\"]")->attr('value');
            $jDelBCsrf = (string) $jCrawler->filter("form[action=\"/admin/parcours/{$jBId}/supprimer\"] input[name=\"_csrf_token\"]")->attr('value');
            $client->request('POST', "/admin/parcours/{$jAId}/supprimer", ['_csrf_token' => $jDelACsrf]);
            self::assertResponseRedirects('/admin/parcours');
            $client->request('POST', "/admin/parcours/{$jBId}/supprimer", ['_csrf_token' => $jDelBCsrf]);
            self::assertResponseRedirects('/admin/parcours');

            $em->clear();
            self::assertNull($journeyRepo->find($jAId));
            self::assertNull($journeyRepo->find($jBId));
        } finally {
            $em->clear();
            foreach ([$projAId, $projBId] as $pid) {
                $p = $projectRepo->find($pid);
                if ($p instanceof Project) {
                    $em->remove($p);
                }
            }
            foreach ([$jAId, $jBId] as $jid) {
                $j = $journeyRepo->find($jid);
                if ($j instanceof JourneyEntry) {
                    $em->remove($j);
                }
            }
            $em->flush();
            $this->removeTempAdmin();
        }
    }

    public function testCliAdminCreateAndPortfolioSeedAreIdempotent(): void
    {
        self::bootKernel();
        $application = new Application(self::$kernel);
        $container = self::getContainer();
        /** @var AdminUserRepository $adminRepo */
        $adminRepo = $container->get(AdminUserRepository::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = $container->get(ProjectRepository::class);

        $cliEmail = 'lot2-cli@portfolio-clara.local';

        try {
            $createCmd = new CommandTester($application->find('app:admin:create'));
            $exit1 = $createCmd->execute(['email' => $cliEmail, 'password' => 'CliStrongPass2027!']);
            self::assertSame(Command::SUCCESS, $exit1);
            self::assertStringContainsString('créé', $createCmd->getDisplay());
            self::assertNotNull($adminRepo->findOneByEmail($cliEmail));

            $exit2 = $createCmd->execute(['email' => $cliEmail, 'password' => 'CliStrongPass2028!']);
            self::assertSame(Command::SUCCESS, $exit2);
            self::assertStringContainsString('mis à jour', $createCmd->getDisplay());

            $seedCmd = new CommandTester($application->find('app:portfolio:seed'));
            self::assertSame(Command::SUCCESS, $seedCmd->execute([]));
            $countAfterFirst = count($projectRepo->findAll());

            self::assertSame(Command::SUCCESS, $seedCmd->execute([]));
            $countAfterSecond = count($projectRepo->findAll());
            self::assertSame($countAfterFirst, $countAfterSecond);
        } finally {
            $this->removeTempAdmin($cliEmail);
        }
    }
}
