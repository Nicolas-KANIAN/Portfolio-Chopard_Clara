<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AdminUser;
use App\Entity\ContactMessage;
use App\Repository\AdminUserRepository;
use App\Repository\ContactMessageRepository;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Service\MediaUploader;
use App\Service\ProjectSeeder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminDashboardTest extends WebTestCase
{
    private const TEST_EMAIL = 'admin-test@portfolio-clara.local';
    private const TEST_PASS = 'TestPassAdmin2027!';

    public function testAnonymousUsersAreRedirectedAndSeeClosedLockWithoutEditBar(): void
    {
        $client = static::createClient();

        // Pages admin protégées -> redirection vers /admin/connexion
        foreach ([
            '/admin',
            '/admin/projets',
            '/admin/projets/nouveau',
            '/admin/parcours',
            '/admin/parcours/nouveau',
            '/admin/contenus',
            '/admin/medias',
            '/admin/medias/liste',
            '/admin/apparence',
            '/admin/messages',
            '/admin/cv',
            '/admin/cv/apercu',
        ] as $protectedUrl) {
            $client->request('GET', $protectedUrl);
            self::assertResponseRedirects('/admin/connexion', 302, "La route {$protectedUrl} doit rediriger vers /admin/connexion.");
        }

        // Page de connexion accessible, noindex et CSP stricte
        $login = $client->request('GET', '/admin/connexion');
        self::assertResponseIsSuccessful();
        $resp = $client->getResponse();
        self::assertSame('noindex, nofollow, noarchive', $resp->headers->get('X-Robots-Tag'));
        self::assertStringContainsString("script-src 'self'", (string) $resp->headers->get('Content-Security-Policy'));
        self::assertSame(1, $login->filter('meta[name="robots"][content="noindex, nofollow"]')->count());

        // Public : cadenas fermé présent dans le footer, zéro bandeau Mode édition, zéro data-edit-href, zéro admin-preview-bridge
        $home = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $homeHtml = (string) $client->getResponse()->getContent();
        $lock = $home->filter('footer a.footer-admin-lock');
        self::assertSame(1, $lock->count());
        self::assertSame('/admin/connexion', $lock->attr('href'));
        self::assertSame(0, $home->filter('.edit-mode-bar')->count());
        self::assertStringNotContainsString('data-edit-href', $homeHtml);
        self::assertStringNotContainsString('edit-mode-', $homeHtml);
        self::assertStringNotContainsString('admin-preview-bridge', $homeHtml);
        self::assertGreaterThan(0, $home->filter('[data-editable-key]')->count());

        // ?admin_preview=1 en anonyme ne doit JAMAIS charger le CSS du pont admin ni autoriser blob: dans img-src
        $client->request('GET', '/?admin_preview=1');
        self::assertResponseIsSuccessful();
        $anonPreviewResp = $client->getResponse();
        self::assertStringNotContainsString('admin-preview-bridge', (string) $anonPreviewResp->getContent());
        self::assertStringContainsString("img-src 'self' data:;", (string) $anonPreviewResp->headers->get('Content-Security-Policy'));
        self::assertStringNotContainsString('blob:', (string) $anonPreviewResp->headers->get('Content-Security-Policy'));

        // Routes POST reorder refusées en anonyme
        $client->request('POST', '/admin/projets/reordonner', [], [], ['CONTENT_TYPE' => 'application/json'], '{"ids":[1]}');
        self::assertResponseRedirects('/admin/connexion');
        $client->request('POST', '/admin/parcours/reordonner', [], [], ['CONTENT_TYPE' => 'application/json'], '{"section":"stages","ids":[1]}');
        self::assertResponseRedirects('/admin/connexion');

        // Sitemap ne contient jamais /admin
        $client->request('GET', '/sitemap.xml');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('/admin', (string) $client->getResponse()->getContent());

        // Fichiers requis présents dans le dépôt
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertFileExists($projectDir . '/docs/cv-clara.html');
        self::assertFileExists($projectDir . '/public/uploads/.htaccess');
    }

    public function testAdminAllGetRoutesTemplatesBlocksXssProtectionAndAppearance(): void
    {
        $client = static::createClient();
        $container = self::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var AdminUserRepository $userRepo */
        $userRepo = $container->get(AdminUserRepository::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $admin = $userRepo->findOneByEmail(self::TEST_EMAIL);
        if ($admin === null) {
            $admin = new AdminUser(self::TEST_EMAIL);
            $admin->setRoles(['ROLE_ADMIN']);
            $admin->setPassword($hasher->hashPassword($admin, self::TEST_PASS));
            $em->persist($admin);
            $em->flush();
        }

        // Message de test
        $msg = new ContactMessage(
            'Visiteur Test',
            'visiteur@exemple.fr',
            'Studio Test',
            'Message de test admin',
            'Ceci est un message créé pour tester le tableau de bord.',
            true,
        );
        $em->persist($msg);
        $em->flush();
        $msgId = $msg->getId();

        // Connexion via le formulaire réel (avec CSRF)
        $loginCrawler = $client->request('GET', '/admin/connexion');
        $form = $loginCrawler->selectButton('Se connecter')->form([
            '_username' => self::TEST_EMAIL,
            '_password' => self::TEST_PASS,
        ]);
        $client->submit($form);
        self::assertResponseRedirects('/admin');
        $firstAdminCrawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame('1', $firstAdminCrawler->filter('body')->attr('data-admin-tab-init'));
        self::assertSame(1, $firstAdminCrawler->filter('form[data-admin-logout-form]')->count());

        // Le marqueur data-admin-tab-init est one-shot : absent dès la requête suivante
        $secondAdminCrawler = $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertNull($secondAdminCrawler->filter('body')->attr('data-admin-tab-init'));

        // Vérification de 100 % des routes GET /admin/* -> 200 OK
        /** @var ProjectRepository $projectRepo */
        $projectRepo = self::getContainer()->get(ProjectRepository::class);
        $nonna = $projectRepo->findOneBy(['slug' => 'couverture-comme-la-nonna']);
        self::assertNotNull($nonna);
        $nonnaId = $nonna->getId();

        /** @var JourneyEntryRepository $journeyRepo */
        $journeyRepo = self::getContainer()->get(JourneyEntryRepository::class);
        $firstJourney = $journeyRepo->findAllBySection('stages')[0] ?? null;
        self::assertNotNull($firstJourney);

        foreach ([
            '/admin',
            '/admin/projets',
            '/admin/projets/nouveau',
            '/admin/projets/' . $nonnaId . '/modifier',
            '/admin/parcours',
            '/admin/parcours/nouveau',
            '/admin/parcours/' . $firstJourney->getId() . '/modifier',
            '/admin/contenus?onglet=accueil',
            '/admin/contenus?onglet=cuisine',
            '/admin/contenus?onglet=reservation',
            '/admin/contenus?onglet=coordonnees',
            '/admin/medias',
            '/admin/medias/liste',
            '/admin/apparence',
            '/admin/messages',
            '/admin/cv',
        ] as $adminUrl) {
            $client->request('GET', $adminUrl);
            self::assertResponseIsSuccessful("La route admin {$adminUrl} doit répondre 200 OK.");
            $resp = $client->getResponse();
            $csp = (string) $resp->headers->get('Content-Security-Policy');
            self::assertSame('noindex, nofollow, noarchive', $resp->headers->get('X-Robots-Tag'));
            self::assertSame('SAMEORIGIN', $resp->headers->get('X-Frame-Options'));
            self::assertStringContainsString("script-src 'self'", $csp);
            self::assertStringContainsString("frame-ancestors 'self'", $csp);
            self::assertStringContainsString("frame-src 'self' blob:", $csp);
            self::assertStringContainsString("img-src 'self' data: blob:", $csp);
            $html = (string) $resp->getContent();
            self::assertStringNotContainsString('onclick=', $html, "Handler inline onclick détecté sur {$adminUrl}.");
            self::assertStringNotContainsString('onchange=', $html, "Handler inline onchange détecté sur {$adminUrl}.");
            self::assertStringNotContainsString('style="', $html, "Attribut style inline détecté sur {$adminUrl}.");
            self::assertStringNotContainsString('data-preview-device', $html, "Sélecteur manuel data-preview-device résiduel sur {$adminUrl}.");
            self::assertStringNotContainsString('>Bureau<', $html, "Ancien bouton Bureau détecté sur {$adminUrl}.");
            self::assertStringNotContainsString('>Tablette<', $html, "Ancien bouton Tablette détecté sur {$adminUrl}.");
            self::assertStringNotContainsString('>390px<', $html, "Ancien bouton 390px détecté sur {$adminUrl}.");
        }

        // Aperçu inline du CV PDF réservé à ROLE_ADMIN
        $client->request('GET', '/admin/cv/apercu');
        self::assertResponseIsSuccessful();
        $cvPreviewResp = $client->getResponse();
        self::assertSame('application/pdf', $cvPreviewResp->headers->get('Content-Type'));
        self::assertStringContainsString('inline', (string) $cvPreviewResp->headers->get('Content-Disposition'));
        self::assertSame('SAMEORIGIN', $cvPreviewResp->headers->get('X-Frame-Options'));
        self::assertStringContainsString('no-store', (string) $cvPreviewResp->headers->get('Cache-Control'));

        // Dashboard plein écran visuel (sans aperçu iframe ni bouton Masquer l'aperçu)
        $dashCrawler = $client->request('GET', '/admin');
        self::assertSame(0, $dashCrawler->filter('[data-studio-preview]')->count(), 'Le dashboard ne doit plus embarquer d’iframe d’aperçu.');
        self::assertSame(0, $dashCrawler->filter('[data-split-resizer]')->count());
        self::assertSame(0, $dashCrawler->filter('[data-preview-drawer-open]')->count(), 'Masquer l’aperçu ne doit plus apparaître sur /admin.');
        self::assertSame(0, $dashCrawler->filter('iframe')->count());
        self::assertSame(1, $dashCrawler->filter('.dashboard-canvas')->count());
        self::assertSame(1, $dashCrawler->filter('.dashboard-hero')->count());
        self::assertSame(1, $dashCrawler->filter('.dashboard-palette-info')->count());
        self::assertSame(1, $dashCrawler->filter('.dashboard-health-progress')->count());
        self::assertSame(3, $dashCrawler->filter('.dashboard-glance-tile')->count());
        self::assertSame(6, $dashCrawler->filter('.admin-nav__link')->count(), 'La sidebar doit contenir exactement 6 entrées.');
        self::assertSame(1, $dashCrawler->filter('.admin-sidebar__actions a[target="_blank"]')->count(), 'Voir le site doit être placé dans le pied de sidebar.');
        self::assertStringContainsString('Voir le site', $dashCrawler->filter('.admin-sidebar__actions a[target="_blank"]')->text());
        self::assertSame(1, $dashCrawler->filter('.admin-sidebar__actions form[data-admin-logout-form]')->count(), 'Déconnexion doit rester dans le pied de sidebar avec data-admin-logout-form.');
        self::assertStringNotContainsString('Voir le site', $dashCrawler->filter('.admin-topbar')->text(), 'Voir le site ne doit plus être dupliqué dans la topbar.');
        self::assertSame(0, $dashCrawler->filter('.admin-subnav')->count(), 'La sous-navbar ne doit pas apparaître sur /admin.');
        self::assertSame(5, $dashCrawler->filter('.editor-page-card')->count(), 'Le dashboard doit proposer les 5 pages dans Vos pages du portfolio.');
        self::assertSame(0, $dashCrawler->filter('.admin-shortcut')->count(), 'Le dashboard ne doit plus dupliquer Actions rapides.');
        self::assertSame(0, $dashCrawler->filter('.admin-stats')->count(), 'Le dashboard ne doit plus dupliquer les 4 KPIs.');
        self::assertSame(1, $dashCrawler->filter('.dashboard-status-pill')->count());
        self::assertSame(1, $dashCrawler->filter('[data-dashboard-health]')->count());
        self::assertGreaterThanOrEqual(1, $dashCrawler->filter('[data-quick-search]')->count());
        self::assertGreaterThanOrEqual(7, $dashCrawler->filter('.health-pill')->count());

        $contentsCrawler = $client->request('GET', '/admin/contenus?onglet=accueil');
        self::assertSame(1, $contentsCrawler->filter('[data-studio-preview]')->count());
        self::assertSame(1, $contentsCrawler->filter('[data-preview-adaptive]')->count());
        self::assertSame('Accueil', trim($contentsCrawler->filter('[data-preview-page-name]')->text()));
        self::assertSame(1, $contentsCrawler->filter('[data-contents-form]')->count());
        self::assertSame(1, $contentsCrawler->filter('[data-preview-select-mode]')->count());
        self::assertStringContainsString('Sélection directe', $contentsCrawler->filter('[data-preview-select-mode]')->text());
        self::assertSame(1, $contentsCrawler->filter('[data-preview-status]')->count());
        self::assertSame(0, $contentsCrawler->filter('.preview-tip')->count());
        self::assertSame(1, $contentsCrawler->filter('[data-reset-dirty]')->count());
        foreach (['bio-img-dish', 'bio-img-portrait', 'bio-img-spices'] as $bioFieldId) {
            $resolvedBioUrl = (string) $contentsCrawler->filter('#' . $bioFieldId)->attr('data-resolved-url');
            self::assertMatchesRegularExpression('#^/(assets|uploads)/#', $resolvedBioUrl, "URL résolue manquante sur #{$bioFieldId}.");
        }
        // Ctrl+K dispose bien de la liste des projets sur toutes les pages admin (pas seulement le dashboard)
        $contentsProjectsJson = (string) $contentsCrawler->filter('body')->attr('data-admin-projects');
        $contentsProjects = json_decode($contentsProjectsJson, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($contentsProjects);
        self::assertNotEmpty($contentsProjects, 'data-admin-projects doit être fourni sur /admin/contenus.');

        // Expérience marquante intégrée directement dans /admin/parcours
        $journeyAdminCheck = $client->request('GET', '/admin/parcours');
        self::assertSame(1, $journeyAdminCheck->filter('#journey-highlight-card [data-highlight-form]')->count());
        self::assertStringNotContainsString('Textes et pages → Coordonnées et Parcours', $journeyAdminCheck->text());

        // Onglet Page en ligne actif par défaut sur un projet existant + accordéon Options avancées
        $projEditCrawler = $client->request('GET', '/admin/projets/' . $nonnaId . '/modifier');
        self::assertSame(1, $projEditCrawler->filter('[data-preview-pane-toggle="page"].is-active')->count());
        self::assertNull($projEditCrawler->filter('[data-preview-pane="page"]')->attr('hidden'));
        self::assertSame(1, $projEditCrawler->filter('#project-advanced-options')->count());

        // data-editable-key="status_contact_title" présent sur /la-reservation
        $contactPageCrawler = $client->request('GET', '/la-reservation');
        self::assertSame(1, $contactPageCrawler->filter('[data-editable-key="status_contact_title"]')->count());
        self::assertSame(1, $contactPageCrawler->filter('[data-editable-key="status_contact_text"]')->count());

        // Endpoint POST /admin/apercu/blocs : CSRF invalide -> 403, CSRF valide -> 200 assaini (anti-XSS)
        $blocksPreviewCsrf = (string) $projEditCrawler->filter('body')->attr('data-blocks-preview-csrf');
        $client->request('POST', '/admin/apercu/blocs', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            '_csrf_token' => 'invalide',
            'blocksJson' => '[]',
        ], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/apercu/blocs', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            '_csrf_token' => $blocksPreviewCsrf,
            'blocksJson' => json_encode([
                [
                    'type' => 'text',
                    'heading' => 'Aperçu <script>alert(1)</script>',
                    'body' => 'Bloc sûr.',
                    'align' => 'left',
                ],
                [
                    'type' => 'media_cta',
                    'mode' => 'cta',
                    'ctaLabel' => 'Bloqué',
                    'ctaUrl' => 'javascript:alert(1)',
                ],
            ], JSON_THROW_ON_ERROR),
        ], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $previewBlocksData = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(2, $previewBlocksData['count']);
        self::assertStringNotContainsString('<script>alert(1)</script>', $previewBlocksData['html']);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $previewBlocksData['html']);
        self::assertStringNotContainsString('javascript:alert(1)', $previewBlocksData['html']);

        $appearanceCrawler = $client->request('GET', '/admin/apparence');
        self::assertSame(1, $appearanceCrawler->filter('[data-studio-preview]')->count());
        self::assertSame(1, $appearanceCrawler->filter('[data-preview-adaptive]')->count());
        self::assertSame('Accueil', trim($appearanceCrawler->filter('[data-preview-page-name]')->text()));
        self::assertSame(1, $appearanceCrawler->filter('.serp-card [data-serp-title]')->count());
        self::assertGreaterThanOrEqual(2, $appearanceCrawler->filter('.toggle-switch')->count());

        $cvAdminCrawler = $client->request('GET', '/admin/cv');
        self::assertSame(1, $cvAdminCrawler->filter('[data-studio-preview]')->count());
        self::assertSame(1, $cvAdminCrawler->filter('[data-dropzone]')->count());
        self::assertSame(1, $cvAdminCrawler->filter('iframe[src="/admin/cv/apercu"]')->count());

        // ?admin_preview=1 en ROLE_ADMIN charge bien admin-preview-bridge.css, masque edit-mode-bar et autorise img-src blob:
        $previewHome = $client->request('GET', '/?admin_preview=1');
        self::assertResponseIsSuccessful();
        $previewHomeHtml = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('admin-preview-bridge', $previewHomeHtml);
        self::assertStringContainsString("img-src 'self' data: blob:", (string) $client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertSame(0, $previewHome->filter('.edit-mode-bar')->count());

        // En ROLE_ADMIN mais SANS ?admin_preview=1, la CSP publique reste stricte (pas de blob:)
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('blob:', (string) $client->getResponse()->headers->get('Content-Security-Policy'));

        // Les 3 images de la mosaïque sur /?admin_preview=1 pointent vers des URLs résolues existantes
        $previewMosaicImgs = $previewHome->filter('.bio-mosaic img');
        self::assertSame(3, $previewMosaicImgs->count());
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');
        foreach ($previewMosaicImgs as $imgNode) {
            $imgSrc = $imgNode->getAttribute('src');
            self::assertMatchesRegularExpression('#^/(assets|uploads)/#', $imgSrc, "Image mosaïque non résolue : {$imgSrc}.");
            self::assertFileExists($projectDir . '/public' . parse_url($imgSrc, PHP_URL_PATH));
        }

        // Vérification présence data-editable-key sur les pages publiques clés
        foreach (['/', '/en-cuisine', '/a-la-carte', '/le-parcours', '/la-reservation'] as $editablePage) {
            $ec = $client->request('GET', $editablePage);
            self::assertResponseIsSuccessful();
            self::assertGreaterThan(0, $ec->filter('[data-editable-key]')->count(), "data-editable-key manquant sur {$editablePage}.");
        }

        // Vérification routes POST drag & drop reorder (CSRF invalide -> 403, CSRF valide -> 200 OK)
        $projectsAdmin = $client->request('GET', '/admin/projets');
        $projReorderList = $projectsAdmin->filter('[data-reorder-list]');
        $projCsrf = (string) $projReorderList->attr('data-reorder-csrf');
        $projIds = $projReorderList->filter('[data-reorder-id]')->each(static fn ($n) => (int) $n->attr('data-reorder-id'));
        self::assertNotEmpty($projIds);

        $client->request('POST', '/admin/projets/reordonner', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['_csrf_token' => 'invalide', 'ids' => $projIds], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/projets/reordonner', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['_csrf_token' => $projCsrf, 'ids' => $projIds], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertSame(['ok' => true], json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR));

        $journeyAdmin = $client->request('GET', '/admin/parcours');
        $stageReorderList = $journeyAdmin->filter('[data-reorder-section="stages"]');
        $journeyCsrf = (string) $stageReorderList->attr('data-reorder-csrf');
        $stageIds = $stageReorderList->filter('[data-reorder-id]')->each(static fn ($n) => (int) $n->attr('data-reorder-id'));
        self::assertNotEmpty($stageIds);

        $client->request('POST', '/admin/parcours/reordonner', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['_csrf_token' => 'invalide', 'section' => 'stages', 'ids' => $stageIds], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/parcours/reordonner', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['_csrf_token' => $journeyCsrf, 'section' => 'stages', 'ids' => $stageIds], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertSame(['ok' => true], json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR));

        // Vérification compilation AssetMapper de admin.js et de tous ses modules ./admin/*.js (graphe d'imports BFS)
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        $sourceAdminModules = glob($projectDir . '/assets/admin/*.js');
        self::assertIsArray($sourceAdminModules);
        $expectedAdminCount = count($sourceAdminModules);
        self::assertGreaterThanOrEqual(12, $expectedAdminCount);
        self::assertFileExists($projectDir . '/assets/admin/session-guard.js');
        self::assertFileExists($projectDir . '/assets/admin/site-editor.js');
        $previewSyncJs = (string) file_get_contents($projectDir . '/assets/admin/preview-sync.js');
        self::assertStringContainsString('scrollTo(', $previewSyncJs);
        self::assertStringContainsString('preventScroll: true', $previewSyncJs);
        self::assertStringNotContainsString('.scrollIntoView(', $previewSyncJs);
        self::assertStringNotContainsString('doc.getElementById(', $previewSyncJs);
        $frameworkYaml = (string) file_get_contents($projectDir . '/config/packages/framework.yaml');
        self::assertStringContainsString('cookie_lifetime: 0', $frameworkYaml);
        $securityYaml = (string) file_get_contents($projectDir . '/config/packages/security.yaml');
        self::assertStringNotContainsString('remember_me', $securityYaml);
        foreach ($sourceAdminModules as $srcFile) {
            $srcContent = (string) file_get_contents($srcFile);
            self::assertStringNotContainsString("setAttribute('style'", $srcContent, 'setAttribute style interdit dans ' . basename($srcFile));
            self::assertStringNotContainsString('setAttribute("style"', $srcContent, 'setAttribute style interdit dans ' . basename($srcFile));
            self::assertStringNotContainsString('window.confirm(', $srcContent, 'window.confirm interdit dans ' . basename($srcFile));
            if (str_starts_with(basename($srcFile), 'preview')) {
                self::assertStringNotContainsString('/assets/${', $srcContent, basename($srcFile) . ' ne doit pas construire d’URL /assets/${...} sans digest AssetMapper.');
            }
        }

        $adminCssParts = [];
        $adminCssEntry = (string) file_get_contents($projectDir . '/assets/styles/admin.css');
        $adminCssParts[] = $adminCssEntry;
        foreach (['tokens.css', 'layout.css', 'components.css', 'views.css'] as $cssPart) {
            $cssPartPath = $projectDir . '/assets/styles/admin/' . $cssPart;
            self::assertFileExists($cssPartPath);
            self::assertStringContainsString("./admin/{$cssPart}", $adminCssEntry);
            $adminCssParts[] = (string) file_get_contents($cssPartPath);
        }
        $adminCss = implode("\n", $adminCssParts);
        self::assertMatchesRegularExpression('/\.studio-preview__iframe\s*\{[^}]*max-width:\s*none/s', $adminCss);
        $btnSecondaryPos = strpos($adminCss, '.btn-secondary');
        $menuOverridePos = strpos($adminCss, '.admin-topbar .admin-menu-btn');
        self::assertNotFalse($btnSecondaryPos);
        self::assertNotFalse($menuOverridePos);
        self::assertGreaterThan($btnSecondaryPos, $menuOverridePos, 'La règle .admin-topbar .admin-menu-btn doit surcharger .btn-secondary.');

        $compiledAdminJs = glob($projectDir . '/public/assets/admin-*.js');
        self::assertIsArray($compiledAdminJs);
        self::assertNotEmpty($compiledAdminJs);
        $visited = [];
        $queue = [realpath($compiledAdminJs[0])];
        $compiledAdminModules = [];
        while ($queue !== []) {
            $currentFile = array_shift($queue);
            if (!is_string($currentFile) || isset($visited[$currentFile]) || !is_file($currentFile)) {
                continue;
            }
            $visited[$currentFile] = true;
            $jsContent = (string) file_get_contents($currentFile);
            if (preg_match_all('/from\s+[\'"](\.\/(?:admin\/)?[a-z0-9_-]+\.js)[\'"]/i', $jsContent, $matches)) {
                foreach ($matches[1] as $relImport) {
                    $resolved = realpath(dirname($currentFile) . '/' . $relImport);
                    self::assertNotFalse($resolved, "Import JS compilé introuvable : {$relImport} depuis " . basename($currentFile));
                    self::assertFileExists($resolved);
                    if (str_contains(str_replace('\\', '/', $resolved), '/public/assets/admin/')) {
                        $compiledAdminModules[$resolved] = true;
                    }
                    $queue[] = $resolved;
                }
            }
        }
        self::assertCount($expectedAdminCount, $compiledAdminModules, "Les {$expectedAdminCount} modules assets/admin/*.js doivent être atteignables depuis admin-*.js.");

        // Endpoint JSON médiathèque
        $client->request('GET', '/admin/medias/liste');
        $mediaJson = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('items', $mediaJson);
        self::assertNotEmpty($mediaJson['items']);

        // Cadenas ouvert + bandeau Mode édition + crayons sur le site public
        $home = $client->request('GET', '/');
        self::assertSame(1, $home->filter('footer a.footer-admin-lock.is-unlocked[href="/admin"]')->count());
        self::assertSame(1, $home->filter('.edit-mode-bar')->count());
        self::assertSame(1, $home->filter('[data-edit-pins-toggle]')->count());

        // Lien contextuel sur une fiche projet
        $detail = $client->request('GET', '/a-la-carte/couverture-comme-la-nonna');
        $editLink = $detail->filter('.edit-mode-bar a.edit-mode-bar__btn--primary');
        self::assertStringStartsWith('/admin/projets/' . $nonnaId . '/modifier', (string) $editLink->attr('href'));

        // Édition d'un contenu Accueil répercutée sur /
        $contentPage = $client->request('GET', '/admin/contenus?onglet=accueil');
        $contentForm = $contentPage->selectButton('Enregistrer les modifications')->form();
        $originalLead = (string) $contentForm['hero_lead']->getValue();
        $contentForm['hero_lead'] = 'Texte temporaire de test répercuté sur l’accueil.';
        $client->submit($contentForm);
        self::assertResponseRedirects('/admin/contenus?onglet=accueil');

        $homeUpdated = $client->request('GET', '/');
        self::assertStringContainsString('Texte temporaire de test répercuté sur l’accueil.', $homeUpdated->filter('.hero__lead')->text());

        // Restauration du texte d'origine
        $contentPage2 = $client->request('GET', '/admin/contenus?onglet=accueil');
        $restoreForm = $contentPage2->selectButton('Enregistrer les modifications')->form();
        $restoreForm['hero_lead'] = $originalLead;
        $client->submit($restoreForm);

        // Création d'un projet avec design Bento + blocs modulaires + tentative XSS
        $newProjPage = $client->request('GET', '/admin/projets/nouveau');
        $newProjForm = $newProjPage->selectButton('Créer le projet')->form();
        $blocksPayload = json_encode([
            [
                'type' => 'text',
                'heading' => 'Bloc de test <script>alert(1)</script>',
                'body' => 'Contenu sûr vérifié contre XSS.',
                'align' => 'center',
            ],
            [
                'type' => 'stats',
                'heading' => 'Chiffres clés',
                'items' => [
                    ['value' => '+45 %', 'label' => 'Vues TikTok'],
                    ['value' => '12', 'label' => 'Vidéos publiées'],
                ],
            ],
            [
                'type' => 'media_cta',
                'mode' => 'cta',
                'ctaLabel' => 'Lien dangereux neutralisé',
                'ctaUrl' => 'javascript:alert(1)',
                'ctaText' => 'Ne doit pas générer de lien JS.',
            ],
            [
                'type' => 'divider',
                'style' => 'gold',
            ],
        ], JSON_THROW_ON_ERROR);

        $newProjForm['title'] = 'Projet Bento Test XSS';
        $newProjForm['slug'] = 'projet-bento-test-xss';
        $newProjForm['template'] = 'bento';
        $newProjForm['discipline'] = 'Design éditorial';
        $newProjForm['yearLabel'] = '2026';
        $newProjForm['summary'] = 'Résumé du projet bento de test.';
        $newProjForm['skills'] = 'Direction artistique, Maquettage UI/UX';
        $newProjForm['contentBlocksJson'] = $blocksPayload;
        $newProjForm['published'] = '1';
        $client->submit($newProjForm);
        self::assertResponseRedirects();

        $bentoView = $client->request('GET', '/a-la-carte/projet-bento-test-xss');
        self::assertResponseIsSuccessful();
        $bentoHtml = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('bento-hero-grid', $bentoHtml);
        self::assertStringContainsString('Maquettage UI/UX', $bentoHtml);
        self::assertStringContainsString('+45 %', $bentoHtml);
        // Vérification anti-XSS stricte : balise <script> échappée et href="javascript:" absent
        self::assertStringNotContainsString('<script>alert(1)</script>', $bentoHtml);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $bentoHtml);
        self::assertStringNotContainsString('javascript:alert(1)', $bentoHtml);

        // Vérification des 3 autres nouveaux templates (social, magazine, custom)
        $createdProject = self::getContainer()->get(ProjectRepository::class)->findOneBy(['slug' => 'projet-bento-test-xss']);
        self::assertNotNull($createdProject);
        $createdId = $createdProject->getId();
        foreach (['social' => 'social-showcase', 'magazine' => 'mag-hero', 'custom' => 'cb-stack'] as $tplValue => $marker) {
            $editP = $client->request('GET', '/admin/projets/' . $createdId . '/modifier');
            $editForm = $editP->selectButton('Enregistrer les modifications')->form();
            $editForm['template'] = $tplValue;
            $client->submit($editForm);
            self::assertResponseRedirects();

            $client->request('GET', '/a-la-carte/projet-bento-test-xss');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString($marker, (string) $client->getResponse()->getContent(), "Le gabarit {$tplValue} doit rendre {$marker}.");
        }

        // Suppression du projet de test
        $projList = $client->request('GET', '/admin/projets');
        $delProjForm = $projList->filter('form[action="/admin/projets/' . $createdId . '/supprimer"]')->form();
        $client->submit($delProjForm);
        self::assertResponseRedirects('/admin/projets');

        // Validation 422 + conservation des saisies sur /admin/projets/nouveau (slug dupliqué et cover invalide)
        $dupProjPage = $client->request('GET', '/admin/projets/nouveau');
        $dupProjForm = $dupProjPage->selectButton('Créer le projet')->form();
        $dupProjForm['title'] = 'Projet Saisie Conservée';
        $dupProjForm['slug'] = 'couverture-comme-la-nonna';
        $dupProjForm['summary'] = 'Résumé important à ne surtout pas perdre.';
        $dupProjCrawler = $client->submit($dupProjForm);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Projet Saisie Conservée', (string) $dupProjCrawler->filter('#title')->attr('value'));
        self::assertSame('Résumé important à ne surtout pas perdre.', trim($dupProjCrawler->filter('#summary')->text()));

        $badCoverPage = $client->request('GET', '/admin/projets/nouveau');
        $badCoverForm = $badCoverPage->selectButton('Créer le projet')->form();
        $badCoverForm['title'] = 'Projet Cover Invalide';
        $badCoverForm['slug'] = 'projet-cover-invalide-test';
        $badCoverForm['cover'] = 'https://evil.example/x.jpg';
        $badCoverCrawler = $client->submit($badCoverForm);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Projet Cover Invalide', (string) $badCoverCrawler->filter('#title')->attr('value'));

        // Validation 422 + conservation des saisies sur /admin/parcours/nouveau (période vide)
        $badJourneyPage = $client->request('GET', '/admin/parcours/nouveau');
        $badJourneyForm = $badJourneyPage->selectButton('Ajouter au parcours')->form();
        $badJourneyForm['title'] = 'Expérience Test 422';
        $badJourneyForm['organization'] = 'Organisation Test';
        $badJourneyForm['period'] = '';
        $badJourneyCrawler = $client->submit($badJourneyForm);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Expérience Test 422', (string) $badJourneyCrawler->filter('#title')->attr('value'));
        self::assertSame('Organisation Test', (string) $badJourneyCrawler->filter('#organization')->attr('value'));

        // Protection serveur : impossible de supprimer une image par défaut encore utilisée (mosaïque)
        $mediaPage = $client->request('GET', '/admin/medias');
        $mediaDelCsrf = (string) $mediaPage->filter('form[action="/admin/medias/supprimer"] input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/admin/medias/supprimer', [
            '_csrf_token' => $mediaDelCsrf,
            'path' => 'images/clara-portrait.jpg',
        ]);
        self::assertResponseRedirects('/admin/medias');
        $afterMediaDel = $client->followRedirect();
        self::assertStringContainsString('utilisée', (string) $afterMediaDel->text());
        self::assertFileExists($projectDir . '/assets/images/clara-portrait.jpg');

        // Apparence : passage sur preset Terracotta + grille accueil, puis réinitialisation
        $appPage = $client->request('GET', '/admin/apparence');
        $appForm = $appPage->selectButton('Enregistrer les réglages')->form();
        $appForm['theme'] = 'terracotta';
        $appForm['homeProjectsStyle'] = 'grid';
        $client->submit($appForm);
        self::assertResponseRedirects('/admin/apparence');

        $homeThemed = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('theme-terracotta', (string) $homeThemed->filter('body')->attr('class'));
        self::assertSame(1, $homeThemed->filter('.carte-grid')->count());
        self::assertSame(0, $homeThemed->filter('style')->count(), 'Aucun <style> inline ne doit être injecté par le thème.');

        $appPage2 = $client->request('GET', '/admin/apparence');
        $resetForm = $appPage2->filter('form[action="/admin/apparence/reinitialiser"]')->form();
        $client->submit($resetForm);
        self::assertResponseRedirects('/admin/apparence');

        // Gestion du message : marquer comme lu (conservation ?id=) puis supprimer
        $msgPage = $client->request('GET', '/admin/messages');
        $toggleForm = $msgPage->filter('form[action="/admin/messages/' . $msgId . '/statut"]')->form();
        $client->submit($toggleForm);
        self::assertResponseRedirects('/admin/messages?id=' . $msgId);
        self::assertTrue(self::getContainer()->get(ContactMessageRepository::class)->find($msgId)?->isRead());

        $msgPage2 = $client->request('GET', '/admin/messages');
        $deleteForm = $msgPage2->filter('form[action="/admin/messages/' . $msgId . '/supprimer"]')->form();
        $client->submit($deleteForm);
        self::assertNull(self::getContainer()->get(ContactMessageRepository::class)->find($msgId));

        // Déconnexion sécurisée POST + CSRF
        $cvPage = $client->request('GET', '/admin/cv');
        $logoutForm = $cvPage->filter('form[action="/admin/deconnexion"]')->form();
        $client->submit($logoutForm);
        self::assertResponseRedirects('/');

        $client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion');

        // Nettoyage de l'admin de test
        $em2 = self::getContainer()->get(EntityManagerInterface::class);
        $testAdmin = self::getContainer()->get(AdminUserRepository::class)->findOneByEmail(self::TEST_EMAIL);
        if ($testAdmin !== null) {
            $em2->remove($testAdmin);
            $em2->flush();
        }

        self::getContainer()->get(ProjectSeeder::class)->seed(false);
    }

    public function testMediaPruneCommandAndAtomicCvUpload(): void
    {
        self::bootKernel();
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');
        $orphanName = 'orphan-test-' . bin2hex(random_bytes(4)) . '.png';
        $orphanPath = $projectDir . '/public/uploads/projects/' . $orphanName;
        $cvPath = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        $cvBackup = is_file($cvPath) ? (string) file_get_contents($cvPath) : null;
        $tmpPdfSource = sys_get_temp_dir() . '/cv-atomic-test-' . bin2hex(random_bytes(4)) . '.pdf';

        // Minimal 1x1 PNG
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        self::assertIsString($pngBytes);
        file_put_contents($orphanPath, $pngBytes);

        try {
            $app = new Application(self::$kernel);
            $command = $app->find('app:media:prune');
            $tester = new CommandTester($command);

            // 1. Par défaut (dry-run) : liste le fichier orphelin sans le supprimer
            $tester->execute([]);
            self::assertSame(0, $tester->getStatusCode());
            self::assertStringContainsString($orphanName, $tester->getDisplay());
            self::assertFileExists($orphanPath);

            // 2. Avec --force : supprime le fichier orphelin sans toucher au CV
            $tester->execute(['--force' => true]);
            self::assertSame(0, $tester->getStatusCode());
            self::assertFileDoesNotExist($orphanPath);
            self::assertFileExists($cvPath);

            // 3. Remplacement atomique du CV PDF : aucun résidu .tmp
            file_put_contents($tmpPdfSource, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
            $uploaded = new UploadedFile($tmpPdfSource, 'test.pdf', 'application/pdf', null, true);
            self::getContainer()->get(MediaUploader::class)->uploadCvPdf($uploaded);
            self::assertFileExists($cvPath);
            self::assertSame([], glob($projectDir . '/public/documents/*.tmp') ?: []);
        } finally {
            if (is_file($orphanPath)) {
                @unlink($orphanPath);
            }
            if (is_file($tmpPdfSource)) {
                @unlink($tmpPdfSource);
            }
            if ($cvBackup !== null) {
                file_put_contents($cvPath, $cvBackup);
            }
            foreach (glob($projectDir . '/public/documents/*.tmp') ?: [] as $leftover) {
                @unlink($leftover);
            }
        }
    }

    public function testAdminSessionTimeoutAndAutoLogoutRedirect(): void
    {
        $client = static::createClient();
        $container = self::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var AdminUserRepository $userRepo */
        $userRepo = $container->get(AdminUserRepository::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $admin = $userRepo->findOneByEmail(self::TEST_EMAIL);
        if ($admin === null) {
            $admin = new AdminUser(self::TEST_EMAIL);
            $admin->setRoles(['ROLE_ADMIN']);
            $admin->setPassword($hasher->hashPassword($admin, self::TEST_PASS));
            $em->persist($admin);
            $em->flush();
        }

        try {
            // 1. Connexion -> marqueur one-shot présent une seule fois
            $loginCrawler = $client->request('GET', '/admin/connexion');
            $client->submit($loginCrawler->selectButton('Se connecter')->form([
                '_username' => self::TEST_EMAIL,
                '_password' => self::TEST_PASS,
            ]));
            self::assertResponseRedirects('/admin');
            $firstDash = $client->followRedirect();
            self::assertSame('1', $firstDash->filter('body')->attr('data-admin-tab-init'));

            $secondDash = $client->request('GET', '/admin');
            self::assertResponseIsSuccessful();
            self::assertNull($secondDash->filter('body')->attr('data-admin-tab-init'));

            // 2. Timeout d'inactivité serveur (> 30 min) — HTML 302 ET AJAX 401 JSON
            $session = $client->getRequest()->getSession();
            $session->set('_admin_last_activity', time() - 1805);
            $session->save();

            $client->request('POST', '/admin/editeur/sauvegarder-contenu', [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ], json_encode(['section' => 'home_hero', 'hero_title' => 'X'], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(401);
            $timeoutJson = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($timeoutJson['sessionExpired'] ?? false);

            // Reconnexion puis test timeout HTML
            $loginCrawlerTimeout = $client->request('GET', '/admin/connexion');
            $client->submit($loginCrawlerTimeout->selectButton('Se connecter')->form([
                '_username' => self::TEST_EMAIL,
                '_password' => self::TEST_PASS,
            ]));
            $client->followRedirect();
            $session2 = $client->getRequest()->getSession();
            $session2->set('_admin_last_activity', time() - 1805);
            $session2->save();

            $client->request('GET', '/admin');
            self::assertResponseRedirects('/admin/connexion?raison=inactivite');
            $expiredPage = $client->followRedirect();
            self::assertStringContainsString('30 minutes', $expiredPage->text());

            $client->request('GET', '/admin/projets');
            self::assertResponseRedirects('/admin/connexion');

            // 3. Auto-logout fermeture d'onglet (auto_logout=1 + CSRF) -> /admin/connexion?raison=onglet
            $loginCrawler2 = $client->request('GET', '/admin/connexion');
            $client->submit($loginCrawler2->selectButton('Se connecter')->form([
                '_username' => self::TEST_EMAIL,
                '_password' => self::TEST_PASS,
            ]));
            $dash2 = $client->followRedirect();
            $logoutCsrf = (string) $dash2->filter('form[data-admin-logout-form] input[name="_csrf_token"]')->attr('value');
            $client->request('POST', '/admin/deconnexion', [
                '_csrf_token' => $logoutCsrf,
                'auto_logout' => '1',
            ]);
            self::assertResponseRedirects('/admin/connexion?raison=onglet');
            $tabClosedPage = $client->followRedirect();
            self::assertStringContainsString('fermeture de l’onglet', $tabClosedPage->text());

            $client->request('GET', '/admin');
            self::assertResponseRedirects('/admin/connexion');
        } finally {
            $em2 = self::getContainer()->get(EntityManagerInterface::class);
            $testAdmin = self::getContainer()->get(AdminUserRepository::class)->findOneByEmail(self::TEST_EMAIL);
            if ($testAdmin !== null) {
                $em2->remove($testAdmin);
                $em2->flush();
            }
        }
    }

    public function testDraftProjectPreviewAndAnonymousBlocksPreviewGuard(): void
    {
        $client = static::createClient();
        $container = self::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var AdminUserRepository $userRepo */
        $userRepo = $container->get(AdminUserRepository::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get(UserPasswordHasherInterface::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = $container->get(ProjectRepository::class);

        // Endpoint POST /admin/apercu/blocs refusé en anonyme
        $client->request('POST', '/admin/apercu/blocs', [], [], ['CONTENT_TYPE' => 'application/json'], '{"blocksJson":"[]"}');
        self::assertResponseRedirects('/admin/connexion');

        $project = $projectRepo->findOneBy(['slug' => 'couverture-comme-la-nonna']);
        self::assertNotNull($project);
        $projectId = $project->getId();
        $wasPublished = $project->isPublished();

        $admin = $userRepo->findOneByEmail(self::TEST_EMAIL);
        if ($admin === null) {
            $admin = new AdminUser(self::TEST_EMAIL);
            $admin->setRoles(['ROLE_ADMIN']);
            $admin->setPassword($hasher->hashPassword($admin, self::TEST_PASS));
            $em->persist($admin);
        }
        $project->setPublished(false);
        $em->flush();

        try {
            // Anonyme : 404 même avec ?admin_preview=1
            $client->request('GET', '/a-la-carte/couverture-comme-la-nonna');
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/a-la-carte/couverture-comme-la-nonna?admin_preview=1');
            self::assertResponseStatusCodeSame(404);

            // Connexion ROLE_ADMIN : 200 avec ?admin_preview=1 + bandeau brouillon
            $loginCrawler = $client->request('GET', '/admin/connexion');
            $client->submit($loginCrawler->selectButton('Se connecter')->form([
                '_username' => self::TEST_EMAIL,
                '_password' => self::TEST_PASS,
            ]));
            $client->followRedirect();

            $draftPreview = $client->request('GET', '/a-la-carte/couverture-comme-la-nonna?admin_preview=1');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $draftPreview->filter('.admin-draft-banner')->count());
        } finally {
            $em2 = self::getContainer()->get(EntityManagerInterface::class);
            $managedProj = self::getContainer()->get(ProjectRepository::class)->find($projectId);
            if ($managedProj !== null) {
                $managedProj->setPublished($wasPublished);
            }
            $testAdmin = self::getContainer()->get(AdminUserRepository::class)->findOneByEmail(self::TEST_EMAIL);
            if ($testAdmin !== null) {
                $em2->remove($testAdmin);
            }
            $em2->flush();
        }
    }

    public function testUnifiedSiteEditorRoutesAjaxAndOpenRedirectProtection(): void
    {
        $client = static::createClient();
        $container = self::getContainer();

        // Anonyme : redirection login sur /admin/editeur et endpoints AJAX
        $client->request('GET', '/admin/editeur/accueil');
        self::assertResponseRedirects('/admin/connexion');
        $client->request('POST', '/admin/editeur/sauvegarder-contenu', [], [], ['CONTENT_TYPE' => 'application/json'], '{"section":"home_hero"}');
        self::assertResponseRedirects('/admin/connexion');
        $client->request('POST', '/admin/editeur/projet/1/rapide', [], [], ['CONTENT_TYPE' => 'application/json'], '{"title":"Test"}');
        self::assertResponseRedirects('/admin/connexion');
        $client->request('POST', '/admin/editeur/parcours/1/rapide', [], [], ['CONTENT_TYPE' => 'application/json'], '{"title":"Test"}');
        self::assertResponseRedirects('/admin/connexion');

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var AdminUserRepository $userRepo */
        $userRepo = $container->get(AdminUserRepository::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get(UserPasswordHasherInterface::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = $container->get(ProjectRepository::class);
        /** @var JourneyEntryRepository $journeyRepo */
        $journeyRepo = $container->get(JourneyEntryRepository::class);

        $admin = $userRepo->findOneByEmail(self::TEST_EMAIL);
        if ($admin === null) {
            $admin = new AdminUser(self::TEST_EMAIL);
            $admin->setRoles(['ROLE_ADMIN']);
            $admin->setPassword($hasher->hashPassword($admin, self::TEST_PASS));
            $em->persist($admin);
            $em->flush();
        }

        $project = $projectRepo->findOneBy(['slug' => 'couverture-comme-la-nonna']);
        self::assertNotNull($project);
        $projectId = $project->getId();
        $origProjTitle = $project->getTitle();
        $origProjSubtitle = $project->getSubtitle();
        $origProjDiscipline = $project->getDiscipline();
        $origProjYear = $project->getYearLabel();
        $origProjSummary = $project->getSummary();
        $origProjCover = $project->getCover();

        $journey = $journeyRepo->findAllBySection('stages')[0] ?? null;
        self::assertNotNull($journey);
        $journeyId = $journey->getId();
        $origJourneyTitle = $journey->getTitle();
        $origJourneyOrg = $journey->getOrganization();
        $origJourneyPeriod = $journey->getPeriod();

        $origHeroTitle = '';

        try {
            $loginCrawler = $client->request('GET', '/admin/connexion');
            $client->submit($loginCrawler->selectButton('Se connecter')->form([
                '_username' => self::TEST_EMAIL,
                '_password' => self::TEST_PASS,
            ]));
            $client->followRedirect();

            // Les 5 pages de l'Éditeur unifié -> 200 OK, page inconnue -> 404
            foreach (['accueil', 'en-cuisine', 'a-la-carte', 'le-parcours', 'la-reservation'] as $pageSlug) {
                $crawler = $client->request('GET', '/admin/editeur/' . $pageSlug);
                self::assertResponseIsSuccessful("La vue /admin/editeur/{$pageSlug} doit répondre 200 OK.");
                $html = (string) $client->getResponse()->getContent();
                self::assertStringNotContainsString('style="', $html);
                self::assertStringNotContainsString('onclick=', $html);
                self::assertSame(1, $crawler->filter('[data-site-editor]')->count());
            }

            $client->request('GET', '/admin/editeur/page-inconnue');
            self::assertResponseStatusCodeSame(404);

            // Récupérer les tokens CSRF de l'éditeur
            $accueilEd = $client->request('GET', '/admin/editeur/accueil');
            self::assertSame(1, $accueilEd->filter('.admin-subnav')->count(), 'La sous-navbar soudée doit apparaître dans l’éditeur.');
            self::assertSame(5, $accueilEd->filter('.admin-subnav__link')->count(), 'La sous-navbar doit lister les 5 pages.');
            self::assertSame(0, $accueilEd->filter('.studio-editor .studio-toolbar')->count(), 'L’ancienne barre flottante de l’éditeur doit être supprimée.');
            $root = $accueilEd->filter('[data-site-editor]');
            $contentCsrf = (string) $root->attr('data-save-content-csrf');
            $projCsrf = (string) $root->attr('data-project-quick-csrf');
            $journeyCsrf = (string) $root->attr('data-journey-quick-csrf');
            $origHeroTitle = (string) $accueilEd->filter('#ed_hero_title')->attr('value');

            // 1. AJAX sauvegarder-contenu : CSRF invalide -> 403, titre vide -> 422, valide -> 200
            $client->request('POST', '/admin/editeur/sauvegarder-contenu', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => 'invalide',
                'section' => 'home_hero',
                'hero_title' => 'Titre',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(403);

            $client->request('POST', '/admin/editeur/sauvegarder-contenu', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => $contentCsrf,
                'section' => 'home_hero',
                'hero_title' => '',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(422);

            $client->request('POST', '/admin/editeur/sauvegarder-contenu', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => $contentCsrf,
                'section' => 'home_hero',
                'hero_title' => 'Accroche AJAX Test',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Accroche AJAX Test', (string) $client->request('GET', '/')->filter('.hero__title')->text());

            // 2. AJAX projet rapide : CSRF invalide -> 403, cover invalide -> 422, valide -> 200
            $client->request('POST', '/admin/editeur/projet/' . $projectId . '/rapide', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => 'bad',
                'title' => 'X',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(403);

            $client->request('POST', '/admin/editeur/projet/' . $projectId . '/rapide', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => $projCsrf,
                'title' => 'Titre Test',
                'cover' => 'https://evil.example/a.jpg',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(422);

            $client->request('POST', '/admin/editeur/projet/' . $projectId . '/rapide', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => $projCsrf,
                'title' => 'Nonna Quick Edit',
                'subtitle' => 'Sous-titre rapide',
                'category' => 'universitaire',
                'discipline' => 'Édition',
                'yearLabel' => '2026',
                'summary' => 'Résumé rapide',
                'cover' => $origProjCover,
                'published' => '1',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            self::assertSame('Nonna Quick Edit', self::getContainer()->get(ProjectRepository::class)->find($projectId)?->getTitle());

            // 3. AJAX parcours rapide : CSRF invalide -> 403, image invalide -> 422, valide -> 200
            $client->request('POST', '/admin/editeur/parcours/' . $journeyId . '/rapide', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => 'bad',
                'title' => 'X',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(403);

            $client->request('POST', '/admin/editeur/parcours/' . $journeyId . '/rapide', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => $journeyCsrf,
                'title' => 'Stage Test',
                'organization' => 'Org',
                'period' => '2026',
                'image' => '../etc/passwd',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(422);

            $client->request('POST', '/admin/editeur/parcours/' . $journeyId . '/rapide', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
                '_csrf_token' => $journeyCsrf,
                'title' => 'Stage Quick Edit',
                'organization' => $origJourneyOrg,
                'period' => $origJourneyPeriod,
                'isPublished' => '1',
            ], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            self::assertSame('Stage Quick Edit', self::getContainer()->get(JourneyEntryRepository::class)->find($journeyId)?->getTitle());

            // 4. Anti-open-redirect sur ?retour= + retour auto N+2 -> N (Projet & Parcours)
            $evil1 = $client->request('GET', '/admin/projets/' . $projectId . '/modifier?retour=https://evil.example');
            self::assertStringNotContainsString('evil.example', (string) $evil1->filter('.studio-toolbar a')->attr('href'));
            $evil2 = $client->request('GET', '/admin/projets/' . $projectId . '/modifier?retour=//evil.example');
            self::assertStringNotContainsString('evil.example', (string) $evil2->filter('.studio-toolbar a')->attr('href'));
            $validBack = $client->request('GET', '/admin/projets/' . $projectId . '/modifier?retour=/admin/editeur/a-la-carte');
            self::assertSame('/admin/editeur/a-la-carte', $validBack->filter('.studio-toolbar a')->attr('href'));
            self::assertSame('/admin/editeur/a-la-carte', (string) $validBack->filter('input[name="retour"]')->attr('value'));
            self::assertGreaterThanOrEqual(1, $validBack->filter('a[data-dirty-exit-link]')->count());
            $projSaveForm = $validBack->selectButton('Enregistrer les modifications')->form();
            $client->submit($projSaveForm);
            self::assertResponseRedirects('/admin/editeur/a-la-carte');

            $validJourneyBack = $client->request('GET', '/admin/parcours/' . $journeyId . '/modifier?retour=/admin/editeur/le-parcours');
            self::assertSame('/admin/editeur/le-parcours', (string) $validJourneyBack->filter('input[name="retour"]')->attr('value'));
            $journeySaveForm = $validJourneyBack->selectButton('Enregistrer les modifications')->form();
            $client->submit($journeySaveForm);
            self::assertResponseRedirects('/admin/editeur/le-parcours');

            // 4b. Modale maison anti-perte + bouton Annuler + footer sticky dans l'éditeur
            $resEd = $client->request('GET', '/admin/editeur/la-reservation');
            self::assertResponseIsSuccessful();
            self::assertSame(1, $resEd->filter('[data-studio-confirm-modal]')->count());
            self::assertGreaterThanOrEqual(1, $resEd->filter('[data-editor-cancel]')->count());
            self::assertGreaterThanOrEqual(1, $resEd->filter('[data-inspector-dirty-indicator]')->count());
            self::assertGreaterThanOrEqual(1, $resEd->filter('.editor-inspector__footer')->count());

            // 5. /admin/editeur/le-parcours et /admin/editeur/accueil doivent bien hydrater leurs listes (bug $context += corrigé)
            $parcoursEd = $client->request('GET', '/admin/editeur/le-parcours');
            self::assertResponseIsSuccessful();
            $parcoursText = $parcoursEd->text();
            foreach (['Stage en communication', 'Expériences professionnelles', 'Bénévolat', 'Formations', '+ Ajouter'] as $expectedLabel) {
                self::assertStringContainsString($expectedLabel, $parcoursText);
            }
            self::assertGreaterThan(0, $parcoursEd->filter('[data-journey-row]')->count());
            $journeyJson = json_decode((string) $parcoursEd->filter('[data-site-editor]')->attr('data-editor-journey'), true, 512, JSON_THROW_ON_ERROR);
            self::assertNotEmpty($journeyJson);

            $accueilEdData = json_decode((string) $accueilEd->filter('[data-site-editor]')->attr('data-editor-projects'), true, 512, JSON_THROW_ON_ERROR);
            self::assertNotEmpty($accueilEdData);
            $carteEd = $client->request('GET', '/admin/editeur/a-la-carte');
            $carteEdData = json_decode((string) $carteEd->filter('[data-site-editor]')->attr('data-editor-projects'), true, 512, JSON_THROW_ON_ERROR);
            self::assertNotEmpty($carteEdData);
            self::assertGreaterThan(0, $carteEd->filter('[data-project-row]')->count());

            // 6. Studio Apparence & Google : 4 onglets, palettes sur mesure + nouvelles options + validation stricte 422
            $appCrawler = $client->request('GET', '/admin/apparence');
            self::assertSame(1, $appCrawler->filter('.admin-subnav')->count());
            self::assertSame(4, $appCrawler->filter('[data-appearance-tab]')->count());
            self::assertSame(5, $appCrawler->filter('[data-appearance-preview-pages] [data-preview-src]')->count());
            self::assertSame(2, $appCrawler->filter('[data-serp-device]')->count());
            self::assertSame(1, $appCrawler->filter('[data-custom-palette-studio]')->count());
            $badAppForm = $appCrawler->selectButton('Enregistrer les réglages')->form();
            $badAppForm['theme'] = 'custom';
            $badAppForm['custom_bg'] = '#fff; } body { background: red;';
            $client->submit($badAppForm);
            self::assertResponseStatusCodeSame(422);

            // Validation stricte 422 sur une option de style invalide
            $badStyleCsrf = (string) $client->request('GET', '/admin/apparence')->filter('form[data-appearance-form] input[name="_csrf_token"]')->attr('value');
            $client->request('POST', '/admin/apparence', [
                '_csrf_token' => $badStyleCsrf,
                'theme' => 'encre',
                'typographyPreset' => 'evil_font',
                'buttonStyle' => 'invalid_btn',
            ]);
            self::assertResponseStatusCodeSame(422);

            // Soumission valide de la palette Encre & Parchemin + nouvelles options typographie/forme/mouvement/hero
            $appCrawlerEncre = $client->request('GET', '/admin/apparence');
            $encreForm = $appCrawlerEncre->selectButton('Enregistrer les réglages')->form();
            $encreForm['theme'] = 'encre';
            $encreForm['typographyPreset'] = 'gallery';
            $encreForm['fontScale'] = 'comfortable';
            $encreForm['buttonStyle'] = 'outline';
            $encreForm['cardStyle'] = 'shadow';
            $encreForm['spacingScale'] = 'airy';
            $encreForm['motionLevel'] = 'subtle';
            $encreForm['heroLayout'] = 'editorial-left';
            $encreForm['stickyHeader']->untick();
            $client->submit($encreForm);
            self::assertResponseRedirects('/admin/apparence');

            $client->request('GET', '/theme-custom.css');
            self::assertResponseIsSuccessful();
            $encreCss = (string) $client->getResponse()->getContent();
            self::assertStringContainsString('Plus Jakarta Sans', $encreCss);
            self::assertStringContainsString('font-size: 17px;', $encreCss);

            $homeEncre = $client->request('GET', '/');
            $encreClasses = (string) $homeEncre->filter('body')->attr('class');
            foreach (['theme-encre', 'typo-gallery', 'btn-style-outline', 'card-style-shadow', 'spacing-airy', 'motion-subtle', 'hero-style-editorial-left', 'header-static'] as $expectedCls) {
                self::assertStringContainsString($expectedCls, $encreClasses, "Classe {$expectedCls} manquante sur <body>.");
            }

            $appCrawler2 = $client->request('GET', '/admin/apparence');
            $goodAppForm = $appCrawler2->selectButton('Enregistrer les réglages')->form();
            $goodAppForm['theme'] = 'custom';
            $goodAppForm['radiusStyle'] = 'square';
            $goodAppForm['custom_bg'] = '#F7F3EC';
            $goodAppForm['custom_primary'] = '#2C4A52';
            $goodAppForm['custom_text'] = '#1E2426';
            $goodAppForm['custom_secondary'] = '#C29B61';
            $client->submit($goodAppForm);
            self::assertResponseRedirects('/admin/apparence');

            $client->request('GET', '/theme-custom.css');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('text/css', (string) $client->getResponse()->headers->get('Content-Type'));
            $customCss = (string) $client->getResponse()->getContent();
            self::assertStringContainsString('--color-sand: #F7F3EC;', $customCss);
            self::assertStringContainsString('--color-wine: #2C4A52;', $customCss);
            self::assertStringContainsString('--radius-md: 4px;', $customCss);

            $homeCustom = $client->request('GET', '/');
            self::assertSame(0, $homeCustom->filter('style')->count());
            self::assertSame(1, $homeCustom->filter('link[href^="/theme-custom.css"]')->count());
            self::assertStringContainsString('theme-custom', (string) $homeCustom->filter('body')->attr('class'));

            // 7. Refonte Dashboard /admin plein écran visuel + Cache-Control no-store + onglet Médiathèque unused
            $dashCrawler = $client->request('GET', '/admin');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
            self::assertSame(1, $dashCrawler->filter('.dashboard-hero')->count());
            self::assertSame(1, $dashCrawler->filter('[data-dashboard-health]')->count());
            self::assertSame(8, $dashCrawler->filter('.dashboard-health-details .admin-health-grid .status-row--link')->count());
            $okBanner = $dashCrawler->filter('.dashboard-health-ok');
            if ($okBanner->count() > 0) {
                self::assertStringContainsString('8 / 8 vérifications conformes', $okBanner->text());
            } else {
                self::assertGreaterThanOrEqual(1, $dashCrawler->filter('.dashboard-health-warnings .status-row--link')->count());
            }
            self::assertSame(0, $dashCrawler->filter('[data-studio-preview]')->count());
            self::assertSame(3, $dashCrawler->filter('.dashboard-glance-tile')->count());

            $mediaCrawler = $client->request('GET', '/admin/medias?filtre=unused');
            self::assertResponseIsSuccessful();
            self::assertSame(0, $mediaCrawler->filter('.admin-subnav')->count(), 'La sous-navbar ne doit pas apparaître sur /admin/medias.');
            self::assertSame(1, $mediaCrawler->filter('[data-media-scope-tab="unused"].is-active')->count());
            self::assertGreaterThan(0, $mediaCrawler->filter('[data-media-card]')->count());

            // 8. Nouveau projet book vide (bookSheets = [], coverVariant = null) -> 200 OK sans crash 500
            $emptyBook = (new \App\Entity\Project())
                ->setSlug('livre-vide-test-ci')
                ->setTitle('Livre Vide Test')
                ->setSubtitle('Test sans planches')
                ->setCategory(\App\Enum\ProjectCategory::Universitaire)
                ->setCategoryLabel(\App\Enum\ProjectCategory::Universitaire->label())
                ->setTemplate(\App\Enum\ProjectTemplate::Book)
                ->setMockup('book')
                ->setCover('images/gastronomie/menu-editorial.jpg')
                ->setCoverAlt('Couverture test')
                ->setDiscipline('Édition')
                ->setYearLabel('2026')
                ->setSummary('Test de rendu book vide.')
                ->setPublished(false);
            $emBook = self::getContainer()->get(EntityManagerInterface::class);
            $emBook->persist($emptyBook);
            $emBook->flush();
            try {
                $client->request('GET', '/a-la-carte/livre-vide-test-ci?admin_preview=1');
                self::assertResponseIsSuccessful();
            } finally {
                $emClean = self::getContainer()->get(EntityManagerInterface::class);
                $foundBook = self::getContainer()->get(ProjectRepository::class)->findOneBy(['slug' => 'livre-vide-test-ci']);
                if ($foundBook !== null) {
                    $emClean->remove($foundBook);
                    $emClean->flush();
                }
            }

            // Réinitialisation propre de l'apparence
            $resetCrawler = $client->request('GET', '/admin/apparence');
            $client->submit($resetCrawler->filter('form[action="/admin/apparence/reinitialiser"]')->form());
            self::assertResponseRedirects('/admin/apparence');
        } finally {
            $em2 = self::getContainer()->get(EntityManagerInterface::class);
            if ($origHeroTitle !== '') {
                $contentEditor = self::getContainer()->get(\App\Service\SiteContentEditorService::class);
                $contentEditor->saveSection('home_hero', ['hero_title' => $origHeroTitle]);
            }
            $managedProj = self::getContainer()->get(ProjectRepository::class)->find($projectId);
            if ($managedProj !== null) {
                $managedProj
                    ->setTitle($origProjTitle)
                    ->setSubtitle($origProjSubtitle)
                    ->setDiscipline($origProjDiscipline)
                    ->setYearLabel($origProjYear)
                    ->setSummary($origProjSummary)
                    ->setCover($origProjCover);
            }
            $managedJourney = self::getContainer()->get(JourneyEntryRepository::class)->find($journeyId);
            if ($managedJourney !== null) {
                $managedJourney->setTitle($origJourneyTitle);
            }
            $testAdmin = self::getContainer()->get(AdminUserRepository::class)->findOneByEmail(self::TEST_EMAIL);
            if ($testAdmin !== null) {
                $em2->remove($testAdmin);
            }
            $em2->flush();
        }
    }

    public function testAdminBruteForceGuardBlocksAfterFailuresResetsAndUnbansViaCli(): void
    {
        $testIp = '198.51.100.42';
        $honeypotIp = '198.51.100.43';
        $cliIp = '198.51.100.44';
        $client = static::createClient([], ['REMOTE_ADDR' => $testIp]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $userRepo = self::getContainer()->get(AdminUserRepository::class);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $guard = self::getContainer()->get(\App\Service\AdminBruteForceGuard::class);
        $limiter = self::getContainer()->get(\App\Security\AdminLoginRateLimiter::class);

        $admin = $userRepo->findOneByEmail(self::TEST_EMAIL);
        if ($admin === null) {
            $admin = new AdminUser(self::TEST_EMAIL);
            $admin->setPassword($hasher->hashPassword($admin, self::TEST_PASS));
            $em->persist($admin);
            $em->flush();
        }

        $guard->unban($testIp);
        $guard->unban($honeypotIp);
        $guard->unban($cliIp);

        try {
            // 1. Phase HTTP : 5 échecs de connexion -> active le cooldown 15 min
            for ($i = 0; $i < 5; $i++) {
                $loginCrawler = $client->request('GET', '/admin/connexion');
                self::assertResponseIsSuccessful();
                self::assertSame('noindex, nofollow, noarchive', $client->getResponse()->headers->get('X-Robots-Tag'));
                $form = $loginCrawler->selectButton('Se connecter')->form([
                    '_username' => self::TEST_EMAIL,
                    '_password' => 'MauvaisMotDePasse!',
                ]);
                $client->submit($form);
                self::assertResponseRedirects('/admin/connexion');
                $client->followRedirect();
            }

            // 2. La 6e tentative POST doit être bloquée en HTTP 429 avec Retry-After
            $blockedCrawler = $client->request('GET', '/admin/connexion');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('temporairement bloqué', $blockedCrawler->text());
            $blockedForm = $blockedCrawler->selectButton('Se connecter')->form([
                '_username' => self::TEST_EMAIL,
                '_password' => self::TEST_PASS,
            ]);
            $client->submit($blockedForm);
            self::assertResponseStatusCodeSame(429);
            $retryAfter = (int) $client->getResponse()->headers->get('Retry-After');
            self::assertGreaterThan(0, $retryAfter);

            // 3. Honeypot _website rempli sur POST /admin/connexion -> rejet immédiat 429 (même client, IP distincte)
            $hpCrawler = $client->request('GET', '/admin/connexion', [], [], ['REMOTE_ADDR' => $honeypotIp]);
            $hpCsrf = (string) $hpCrawler->filter('input[name="_csrf_token"]')->attr('value');
            $client->request('POST', '/admin/connexion', [
                '_username' => self::TEST_EMAIL,
                '_password' => self::TEST_PASS,
                '_website' => 'https://bot.example',
                '_csrf_token' => $hpCsrf,
            ], [], ['REMOTE_ADDR' => $honeypotIp]);
            self::assertResponseStatusCodeSame(429);

            // 4. Après déblocage + reset du rate limiter local, la connexion légitime réussit et remet à zéro
            $guard->unban($testIp);
            $resetReq = \Symfony\Component\HttpFoundation\Request::create('/admin/connexion', 'POST', ['_username' => self::TEST_EMAIL], [], [], ['REMOTE_ADDR' => $testIp]);
            $limiter->reset($resetReq);
            $freshLogin = $client->request('GET', '/admin/connexion', [], [], ['REMOTE_ADDR' => $testIp]);
            $okForm = $freshLogin->selectButton('Se connecter')->form([
                '_username' => self::TEST_EMAIL,
                '_password' => self::TEST_PASS,
            ]);
            $client->submit($okForm);
            self::assertResponseRedirects('/admin');
            self::assertSame(0, $guard->getStatus($testIp)['failures']);

            // 5. Phase CLI (après toute la phase HTTP) : app:security:ip-status et app:security:ip-unban
            for ($i = 0; $i < 5; $i++) {
                $guard->recordFailure($cliIp);
            }
            self::assertTrue($guard->isBlocked($cliIp));

            $app = new \Symfony\Bundle\FrameworkBundle\Console\Application($client->getKernel());
            $statusCmd = $app->find('app:security:ip-status');
            $statusTester = new \Symfony\Component\Console\Tester\CommandTester($statusCmd);
            self::assertSame(0, $statusTester->execute(['ip' => $cliIp]));
            self::assertStringContainsString('BLOQUÉE', $statusTester->getDisplay());

            $unbanCmd = $app->find('app:security:ip-unban');
            $unbanTester = new \Symfony\Component\Console\Tester\CommandTester($unbanCmd);
            self::assertSame(0, $unbanTester->execute(['ip' => $cliIp, '--email' => self::TEST_EMAIL]));
            self::assertStringContainsString('débloquée', $unbanTester->getDisplay());
            self::assertStringContainsString(self::TEST_EMAIL, $unbanTester->getDisplay());
            self::assertFalse($guard->isBlocked($cliIp));

            // 6. TooManyLoginAttemptsAuthenticationException ne doit pas ré-incrémenter AdminBruteForceGuard
            $subscriber = self::getContainer()->get(\App\EventSubscriber\AdminBruteForceSubscriber::class);
            $throttledReq = \Symfony\Component\HttpFoundation\Request::create('/admin/connexion', 'POST', [], [], [], ['REMOTE_ADDR' => $cliIp]);
            $throttledEvt = new \Symfony\Component\Security\Http\Event\LoginFailureEvent(
                new \Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException(),
                $this->createStub(\Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface::class),
                $throttledReq,
                null,
                'main',
            );
            $subscriber->onLoginFailure($throttledEvt);
            self::assertSame(0, $guard->getStatus($cliIp)['failures']);
        } finally {
            $guard->unban($testIp);
            $guard->unban($honeypotIp);
            $guard->unban($cliIp);
            $resetReq = \Symfony\Component\HttpFoundation\Request::create('/admin/connexion', 'POST', ['_username' => self::TEST_EMAIL], [], [], ['REMOTE_ADDR' => $testIp]);
            $limiter->reset($resetReq);
            $resetHpReq = \Symfony\Component\HttpFoundation\Request::create('/admin/connexion', 'POST', ['_username' => self::TEST_EMAIL], [], [], ['REMOTE_ADDR' => $honeypotIp]);
            $limiter->reset($resetHpReq);
            $em2 = self::getContainer()->get(EntityManagerInterface::class);
            $testAdmin = self::getContainer()->get(AdminUserRepository::class)->findOneByEmail(self::TEST_EMAIL);
            if ($testAdmin !== null) {
                $em2->remove($testAdmin);
                $em2->flush();
            }
        }
    }

    public function testConfirmModalHiddenButtonGuard(): void
    {
        $projectDir = (string) dirname(__DIR__, 2);
        $tokensCss = (string) file_get_contents($projectDir . '/assets/styles/admin/tokens.css');
        $componentsCss = (string) file_get_contents($projectDir . '/assets/styles/admin/components.css');
        $layoutCss = (string) file_get_contents($projectDir . '/assets/styles/admin/layout.css');
        $controlsJs = (string) file_get_contents($projectDir . '/assets/admin/controls.js');
        $previewLayoutJs = (string) file_get_contents($projectDir . '/assets/admin/preview-layout.js');
        $loginTwig = (string) file_get_contents($projectDir . '/templates/admin/login.html.twig');

        self::assertMatchesRegularExpression('/\[hidden\]\s*\{\s*display:\s*none\s*!important;\s*\}/', $tokensCss);
        self::assertMatchesRegularExpression('/\.admin-confirm__actions\s+\[hidden\]\s*\{\s*display:\s*none;\s*\}/', $componentsCss);
        self::assertStringContainsString('secondaryBtn.disabled = !secondaryLabel;', $controlsJs);
        self::assertStringContainsString('if (event.defaultPrevented)', $controlsJs);
        self::assertStringContainsString('.admin-main.has-admin-subnav .studio-toolbar', $layoutCss);
        self::assertStringContainsString('panel.inert = !open;', $previewLayoutJs);
        self::assertStringContainsString("event.key === 'Escape'", $previewLayoutJs);
        self::assertStringContainsString('data-loading-submit', $loginTwig);
    }

    public function testLot1VarcharValidationContactPurgeAndUiGuards(): void
    {
        $client = static::createClient();
        $container = self::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        /** @var AdminUserRepository $userRepo */
        $userRepo = $container->get(AdminUserRepository::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $createdAdminId = null;
        $admin = $userRepo->findOneByEmail(self::TEST_EMAIL);
        if ($admin === null) {
            $admin = new AdminUser(self::TEST_EMAIL);
            $admin->setRoles(['ROLE_ADMIN']);
            $admin->setPassword($hasher->hashPassword($admin, self::TEST_PASS));
            $em->persist($admin);
            $em->flush();
            $createdAdminId = $admin->getId();
        }
        $client->loginUser($admin);

        $projectDir = (string) dirname(__DIR__, 2);

        // 1. Guards JS des correctifs P0-3, P0-4, P0-5, P0-6
        $previewSyncJs = (string) file_get_contents($projectDir . '/assets/admin/preview-sync.js');
        $headerJs = (string) file_get_contents($projectDir . '/assets/modules/header.js');
        $mediaLibJs = (string) file_get_contents($projectDir . '/assets/admin/media-library.js');
        $mediaTwig = (string) file_get_contents($projectDir . '/templates/admin/media/index.html.twig');

        self::assertStringContainsString('bodyStyle.setProperty(k, v)', $previewSyncJs);
        self::assertStringContainsString("titleEl?.querySelector('a') || titleEl", $previewSyncJs);
        self::assertStringContainsString('.timeline-item__org', $previewSyncJs);
        self::assertStringContainsString('.timeline-item__period', $previewSyncJs);
        self::assertStringContainsString('brandMark.inert = false;', $headerJs);
        self::assertStringContainsString('hasHydratedInspector', $mediaLibJs);
        self::assertStringNotContainsString('<img src="" alt="" class="media-inspector__image"', $mediaTwig);

        // 2. Validation VARCHAR stricte (HTTP 422) sur Projet & Parcours Quick-Edit
        $editorCrawler = $client->request('GET', '/admin/editeur/a-la-carte');
        self::assertResponseIsSuccessful();
        $editorRoot = $editorCrawler->filter('[data-site-editor]');
        $projCsrf = (string) $editorRoot->attr('data-project-quick-csrf');
        $projQuickTpl = (string) $editorRoot->attr('data-project-quick-url-tpl');
        self::assertNotSame('', $projQuickTpl);
        $firstProject = $em->getRepository(\App\Entity\Project::class)->findOneBy([]);
        self::assertNotNull($firstProject);

        $client->request(
            'POST',
            str_replace('__ID__', (string) $firstProject->getId(), $projQuickTpl),
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode([
                '_csrf_token' => $projCsrf,
                'title' => $firstProject->getTitle(),
                'yearLabel' => str_repeat('2', 40),
            ], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(422);

        $journeyEditorCrawler = $client->request('GET', '/admin/editeur/le-parcours');
        self::assertResponseIsSuccessful();
        $jRoot = $journeyEditorCrawler->filter('[data-site-editor]');
        $jourCsrf = (string) $jRoot->attr('data-journey-quick-csrf');
        $jourQuickTpl = (string) $jRoot->attr('data-journey-quick-url-tpl');
        self::assertNotSame('', $jourQuickTpl);
        $firstJourney = $em->getRepository(\App\Entity\JourneyEntry::class)->findOneBy([]);
        self::assertNotNull($firstJourney);

        $client->request(
            'POST',
            str_replace('__ID__', (string) $firstJourney->getId(), $jourQuickTpl),
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode([
                '_csrf_token' => $jourCsrf,
                'title' => $firstJourney->getTitle(),
                'organization' => $firstJourney->getOrganization(),
                'period' => str_repeat('P', 95),
            ], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(422);

        // 3. Commande RGPD app:contact:purge (--dry-run puis suppression réelle)
        $oldMsg = new \App\Entity\ContactMessage(
            'Ancien Contact',
            'ancien@exemple.fr',
            null,
            'Ancien objet RGPD',
            'Message de test ancien pour la purge RGPD.',
            true,
        );
        $ref = new \ReflectionProperty(\App\Entity\ContactMessage::class, 'createdAt');
        $ref->setValue($oldMsg, new \DateTimeImmutable('-14 months'));
        $recentMsg = new \App\Entity\ContactMessage(
            'Contact Recent',
            'recent@exemple.fr',
            null,
            'Objet recent RGPD',
            'Message de test recent à conserver.',
            true,
        );
        $em->persist($oldMsg);
        $em->persist($recentMsg);
        $em->flush();

        $oldId = $oldMsg->getId();
        $recentId = $recentMsg->getId();
        try {
            $app = new \Symfony\Bundle\FrameworkBundle\Console\Application($client->getKernel());
            $purgeCmd = $app->find('app:contact:purge');
            $tester = new \Symfony\Component\Console\Tester\CommandTester($purgeCmd);

            self::assertSame(0, $tester->execute(['--months' => '12', '--dry-run' => true]));
            self::assertStringContainsString('DRY-RUN', $tester->getDisplay());
            $em->clear();
            self::assertNotNull($em->find(\App\Entity\ContactMessage::class, $oldId));

            self::assertSame(0, $tester->execute(['--months' => '12']));
            $em->clear();
            self::assertNull($em->find(\App\Entity\ContactMessage::class, $oldId));
            self::assertNotNull($em->find(\App\Entity\ContactMessage::class, $recentId));
        } finally {
            /** @var EntityManagerInterface $cleanupEm */
            $cleanupEm = static::getContainer()->get(EntityManagerInterface::class);
            $cleanupEm->clear();
            $removed = false;
            foreach ([$oldId, $recentId] as $id) {
                $managed = $id !== null ? $cleanupEm->find(\App\Entity\ContactMessage::class, $id) : null;
                if ($managed !== null) {
                    $cleanupEm->remove($managed);
                    $removed = true;
                }
            }
            if ($createdAdminId !== null) {
                $testAdmin = $cleanupEm->find(AdminUser::class, $createdAdminId);
                if ($testAdmin !== null) {
                    $cleanupEm->remove($testAdmin);
                    $removed = true;
                }
            }
            if ($removed) {
                $cleanupEm->flush();
            }
        }
    }
}
