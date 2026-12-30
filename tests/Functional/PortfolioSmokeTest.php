<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Project;
use App\Enum\ProjectCategory;
use App\Enum\ProjectTemplate;
use App\Repository\ContactMessageRepository;
use App\Repository\ProjectRepository;
use App\Service\ContactFormGuard;
use App\Service\ProjectSeeder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

final class PortfolioSmokeTest extends WebTestCase
{
    private const ROUTES = [
        '/',
        '/en-cuisine',
        '/a-la-carte',
        '/a-la-carte?categorie=universitaire',
        '/a-la-carte?categorie=entreprise',
        '/a-la-carte/couverture-comme-la-nonna',
        '/a-la-carte/pub-caudalie',
        '/a-la-carte/magazine-vogue-france',
        '/a-la-carte/ecosysteme-digital-granola',
        '/a-la-carte/bande-annonce-babysitting',
        '/a-la-carte/communication-digitale-spa',
        '/le-parcours',
        '/la-reservation',
        '/mentions-legales',
    ];

    public function testAllPagesReturn200WithStrictCspNoPlaintextContactsAndNoStage2027(): void
    {
        $client = static::createClient();
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        $checkedInternalUrls = [];
        $checkedAssets = [];

        foreach (self::ROUTES as $uri) {
            $crawler = $client->request('GET', $uri);
            $response = $client->getResponse();
            self::assertResponseIsSuccessful("La route {$uri} devrait répondre 200.");

            // En-têtes HTTP de sécurité obligatoires + CSP stricte 100% 'self' (scripts, polices locales et médias)
            $csp = (string) $response->headers->get('Content-Security-Policy');
            self::assertStringContainsString("script-src 'self'", $csp, "CSP script-src 'self' manquante sur {$uri}.");
            self::assertStringContainsString("font-src 'self'", $csp, "CSP font-src 'self' manquante sur {$uri}.");
            self::assertStringContainsString("media-src 'self'", $csp, "CSP media-src 'self' manquante sur {$uri}.");
            self::assertStringNotContainsString('fonts.googleapis.com', $csp, "Domaine Google Fonts résiduel dans la CSP sur {$uri}.");
            self::assertStringNotContainsString('fonts.gstatic.com', $csp, "Domaine fonts.gstatic.com résiduel dans la CSP sur {$uri}.");
            self::assertStringContainsString("frame-ancestors 'self'", $csp, "frame-ancestors 'self' manquant sur {$uri}.");
            self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'), "X-Content-Type-Options manquant sur {$uri}.");
            self::assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'), "X-Frame-Options SAMEORIGIN manquant sur {$uri}.");
            self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'), "Referrer-Policy manquant sur {$uri}.");
            self::assertSame('same-origin', $response->headers->get('Cross-Origin-Opener-Policy'), "COOP manquant sur {$uri}.");
            self::assertSame('same-origin', $response->headers->get('Cross-Origin-Resource-Policy'), "CORP manquant sur {$uri}.");
            self::assertNotEmpty($response->headers->get('Permissions-Policy'), "Permissions-Policy manquante sur {$uri}.");

            self::assertSame(1, $crawler->filter('link[rel="canonical"]')->count(), "Balise canonical manquante sur {$uri}.");
            $metaDesc = trim((string) $crawler->filter('meta[name="description"]')->attr('content'));
            self::assertLessThanOrEqual(160, mb_strlen($metaDesc), "meta description > 160 car. sur {$uri} (" . mb_strlen($metaDesc) . ').');
            self::assertSame(1, $crawler->filter('link[rel="icon"][href="/favicon.svg"]')->count(), "favicon.svg manquant sur {$uri}.");
            self::assertSame(1, $crawler->filter('link[rel="apple-touch-icon"][href="/apple-touch-icon.png"]')->count(), "apple-touch-icon.png manquant sur {$uri}.");
            self::assertSame(1, $crawler->filter('script[type="module"][src^="/assets/app-"]')->count(), "app.js module manquant sur {$uri}.");
            self::assertGreaterThanOrEqual(1, $crawler->filter('noscript.protected-contact__noscript')->count(), "Fallback noscript manquant sur {$uri}.");

            $html = (string) $response->getContent();

            // Polices 100 % auto-hébergées : zéro requête externe Google Fonts
            self::assertStringNotContainsString('fonts.googleapis.com', $html, "Lien Google Fonts détecté sur {$uri}.");
            self::assertStringNotContainsString('fonts.gstatic.com', $html, "Lien fonts.gstatic.com détecté sur {$uri}.");
            if ($uri === '/mentions-legales') {
                self::assertStringNotContainsString('style="', $html, 'Aucun attribut style inline ne doit subsister sur /mentions-legales.');
            }

            // 100 % des balises <img> doivent déclarer width et height numériques explicites (zéro CLS)
            foreach ($crawler->filter('img') as $imgNode) {
                $w = $imgNode->getAttribute('width');
                $h = $imgNode->getAttribute('height');
                $src = $imgNode->getAttribute('src');
                self::assertMatchesRegularExpression('/^[1-9]\d*$/', $w, "width manquant ou invalide sur {$src} ({$uri}).");
                self::assertMatchesRegularExpression('/^[1-9]\d*$/', $h, "height manquant ou invalide sur {$src} ({$uri}).");
            }

            // Bug JS/CSP définitivement éliminé : aucun importmap data:application/javascript ni script CDN externe
            self::assertStringNotContainsString('data:application/javascript', $html, "Importmap data: détecté sur {$uri}.");
            self::assertStringNotContainsString('cdn.jsdelivr.net', $html, "CDN externe jsdelivr détecté sur {$uri}.");
            self::assertStringNotContainsString('unpkg.com', $html, "CDN externe unpkg détecté sur {$uri}.");
            self::assertStringNotContainsString('cdnjs.cloudflare.com', $html, "CDN externe cdnjs détecté sur {$uri}.");

            // Anti-scraping strict : AUCUNE coordonnée en clair dans le HTML
            self::assertStringNotContainsStringIgnoringCase('chopardclara', $html, "E-mail en clair détecté sur {$uri}.");
            self::assertStringNotContainsStringIgnoringCase('@gmail.com', $html, "Domaine e-mail en clair détecté sur {$uri}.");
            self::assertStringNotContainsString('07 71 82 91 48', $html, "Téléphone en clair détecté sur {$uri}.");
            self::assertStringNotContainsString('0771829148', $html, "Téléphone brut détecté sur {$uri}.");
            self::assertStringNotContainsStringIgnoringCase('mailto:', $html, "Lien mailto: en clair détecté sur {$uri}.");
            self::assertStringNotContainsStringIgnoringCase('tel:', $html, "Lien tel: en clair détecté sur {$uri}.");

            // Statut mis à jour : PLUS de recherche de stage 2027, PLUS Athol Architecture
            self::assertStringNotContainsStringIgnoringCase('19 avril', $html, "Ancienne date de stage détectée sur {$uri}.");
            self::assertStringNotContainsStringIgnoringCase('13 juin 2027', $html, "Ancienne date de stage détectée sur {$uri}.");
            self::assertStringNotContainsStringIgnoringCase('recherche de stage', $html, "Mention recherche de stage détectée sur {$uri}.");
            self::assertStringNotContainsStringIgnoringCase('recherche d’un stage', $html, "Mention recherche de stage détectée sur {$uri}.");
            self::assertStringNotContainsStringIgnoringCase('Athol', $html, "Référence supprimée Athol Architecture détectée sur {$uri}.");

            // Nomenclature professionnelle & zéro texte de remplissage / fuite
            self::assertStringNotContainsStringIgnoringCase('Projets Pros', $html);
            self::assertStringNotContainsStringIgnoringCase('Projets Persos', $html);
            self::assertStringNotContainsStringIgnoringCase('projet fictif', $html);
            self::assertStringNotContainsStringIgnoringCase('pas de résultat', $html);
            self::assertStringNotContainsStringIgnoringCase('Billiotte', $html, "Référence hors-sujet Billiotte détectée sur {$uri}.");
            self::assertStringNotContainsString('—', $html, "Tiret cadratin résiduel détecté sur {$uri}.");
            foreach (['sublimer', 'conjuguer', 'emblématique', 'rituel immuable', 'discipline joyeuse', 'porteuse de sens', 'rigueur analytique', 'territoire visuel', 'impact concret', 'immersion'] as $cliche) {
                self::assertStringNotContainsStringIgnoringCase($cliche, $html, "Cliché IA « {$cliche} » détecté sur {$uri}.");
            }
            self::assertStringNotContainsStringIgnoringCase('lorem', $html);
            self::assertStringNotContainsStringIgnoringCase('ipsum', $html);
            self::assertStringNotContainsString('TODO', $html);
            self::assertStringNotContainsString('FIXME', $html);
            self::assertStringNotContainsStringIgnoringCase('Lyon / France', $html);
            self::assertStringNotContainsStringIgnoringCase('Jjbcmou', $html);
            self::assertStringNotContainsString('C:\\', $html);
            self::assertStringNotContainsString('public/uploads/', $html);
            self::assertStringNotContainsString('.prproj', $html);

            // Header & footer communs
            self::assertSame(1, $crawler->filter('header.site-header')->count());
            self::assertSame(1, $crawler->filter('footer.site-footer')->count());
            self::assertSame(5, $crawler->filter('header nav.site-nav a')->count());
            self::assertSame(1, $crawler->filter('button[data-nav-toggle][aria-expanded="false"]')->count(), "Le bouton burger mobile doit démarrer fermé sur {$uri}.");
            self::assertStringContainsString('Mentions légales', $crawler->filter('footer.site-footer')->text());

            foreach ($crawler->filter('a[href]') as $node) {
                $href = $node->getAttribute('href');
                if ($href === '' || str_starts_with($href, '#')) {
                    continue;
                }
                if (str_starts_with($href, '/assets/')) {
                    $checkedAssets[$href] = true;
                    continue;
                }
                if (str_starts_with($href, '/')) {
                    $checkedInternalUrls[$href] = true;
                }
            }

            foreach ($crawler->filter('img[src], script[src], link[rel="stylesheet"][href]') as $el) {
                $src = $el->getAttribute('src') ?: $el->getAttribute('href');
                if (str_starts_with($src, '/')) {
                    $checkedAssets[$src] = true;
                }
            }
        }

        foreach (array_keys($checkedInternalUrls) as $href) {
            if ($href === '/telecharger-cv') {
                continue;
            }
            $client->request('GET', $href);
            self::assertResponseIsSuccessful("Le lien interne {$href} est cassé.");
        }

        foreach (array_keys($checkedAssets) as $src) {
            $pathOnly = (string) parse_url($src, PHP_URL_PATH);
            if ($pathOnly === '/theme-custom.css') {
                $client->request('GET', $src);
                self::assertResponseIsSuccessful('La route /theme-custom.css doit répondre 200.');
                self::assertStringContainsString('text/css', (string) $client->getResponse()->headers->get('Content-Type'));
                continue;
            }
            $publicPath = $projectDir . '/public' . $pathOnly;
            self::assertFileExists($publicPath, "L'asset compilé {$publicPath} (pour {$src}) est introuvable.");
            self::assertGreaterThan(50, filesize($publicPath), "L'asset {$src} semble vide.");
        }
    }

    public function testHstsHeaderIsSentOnlyOverHttps(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');
        self::assertNull($client->getResponse()->headers->get('Strict-Transport-Security'));

        $client->request('GET', '/', [], [], ['HTTPS' => 'on']);
        self::assertNotEmpty($client->getResponse()->headers->get('Strict-Transport-Security'));
    }

    public function testCvDownloadRouteServesPdfAttachment(): void
    {
        $client = static::createClient();
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        $newCv = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        $oldCv = $projectDir . '/public/documents/CV-Clara-Chopard-2027.pdf';

        self::assertFileExists($newCv);
        self::assertFileDoesNotExist($oldCv);
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($newCv, false, null, 0, 5));

        $client->request('GET', '/telecharger-cv');
        $response = $client->getResponse();
        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        self::assertStringContainsString('attachment', $disposition);
        self::assertStringContainsString('CV-Clara-Chopard.pdf', $disposition);
    }

    public function testDoctrineProjectsAreLoadedAndThematicallyConsistent(): void
    {
        $client = static::createClient();

        /** @var ProjectRepository $repo */
        $repo = self::getContainer()->get(ProjectRepository::class);
        self::assertCount(6, $repo->findPublished());

        // Page d'accueil : toutes les sections + navigation bas de page + bio-mosaic sans lazy + alternance sept. 2027
        $home = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $home->filter('header.site-header')->count());
        self::assertSame(1, $home->filter('section.hero')->count());
        self::assertSame(1, $home->filter('#bio-title')->count());
        self::assertSame(1, $home->filter('#a-la-carte-showcase')->count());
        self::assertSame(1, $home->filter('#skills-title')->count());
        self::assertSame(1, $home->filter('section.next-steps')->count());
        self::assertSame(4, $home->filter('.next-step-card')->count());
        self::assertSame(1, $home->filter('[data-back-to-top]')->count());
        self::assertSame(1, $home->filter('footer.site-footer')->count());
        self::assertSame(1, $home->filter('[data-anim="bio-mosaic"]')->count());
        self::assertSame(0, $home->filter('.bio-mosaic img[loading="lazy"]')->count(), 'Les 3 photos de la mosaïque bio ne doivent pas utiliser loading="lazy".');
        self::assertStringContainsString('septembre 2027', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('Spot publicitaire Caudalie', (string) $client->getResponse()->getContent());

        self::assertSame(1, $home->filter('[data-carte-story]')->count());
        self::assertSame(1, $home->filter('[data-story-backdrop]')->count());
        self::assertSame(1, $home->filter('.hero__scroll-cue')->count());
        self::assertSame(6, $home->filter('.home-project-card')->count());
        self::assertSame(6, $home->filter('.home-project-card[data-bg-rgb]')->count());
        self::assertSame(6, $home->filter('[data-story-jump]')->count());
        self::assertSame(1, $home->filter('.carte-story__header')->count());
        self::assertSame(0, $home->filter('[data-story-counter]')->count(), 'Le compteur 01 / 06 doit être supprimé.');
        self::assertSame(0, $home->filter('[data-story-progress]')->count(), 'La barre de progression centrale doit être supprimée.');
        self::assertSame(6, $home->filter('.carte-story__caption')->count());
        self::assertSame(6, $home->filter('.carte-story__dot[data-story-jump]')->count());
        self::assertSame('', trim($home->filter('.carte-story__rail')->text()), 'Le rail inférieur ne doit révéler aucun nom de projet.');
        self::assertSame(1, $home->filter('[data-story-prev]')->count());
        self::assertSame(1, $home->filter('[data-story-next]')->count());
        self::assertSame(1, $home->filter('[data-carte-mobile-swiper]')->count());

        // Scrollytelling CSS : plein viewport 100dvh, colonne média confinée, zéro deck/peek ni noms en bas
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        $scrollyCss = (string) file_get_contents($projectDir . '/assets/styles/scrollytelling.css');
        self::assertStringContainsString('100dvh', $scrollyCss);
        self::assertStringNotContainsString('820px', $scrollyCss);
        self::assertStringNotContainsString('840px', $scrollyCss);
        self::assertStringNotContainsString('.is-done', $scrollyCss);
        self::assertStringNotContainsString('.is-peek', $scrollyCss);
        self::assertStringNotContainsString('.carte-story__step-fill', $scrollyCss);
        self::assertStringContainsString('overflow: hidden;', $scrollyCss);
        self::assertStringContainsString('.carte-story__dot', $scrollyCss);

        // Qualité HD des visuels éditoriaux & gastronomiques (tous >= 1200px de large)
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        $hdAssets = [
            'assets/images/gastronomie/menu-editorial.jpg',
            'assets/images/gastronomie/tarte-meringuee.jpg',
            'assets/images/gastronomie/assiette-dressage.jpg',
            'assets/images/gastronomie/plat-epices.jpg',
            'assets/images/projets/caudalie-poster.jpg',
        ];
        foreach ($hdAssets as $rel) {
            $full = $projectDir . '/' . $rel;
            self::assertFileExists($full, "Visuel HD manquant : {$rel}");
            $size = @getimagesize($full);
            self::assertIsArray($size, "Impossible de lire les dimensions de {$rel}");
            self::assertGreaterThanOrEqual(1200, $size[0], "Le visuel {$rel} doit mesurer au moins 1200px de large (actuel : {$size[0]}px).");
        }

        // Vogue France : édition mode pure (1 seule couverture, sans page accessoires)
        $vogue = $client->request('GET', '/a-la-carte/magazine-vogue-france');
        self::assertResponseIsSuccessful();
        $vogueBody = $vogue->filter('main')->text();
        self::assertStringNotContainsStringIgnoringCase('épicerie', $vogueBody);
        self::assertStringNotContainsStringIgnoringCase('gastronomie', $vogueBody);
        self::assertStringNotContainsStringIgnoringCase('billiotte', $vogueBody);
        self::assertStringNotContainsStringIgnoringCase('accessoires', $vogueBody);
        self::assertStringNotContainsStringIgnoringCase('vogue-accessoires', (string) $client->getResponse()->getContent());
        self::assertSame(1, $vogue->filter('[data-project-main-swiper] .swiper-slide')->count());
        self::assertSame(0, $vogue->filter('[data-project-prev]')->count());
        self::assertSame(0, $vogue->filter('[data-project-thumb]')->count());
        self::assertSame(2, $vogue->filter('.tool-badge')->count());
        self::assertStringContainsString('Hiérarchie typographique', $vogueBody);

        // Granola : carrousel natif (2 slides, flèches < / > et miniatures cliquables) + outils & compétences
        $granola = $client->request('GET', '/a-la-carte/ecosysteme-digital-granola');
        self::assertResponseIsSuccessful();
        self::assertSame(2, $granola->filter('[data-project-main-swiper] .swiper-slide')->count());
        self::assertSame(1, $granola->filter('[data-project-prev]')->count());
        self::assertSame(1, $granola->filter('[data-project-next]')->count());
        self::assertSame(2, $granola->filter('button[data-project-thumb]')->count());
        self::assertStringContainsString('Canva (maquettes)', $granola->filter('main')->text());
        self::assertStringContainsString('Maquettage UI/UX', $granola->filter('main')->text());

        // Caudalie : lecteur vidéo HTML5 <video> conservé + mention LinkedIn + semaine vidéo
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        $videoPath = $projectDir . '/public/uploads/projets/pub-caudalie.mp4';
        self::assertFileExists($videoPath);
        $videoSize = filesize($videoPath);
        self::assertGreaterThan(100 * 1024, $videoSize, 'La vidéo Caudalie compressée semble anormalement petite.');
        self::assertLessThan(15 * 1024 * 1024, $videoSize, 'La vidéo Caudalie devrait être compressée sous 15 Mo.');

        $caudalie = $client->request('GET', '/a-la-carte/pub-caudalie');
        self::assertResponseIsSuccessful();
        $videoSource = $caudalie->filter('video source[type="video/mp4"]');
        self::assertSame(1, $videoSource->count());
        self::assertStringStartsWith('/uploads/projets/pub-caudalie', (string) $videoSource->attr('src'));
        $caudalieBody = $caudalie->filter('main')->text();
        self::assertStringNotContainsStringIgnoringCase('gastronomie', $caudalieBody);
        self::assertStringContainsString('semaine vidéo', $caudalieBody);
        self::assertStringContainsString('LinkedIn', $caudalieBody);
        self::assertStringContainsString('Smartphone (réglages caméra et retouche)', $caudalieBody);
        self::assertStringContainsString('Conception-rédaction publicitaire', $caudalieBody);
        self::assertStringNotContainsString('Photoshop', $caudalie->filter('.tools-grid')->text());
        self::assertStringNotContainsString('Direction artistique', $caudalie->filter('.tools-grid')->text());

        // Flipbook Comme la Nonna (4 feuillets = 8 faces + variante vichy + date 2026 + compétences)
        $nonna = $client->request('GET', '/a-la-carte/couverture-comme-la-nonna');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $nonna->filter('[data-flipbook]')->count());
        self::assertSame(4, $nonna->filter('.flipbook-sheet')->count());
        self::assertSame(8, $nonna->filter('.flipbook-mobile__page')->count());
        self::assertSame(1, $nonna->filter('.variant-card')->count());
        self::assertStringContainsString('2026', $nonna->filter('.book-page-header__meta')->text());
        self::assertStringNotContainsString('2025-2026', $nonna->filter('.book-page-header__meta')->text());
        self::assertStringContainsString('Typographie', $nonna->filter('main')->text());

        // Babysitting : vidéo MP4 intégrée + Premiere Pro uniquement + compétences
        $babysittingVideo = $projectDir . '/public/uploads/projets/babysitting-bande-annonce.mp4';
        self::assertFileExists($babysittingVideo);
        self::assertLessThan(20 * 1024 * 1024, filesize($babysittingVideo), 'La vidéo Babysitting compressée devrait rester sous 20 Mo.');
        $trailer = $client->request('GET', '/a-la-carte/bande-annonce-babysitting');
        self::assertResponseIsSuccessful();
        $trailerSource = $trailer->filter('video source[type="video/mp4"]');
        self::assertSame(1, $trailerSource->count());
        self::assertStringStartsWith('/uploads/projets/babysitting-bande-annonce', (string) $trailerSource->attr('src'));
        self::assertGreaterThanOrEqual(7, $trailer->filter('.audio-track')->count());
        self::assertSame(1, $trailer->filter('.tool-badge')->count());
        self::assertStringContainsString('Premiere Pro', $trailer->filter('.tools-grid')->text());
        self::assertStringContainsString('Détournement de genre (recut)', $trailer->filter('main')->text());
        self::assertStringNotContainsStringIgnoringCase('gastronomie', $trailer->filter('main')->text());

        // SPA de Strasbourg : 1 seul visuel, zéro YouTube, 4 missions réelles + compétences
        $spa = $client->request('GET', '/a-la-carte/communication-digitale-spa');
        self::assertResponseIsSuccessful();
        $spaBody = $spa->filter('main')->text();
        self::assertStringNotContainsStringIgnoringCase('youtube', $spaBody);
        self::assertSame(1, $spa->filter('[data-project-main-swiper] .swiper-slide')->count());
        self::assertSame(0, $spa->filter('[data-project-thumb]')->count());
        self::assertStringContainsString('élections municipales', $spaBody);
        self::assertStringContainsString('TikTok', $spaBody);
        self::assertStringContainsString('diaporamas', $spaBody);
        self::assertStringContainsString('Canva', $spaBody);
        self::assertStringContainsString('Marketing sur les réseaux sociaux', $spaBody);
    }

    public function testTraditionalMockupVisualElementsAndFilters(): void
    {
        $client = static::createClient();

        $about = $client->request('GET', '/en-cuisine');
        self::assertResponseIsSuccessful();
        self::assertSame(3, $about->filter('.shelf-svg[data-svg-draw]')->count());
        self::assertSame(1, $about->filter('[data-anim="hats-grid"]')->count());
        self::assertSame(1, $about->filter('[data-anim="shelf-showcase"]')->count());
        self::assertStringContainsString('septembre 2027', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('Niveau B2', $about->filter('.language-list')->text());
        self::assertStringContainsString('Niveau B1', $about->filter('.language-list')->text());

        // /a-la-carte : les 6 fiches sont présentes dans le DOM pour le filtrage fluide sans rechargement,
        // et seules les fiches correspondant au filtre actif sont visibles (sans attribut hidden).
        $carteAll = $client->request('GET', '/a-la-carte');
        self::assertSame(1, $carteAll->filter('[data-filter-bar]')->count());
        self::assertSame(6, $carteAll->filter('article.recipe-row')->count());
        self::assertSame(6, $carteAll->filter('article.recipe-row:not([hidden])')->count());
        self::assertSame(2, $carteAll->filter('.washi-tape')->count());

        $carteUniv = $client->request('GET', '/a-la-carte?categorie=universitaire');
        self::assertSame(6, $carteUniv->filter('article.recipe-row')->count());
        self::assertSame(5, $carteUniv->filter('article.recipe-row:not([hidden])')->count());

        $carteEnt = $client->request('GET', '/a-la-carte?categorie=entreprise');
        self::assertSame(6, $carteEnt->filter('article.recipe-row')->count());
        self::assertSame(1, $carteEnt->filter('article.recipe-row:not([hidden])')->count());

        // Zéro pastille flottante .corner-badge chevauchant une image sur / et /a-la-carte
        $home = $client->request('GET', '/');
        self::assertSame(0, $home->filter('.corner-badge')->count());
        self::assertSame(3, $home->filter('[data-bio-parallax]')->count());
        self::assertSame(0, $carteAll->filter('.corner-badge')->count());

        // Catégorie inexistante ou vide -> repli propre sur les 6 réalisations visibles
        $carteInvalid = $client->request('GET', '/a-la-carte?categorie=invalide');
        self::assertSame(6, $carteInvalid->filter('article.recipe-row:not([hidden])')->count());
        $carteEmpty = $client->request('GET', '/a-la-carte?categorie=personnel');
        self::assertSame(6, $carteEmpty->filter('article.recipe-row:not([hidden])')->count());

        // Navigation inter-projets (.project-pager) présente sur les 4 gabarits détail + zéro inline width/display sur Vogue
        foreach ([
            '/a-la-carte/couverture-comme-la-nonna',
            '/a-la-carte/communication-digitale-spa',
            '/a-la-carte/magazine-vogue-france',
            '/a-la-carte/pub-caudalie',
        ] as $detailUrl) {
            $detail = $client->request('GET', $detailUrl);
            self::assertResponseIsSuccessful();
            self::assertSame(1, $detail->filter('.project-pager')->count(), "Pagination inter-projets manquante sur {$detailUrl}.");
            self::assertSame(1, $detail->filter('[data-reading-progress]')->count(), "Barre de progression de lecture manquante sur {$detailUrl}.");
            self::assertSame(1, $detail->filter('meta[property="og:image"]')->count(), "Balise og:image manquante sur {$detailUrl}.");
        }
        $client->request('GET', '/a-la-carte/magazine-vogue-france');
        $vogueHtml = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('style="width: 100%; display: block;"', $vogueHtml);

        $journey = $client->request('GET', '/le-parcours');
        self::assertSame(2, $journey->filter('.quote-mark')->count());
        self::assertSame(4, $journey->filter('.glance-step')->count());
        self::assertSame(4, $journey->filter('[data-timeline-track]')->count());
        self::assertSame(1, $journey->filter('[data-anim="highlight-exp"]')->count());
        self::assertSame(1, $journey->filter('[data-anim="glance-band"]')->count());
        $journeyHtml = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsStringIgnoringCase('youtube', $journeyHtml);
        self::assertStringContainsString('Stage en communication', $journeyHtml);
        self::assertStringContainsString('Bénévolat', $journeyHtml);
        self::assertStringContainsString('Bénévole JPO', $journeyHtml);
        self::assertStringContainsString('Bénévole SPA', $journeyHtml);
        self::assertStringContainsString('Team JPO', $journeyHtml);
        self::assertStringContainsString('Septembre 2026 – Septembre 2027', $journeyHtml);
        self::assertStringContainsString('Jacques Bockel', $journeyHtml);
        self::assertStringContainsString('Stage à venir · 2027', $journeyHtml);
        self::assertSame(1, $journey->filter('.highlight-collage__main')->count());
        self::assertSame(0, $journey->filter('.highlight-collage__sub')->count());
        self::assertStringContainsString('Super U', $journeyHtml);
        self::assertStringContainsString('Truchtersheim', $journeyHtml);
        self::assertStringContainsString('Extra en poissonnerie', $journeyHtml);
        self::assertStringContainsString('Août 2026', $journeyHtml);
        self::assertStringContainsString('Étés 2025 – 2026', $journeyHtml);
        self::assertStringContainsString('Sept. 2027', $journeyHtml);
        self::assertSame(25, $journey->filter('.journey-entry__skill')->count());
        self::assertSame(1, $journey->filter('.badge--upcoming')->count());

        $contact = $client->request('GET', '/la-reservation');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('septembre 2027', (string) $client->getResponse()->getContent());

        // Photos locales Parcours présentes & non vides + photo vrac supprimée de la racine
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertFileDoesNotExist($projectDir . '/unnamed (2).jpg');
        foreach ([
            'assets/images/parcours/spa-strasbourg.jpg',
            'assets/images/parcours/jacques-bockel-monswiller.jpg',
            'assets/images/parcours/team-jpo.jpg',
            'assets/images/parcours/hotel-clapclap.jpg',
            'assets/images/parcours/super-u-poissonnerie.jpg',
            'assets/images/parcours/auchan-marlenheim.jpg',
            'assets/images/parcours/babysitting.jpg',
        ] as $rel) {
            self::assertFileExists($projectDir . '/' . $rel);
            self::assertGreaterThan(20 * 1024, filesize($projectDir . '/' . $rel), "Image Parcours trop légère : {$rel}");
        }

        // Vérification du module animations.css (progressive enhancement, respect des choix écartés)
        $animCss = (string) file_get_contents($projectDir . '/assets/styles/animations.css');
        self::assertStringContainsString('html.js-anim', $animCss);
        self::assertStringContainsString('prefers-reduced-motion: no-preference', $animCss);
        self::assertStringNotContainsString('.menu-form-card__cutlery', $animCss);
        self::assertStringNotContainsString('footer.site-footer', $animCss);
        self::assertStringNotContainsString('.skills-list__item:hover', $animCss);
    }

    public function testSitemapAndOpenGraphTags(): void
    {
        $client = static::createClient();

        $home = $client->request('GET', '/', [], [], [
            'HTTPS' => 'on',
            'HTTP_HOST' => 'portfolio.chopard-clara.fr',
        ]);
        self::assertSame(1, $home->filter('meta[property="og:title"]')->count());
        self::assertSame(1, $home->filter('meta[property="og:image"]')->count());
        self::assertSame(1, $home->filter('meta[name="twitter:card"]')->count());

        $homeJsonLd = $home->filter('script[type="application/ld+json"]');
        self::assertSame(1, $homeJsonLd->count());
        $graphData = json_decode($homeJsonLd->text(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('https://schema.org', $graphData['@context']);
        self::assertArrayHasKey('@graph', $graphData);

        $schemasByType = [];
        foreach ($graphData['@graph'] as $node) {
            $schemasByType[$node['@type']] = $node;
        }
        self::assertArrayHasKey('WebSite', $schemasByType);
        self::assertArrayHasKey('Person', $schemasByType);

        $websiteData = $schemasByType['WebSite'];
        self::assertSame('Portfolio Clara Chopard', $websiteData['name']);
        self::assertSame(['Chopard Clara', 'Portfolio Chopard Clara'], $websiteData['alternateName']);
        self::assertSame('https://portfolio.chopard-clara.fr/', $websiteData['url']);
        self::assertSame('fr-FR', $websiteData['inLanguage']);

        $personData = $schemasByType['Person'];
        self::assertSame('Clara Chopard', $personData['name']);
        self::assertSame('Chopard Clara', $personData['alternateName']);
        self::assertSame('https://portfolio.chopard-clara.fr/', $personData['url']);
        self::assertContains('https://www.linkedin.com/in/clara-chopard/', $personData['sameAs']);
        self::assertNotEmpty($personData['jobTitle']);
        self::assertSame('Besançon / Strasbourg', $personData['address']['addressLocality']);
        self::assertSame('FR', $personData['address']['addressCountry']);
        self::assertArrayNotHasKey('email', $personData);
        self::assertArrayNotHasKey('telephone', $personData);

        $book = $client->request('GET', '/a-la-carte/couverture-comme-la-nonna');
        $bookJsonLd = $book->filter('script[type="application/ld+json"]');
        self::assertSame(2, $bookJsonLd->count());
        $workData = json_decode($bookJsonLd->eq(0)->text(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('CreativeWork', $workData['@type']);
        if (isset($workData['dateCreated'])) {
            self::assertMatchesRegularExpression('/^\d{4}$/', (string) $workData['dateCreated']);
        }
        $breadcrumbData = json_decode($bookJsonLd->eq(1)->text(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('BreadcrumbList', $breadcrumbData['@type']);
        self::assertCount(3, $breadcrumbData['itemListElement']);

        $client->request('GET', '/sitemap.xml', [], [], [
            'HTTPS' => 'on',
            'HTTP_HOST' => 'portfolio.chopard-clara.fr',
        ]);
        $response = $client->getResponse();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));
        $xml = (string) $response->getContent();
        self::assertStringContainsString('<lastmod>', $xml);

        $parsedSitemap = simplexml_load_string($xml);
        self::assertNotFalse($parsedSitemap, 'sitemap.xml doit être un XML valide.');
        self::assertCount(12, $parsedSitemap->url);
        foreach ($parsedSitemap->url as $urlEntry) {
            $loc = (string) $urlEntry->loc;
            self::assertStringStartsWith('https://portfolio.chopard-clara.fr/', $loc);
            self::assertStringNotContainsString('/admin', $loc);
        }

        foreach (['/en-cuisine', '/a-la-carte', '/le-parcours', '/la-reservation', '/mentions-legales', 'couverture-comme-la-nonna', 'pub-caudalie', 'magazine-vogue-france', 'ecosysteme-digital-granola', 'bande-annonce-babysitting', 'communication-digitale-spa'] as $needle) {
            self::assertStringContainsString($needle, $xml, "Entrée manquante dans sitemap.xml : {$needle}");
        }
    }

    public function testLinkedInAnd404Security(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/la-reservation');
        $linkedIn = $crawler->filter('a[href="https://www.linkedin.com/in/clara-chopard/"]');
        self::assertGreaterThanOrEqual(1, $linkedIn->count());
        self::assertSame('_blank', $linkedIn->attr('target'));

        $client->request('GET', '/a-la-carte/projet-inexistant');
        self::assertResponseStatusCodeSame(404);
        $errResp = $client->getResponse();
        self::assertStringContainsString("script-src 'self'", (string) $errResp->headers->get('Content-Security-Policy'));
        self::assertSame('same-origin', $errResp->headers->get('Cross-Origin-Opener-Policy'));
        self::assertSame('same-origin', $errResp->headers->get('Cross-Origin-Resource-Policy'));
        self::assertSame('SAMEORIGIN', $errResp->headers->get('X-Frame-Options'));

        $client->request('GET', '/a-la-carte/..%2F..%2Fetc%2Fpasswd');
        self::assertResponseStatusCodeSame(404);
    }

    public function testContactFormHoneypotBlocksBotWithoutPersistingOrEmailing(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.3.0.10']);
        $crawler = $client->request('GET', '/la-reservation');

        /** @var ContactMessageRepository $msgRepo */
        $msgRepo = self::getContainer()->get(ContactMessageRepository::class);
        $before = count($msgRepo->findAll());

        $form = $crawler->selectButton('Envoyer la réservation')->form([
            'contact[fullName]' => 'Bot Spammer',
            'contact[email]' => 'bot@spam.example',
            'contact[subject]' => 'Spam automatique',
            'contact[message]' => 'Message envoyé automatiquement par un robot.',
            'contact[website]' => 'https://spam-site.example',
        ]);
        $form['contact[rgpdConsent]']->tick();

        $client->submit($form);
        self::assertResponseRedirects('/la-reservation');
        self::assertEmailCount(0);
        self::assertCount($before, $msgRepo->findAll());
    }

    public function testContactFormRejectsInstantSubmissionAndMissingRgpd(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.3.0.11']);
        $crawler = $client->request('GET', '/la-reservation');

        self::assertSame(1, $crawler->filter('form[data-contact-form]')->count());
        self::assertSame(1, $crawler->filter('[data-rgpd-box]:not(.is-error)')->count());
        self::assertSame(1, $crawler->filter('[data-rgpd-error][hidden]')->count());
        $subjectField = $crawler->filter('#contact_subject');
        self::assertSame(1, $subjectField->closest('.form-field--full')->count(), 'Le champ Objet du message doit être pleine largeur.');
        self::assertStringNotContainsString('—', (string) $subjectField->attr('placeholder'));

        $instant = $crawler->selectButton('Envoyer la réservation')->form([
            'contact[fullName]' => 'Camille Laurent',
            'contact[email]' => 'camille@maison-exemple.fr',
            'contact[subject]' => 'Échange créatif',
            'contact[message]' => 'Bonjour Clara, votre portfolio nous a beaucoup plu.',
        ]);
        $instant['contact[rgpdConsent]']->tick();
        $client->submit($instant);
        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);

        /** @var ContactFormGuard $guard */
        $guard = self::getContainer()->get(ContactFormGuard::class);
        $past = $guard->createTimestampToken(time() - 10);

        $noRgpd = $crawler->selectButton('Envoyer la réservation')->form([
            'contact[fullName]' => 'Camille Laurent',
            'contact[email]' => 'camille@maison-exemple.fr',
            'contact[subject]' => 'Échange créatif',
            'contact[message]' => 'Bonjour Clara, votre portfolio nous a beaucoup plu.',
            'contact[issuedAt]' => $past['ts'],
            'contact[issuedSig]' => $past['sig'],
        ]);
        $crawlerAfter = $client->submit($noRgpd);
        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        self::assertSame(1, $crawlerAfter->filter('.rgpd-box.is-error')->count());
        self::assertSame(1, $crawlerAfter->filter('[data-rgpd-checkbox][aria-invalid="true"]')->count());
        self::assertSame(1, $crawlerAfter->filter('[data-rgpd-error]:not([hidden])')->count());
        self::assertSame(1, $crawlerAfter->filter('[data-contact-error-banner][hidden]')->count());
        self::assertStringContainsString('Veuillez cocher cette case pour accepter', $crawlerAfter->filter('[data-rgpd-error]')->text());
        self::assertSame(
            1,
            substr_count((string) $client->getResponse()->getContent(), 'Veuillez cocher cette case pour accepter'),
            'L’erreur RGPD ne doit apparaître qu’une seule fois dans la réponse HTML.'
        );
    }

    public function testContactFormShowsErrorBannerWhenMessageTooShort(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.3.0.15']);
        $crawler = $client->request('GET', '/la-reservation');

        self::assertSame(1, $crawler->filter('[data-contact-error-banner][hidden]')->count());

        /** @var ContactFormGuard $guard */
        $guard = self::getContainer()->get(ContactFormGuard::class);
        $past = $guard->createTimestampToken(time() - 10);

        $shortForm = $crawler->selectButton('Envoyer la réservation')->form([
            'contact[fullName]' => 'Camille Laurent',
            'contact[email]' => 'camille@maison-exemple.fr',
            'contact[subject]' => 'Question rapide',
            'contact[message]' => 'bonjour',
            'contact[issuedAt]' => $past['ts'],
            'contact[issuedSig]' => $past['sig'],
        ]);
        $shortForm['contact[rgpdConsent]']->tick();

        $crawlerAfter = $client->submit($shortForm);
        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        $banner = $crawlerAfter->filter('[data-contact-error-banner]:not([hidden]) .flash--error');
        self::assertSame(1, $banner->count());
        self::assertStringContainsString('Votre message doit comporter au moins 10 caractères.', $banner->text());
        self::assertSame(0, $crawlerAfter->filter('#err-message')->count());
        self::assertSame(1, $crawlerAfter->filter('textarea[name="contact[message]"][aria-invalid="true"]')->count());
        self::assertSame(
            1,
            substr_count((string) $client->getResponse()->getContent(), 'Votre message doit comporter au moins 10 caractères.'),
            'Le message d’erreur ne doit apparaître qu’une seule fois (dans le bandeau supérieur).'
        );
    }

    public function testContactFormPersistsMessageInDatabaseAndSendsEmail(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.3.0.12']);
        $crawler = $client->request('GET', '/la-reservation');

        /** @var ContactMessageRepository $msgRepo */
        $msgRepo = self::getContainer()->get(ContactMessageRepository::class);
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $beforeIds = array_map(static fn ($m): ?int => $m->getId(), $msgRepo->findAll());
        $before = count($beforeIds);

        try {
            /** @var ContactFormGuard $guard */
            $guard = self::getContainer()->get(ContactFormGuard::class);
            $past = $guard->createTimestampToken(time() - 10);

            $form = $crawler->selectButton('Envoyer la réservation')->form([
                'contact[fullName]' => 'Camille Laurent',
                'contact[email]' => 'camille@maison-exemple.fr',
                'contact[company]' => 'Studio Exemple',
                'contact[subject]' => 'Collaboration direction artistique',
                'contact[message]' => 'Bonjour Clara, nous souhaiterions échanger autour d’une collaboration éditoriale.',
                'contact[issuedAt]' => $past['ts'],
                'contact[issuedSig]' => $past['sig'],
            ]);
            $form['contact[rgpdConsent]']->tick();

            $client->submit($form);
            self::assertResponseRedirects('/la-reservation');
            self::assertEmailCount(1);

            $email = self::getMailerMessage();
            self::assertNotNull($email);
            self::assertSame('no-reply@chopard-clara.fr', $email->getFrom()[0]->getAddress());
            self::assertSame('chopardclara@gmail.com', $email->getTo()[0]->getAddress());
            self::assertSame('camille@maison-exemple.fr', $email->getReplyTo()[0]->getAddress());
            self::assertSame('Prise de Contact - Collaboration direction artistique', $email->getSubject());

            $htmlBody = (string) $email->getHtmlBody();
            self::assertStringContainsString('role="presentation"', $htmlBody);
            self::assertStringContainsString('bgcolor="#EFE6DE"', $htmlBody);
            self::assertStringContainsString('bgcolor="#FFFFFF"', $htmlBody);
            self::assertStringContainsString('bgcolor="#7A1C1C"', $htmlBody);
            self::assertStringContainsString('Camille Laurent', $htmlBody);
            self::assertStringContainsString('mailto:camille@maison-exemple.fr', $htmlBody);
            self::assertStringContainsString('Studio Exemple', $htmlBody);
            self::assertStringContainsString('Collaboration direction artistique', $htmlBody);
            self::assertStringContainsString('collaboration éditoriale.', $htmlBody);
            self::assertStringContainsString('mailto:camille@maison-exemple.fr?subject=Re%3A%20Prise%20de%20Contact%20-%20Collaboration%20direction%20artistique', $htmlBody);
            self::assertStringContainsString('RGPD', $htmlBody);
            self::assertStringContainsString('/admin/messages', $htmlBody);

            $textBody = (string) $email->getTextBody();
            self::assertStringContainsString('Camille Laurent', $textBody);
            self::assertStringContainsString('camille@maison-exemple.fr', $textBody);
            self::assertStringContainsString('Studio Exemple', $textBody);
            self::assertStringContainsString('Collaboration direction artistique', $textBody);
            self::assertStringContainsString('collaboration éditoriale.', $textBody);
            self::assertStringContainsString('RGPD', $textBody);
            self::assertStringContainsString('/admin/messages', $textBody);

            $messages = $msgRepo->findAll();
            self::assertCount($before + 1, $messages);
            $last = end($messages);
            self::assertSame('Collaboration direction artistique', $last->getSubject());
            self::assertTrue($last->isRgpdAccepted());

            $after = $client->followRedirect();
            self::assertStringContainsString('bien été enregistré', $after->filter('.flash--success')->text());
        } finally {
            foreach ($msgRepo->findAll() as $msg) {
                if (!in_array($msg->getId(), $beforeIds, true)) {
                    $em->remove($msg);
                }
            }
            $em->flush();
        }
    }

    public function testContactEmailEscapesXssAndPreservesLineBreaks(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.3.0.16']);
        $crawler = $client->request('GET', '/la-reservation');

        /** @var ContactMessageRepository $msgRepo */
        $msgRepo = self::getContainer()->get(ContactMessageRepository::class);
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $beforeIds = array_map(static fn ($m): ?int => $m->getId(), $msgRepo->findAll());

        try {
            /** @var ContactFormGuard $guard */
            $guard = self::getContainer()->get(ContactFormGuard::class);
            $past = $guard->createTimestampToken(time() - 10);

            $form = $crawler->selectButton('Envoyer la réservation')->form([
                'contact[fullName]' => 'Lucie Martin',
                'contact[email]' => 'lucie@maison-exemple.fr',
                'contact[subject]' => 'Test sécurité HTML',
                'contact[message]' => "<script>alert(\"xss\")</script>\nLigne suivante",
                'contact[issuedAt]' => $past['ts'],
                'contact[issuedSig]' => $past['sig'],
            ]);
            $form['contact[rgpdConsent]']->tick();

            $client->submit($form);
            self::assertResponseRedirects('/la-reservation');
            self::assertEmailCount(1);

            $email = self::getMailerMessage();
            self::assertNotNull($email);
            $htmlBody = (string) $email->getHtmlBody();
            self::assertStringNotContainsString('<script>', $htmlBody);
            self::assertStringContainsString('&lt;script&gt;', $htmlBody);
            self::assertStringNotContainsString('&amp;lt;', $htmlBody);
            self::assertStringContainsString('<br />', $htmlBody);
            self::assertStringContainsString('Ligne suivante', $htmlBody);
        } finally {
            foreach ($msgRepo->findAll() as $msg) {
                if (!in_array($msg->getId(), $beforeIds, true)) {
                    $em->remove($msg);
                }
            }
            $em->flush();
        }
    }

    public function testContactFormRateLimiterBlocksExcessiveRequests(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.3.0.99']);
        $crawler = $client->request('GET', '/la-reservation');

        $lastStatus = 0;
        for ($i = 1; $i <= 6; $i++) {
            $form = $crawler->selectButton('Envoyer la réservation')->form([
                'contact[fullName]' => 'Test Limite',
                'contact[email]' => 'test@exemple.fr',
                'contact[subject]' => 'Test ' . $i,
                'contact[message]' => 'Message de vérification du rate limiter.',
            ]);
            $client->submit($form);
            $lastStatus = $client->getResponse()->getStatusCode();
        }

        self::assertSame(429, $lastStatus);
    }

    public function testContactFormSanitizesHeaderInjectionAttempts(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.3.0.15']);
        $crawler = $client->request('GET', '/la-reservation');

        /** @var ContactFormGuard $guard */
        $guard = self::getContainer()->get(ContactFormGuard::class);
        $past = $guard->createTimestampToken(time() - 10);

        /** @var ContactMessageRepository $msgRepo */
        $msgRepo = self::getContainer()->get(ContactMessageRepository::class);
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $beforeIds = array_map(static fn ($m): ?int => $m->getId(), $msgRepo->findAll());

        try {
            $form = $crawler->selectButton('Envoyer la réservation')->form([
                'contact[fullName]' => "Alice\r\nBcc: evil@example.com",
                'contact[email]' => 'alice@maison-exemple.fr',
                'contact[subject]' => "Demande\r\nBcc: evil@example.com",
                'contact[message]' => 'Message de test de sanitisation contre l’injection d’en-têtes.',
                'contact[issuedAt]' => $past['ts'],
                'contact[issuedSig]' => $past['sig'],
            ]);
            $form['contact[rgpdConsent]']->tick();

            $client->submit($form);
            self::assertResponseRedirects('/la-reservation');
            self::assertEmailCount(1);

            $email = self::getMailerMessage();
            self::assertNotNull($email);
            self::assertSame([], $email->getBcc());

            $messages = $msgRepo->findAll();
            $last = end($messages);
            self::assertStringNotContainsString("\r", $last->getSubject());
            self::assertStringNotContainsString("\n", $last->getSubject());
            self::assertStringNotContainsString("\r", $last->getFullName());
            self::assertStringNotContainsString("\n", $last->getFullName());
        } finally {
            foreach ($msgRepo->findAll() as $msg) {
                if (!in_array($msg->getId(), $beforeIds, true)) {
                    $em->remove($msg);
                }
            }
            $em->flush();
        }
    }

    public function testModularFrontAssetsAndNoLegacyPagesCss(): void
    {
        $client = static::createClient();
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');

        self::assertFileDoesNotExist($projectDir . '/assets/styles/pages.css');
        self::assertFileExists($projectDir . '/public/favicon.svg');
        self::assertFileExists($projectDir . '/public/favicon.ico');
        self::assertFileExists($projectDir . '/public/apple-touch-icon.png');

        $compiledAppJs = glob($projectDir . '/public/assets/app-*.js');
        self::assertIsArray($compiledAppJs);
        self::assertNotEmpty($compiledAppJs);
        $jsContent = (string) file_get_contents($compiledAppJs[0]);
        self::assertStringNotContainsString('data:application/javascript', $jsContent);
        $sourceModules = glob($projectDir . '/assets/modules/*.js');
        self::assertIsArray($sourceModules);
        $expectedModuleCount = count($sourceModules);
        self::assertGreaterThanOrEqual(8, $expectedModuleCount, 'Au moins 8 modules ES doivent exister dans assets/modules/.');

        preg_match_all('/from\s+[\'"](\.\/modules\/[a-z0-9_-]+\.js)[\'"]/i', $jsContent, $matches);
        self::assertCount($expectedModuleCount, $matches[1], "Les {$expectedModuleCount} imports ./modules/*.js doivent être présents dans app-*.js.");
        foreach ($matches[1] as $relPath) {
            self::assertFileExists(
                $projectDir . '/public/assets/' . ltrim($relPath, './'),
                sprintf('Le module ES importé "%s" est introuvable dans public/assets/.', $relPath)
            );
        }

        $compiledModules = glob($projectDir . '/public/assets/modules/*.js');
        self::assertIsArray($compiledModules);
        self::assertCount($expectedModuleCount, $compiledModules);

        $carte = $client->request('GET', '/a-la-carte');
        self::assertSame(1, $carte->filter('[data-filter-status][aria-live="polite"]')->count());

        // Intégrité non-régression des assets du Studio Admin (aperçu adaptatif sans pastille chevauchante ni URL non résolue)
        foreach (glob($projectDir . '/assets/admin/preview*.js') ?: [] as $previewFile) {
            $previewJs = (string) file_get_contents($previewFile);
            self::assertStringNotContainsString('data-preview-device', $previewJs);
            self::assertStringNotContainsString('/assets/${', $previewJs);
        }
        $bridgeCss = (string) file_get_contents($projectDir . '/assets/styles/admin-preview-bridge.css');
        self::assertStringNotContainsString('.studio-spotlight::after', $bridgeCss);
        self::assertStringNotContainsString(':hover::before', $bridgeCss);
        $adminCssParts = [(string) file_get_contents($projectDir . '/assets/styles/admin.css')];
        foreach (glob($projectDir . '/assets/styles/admin/*.css') ?: [] as $cssPartFile) {
            $adminCssParts[] = (string) file_get_contents($cssPartFile);
        }
        $adminCss = implode("\n", $adminCssParts);
        self::assertMatchesRegularExpression('/\.studio-preview__iframe\s*\{[^}]*max-width:\s*none/s', $adminCss);
        foreach (['.admin-btn--danger', '.admin-tabs--flush', '.media-upload-toolbar', '.studio-preview__label', '.studio-preview__url'] as $deadClass) {
            self::assertStringNotContainsString($deadClass, $adminCss, "Classe morte résiduelle dans admin.css : {$deadClass}");
        }
        $adminEntryJs = (string) file_get_contents($projectDir . '/assets/admin.js');
        self::assertStringContainsString('console.error', $adminEntryJs);
        self::assertStringContainsString('./admin/session-guard.js', $adminEntryJs);
        self::assertStringContainsString('./admin/site-editor.js', $adminEntryJs);
        foreach (glob($projectDir . '/assets/admin/*.js') ?: [] as $adminJsFile) {
            self::assertStringNotContainsString('innerHTML', (string) file_get_contents($adminJsFile), 'innerHTML interdit dans ' . basename($adminJsFile));
        }
        $previewSyncJs = (string) file_get_contents($projectDir . '/assets/admin/preview-sync.js');
        self::assertStringContainsString('scrollTo(', $previewSyncJs);
        self::assertStringContainsString('preventScroll: true', $previewSyncJs);
        self::assertStringNotContainsString('.scrollIntoView(', $previewSyncJs);
        $scrollyJs = (string) file_get_contents($projectDir . '/assets/modules/scrollytelling.js');
        self::assertStringContainsString('is-admin-preview', $scrollyJs);
        self::assertStringNotContainsString('setInterval(', $scrollyJs);
        self::assertStringNotContainsString('autoplay', $scrollyJs);
        self::assertStringContainsString('@container admin-list', $adminCss);
        $adminRowPos = strpos($adminCss, '.admin-row {');
        $draggablePos = strpos($adminCss, '.admin-row.admin-row--draggable {');
        self::assertNotFalse($adminRowPos);
        self::assertNotFalse($draggablePos);
        self::assertGreaterThan($adminRowPos, $draggablePos, '.admin-row.admin-row--draggable doit être déclaré après .admin-row.');
        $viewsCss = (string) file_get_contents($projectDir . '/assets/styles/admin/views.css');
        if (preg_match('/@media\s*\(max-width:\s*1460px\)[^{]*\{(.*?)\n\}/s', $viewsCss, $m)) {
            self::assertStringNotContainsString('.admin-row--draggable', $m[1], 'La règle fragile .admin-row--draggable ne doit plus être dans le breakpoint 1460px.');
        }
        foreach (glob($projectDir . '/assets/admin/*.js') ?: [] as $adminModuleFile) {
            $adminModuleContent = (string) file_get_contents($adminModuleFile);
            self::assertStringNotContainsString("setAttribute('style'", $adminModuleContent);
            self::assertStringNotContainsString('setAttribute("style"', $adminModuleContent);
        }

        // Vérification que les 3 images de la mosaïque sur / sont résolues via /assets/ ou /uploads/
        $homeMosaic = $client->request('GET', '/');
        self::assertSame(3, $homeMosaic->filter('.bio-mosaic img')->count());
        foreach ($homeMosaic->filter('.bio-mosaic img') as $imgNode) {
            $src = $imgNode->getAttribute('src');
            self::assertMatchesRegularExpression('#^/(assets|uploads)/#', $src, "URL mosaïque invalide : {$src}.");
            self::assertFileExists($projectDir . '/public' . parse_url($src, PHP_URL_PATH));
        }
    }

    public function testProjectSeederIsIdempotentAndPreservesContactMessages(): void
    {
        self::bootKernel();

        /** @var ProjectSeeder $seeder */
        $seeder = self::getContainer()->get(ProjectSeeder::class);
        /** @var ProjectRepository $projectRepo */
        $projectRepo = self::getContainer()->get(ProjectRepository::class);
        /** @var ContactMessageRepository $msgRepo */
        $msgRepo = self::getContainer()->get(ContactMessageRepository::class);

        $messagesBefore = count($msgRepo->findAll());

        // Sans --force : préserve les projets et contenus existants
        $idempotent = $seeder->seed(false);
        self::assertSame(6, $idempotent['total']);
        self::assertSame(0, $idempotent['created']);
        self::assertSame(0, $idempotent['updated']);
        self::assertSame(6, $idempotent['skipped']);

        // Avec --force : réinitialise les 6 projets sans toucher aux messages
        $forced = $seeder->seed(true);
        self::assertSame(6, $forced['total']);
        self::assertSame(0, $forced['created']);
        self::assertSame(6, $forced['updated']);
        self::assertCount(6, $projectRepo->findPublished());
        self::assertCount($messagesBefore, $msgRepo->findAll());
    }

    public function testProjectWithEmptyGalleryRenders200ForWebAndEditorial(): void
    {
        $client = static::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $created = [];
        try {
            foreach ([
                ['slug' => 'test-galerie-vide-web', 'template' => ProjectTemplate::Web],
                ['slug' => 'test-galerie-vide-editorial', 'template' => ProjectTemplate::Editorial],
            ] as $spec) {
                $project = (new Project())
                    ->setSlug($spec['slug'])
                    ->setPosition(99)
                    ->setNumberLabel('Test')
                    ->setTitle('Projet galerie vide ' . $spec['template']->value)
                    ->setSubtitle('Vérification de la garde Twig')
                    ->setCategory(ProjectCategory::Universitaire)
                    ->setCategoryLabel(ProjectCategory::Universitaire->label())
                    ->setDiscipline('Test')
                    ->setYearLabel('2026')
                    ->setSummary('Résumé de test sans image de galerie.')
                    ->setContextShort('Contexte test.')
                    ->setDeliverablesShort('Livrable test.')
                    ->setNoteLabel('Test')
                    ->setNoteText('Galerie vide.')
                    ->setMockup('editorial')
                    ->setTemplate($spec['template'])
                    ->setCover('images/gastronomie/menu-editorial.jpg')
                    ->setCoverAlt('Aperçu test')
                    ->setDescription(['Paragraphe de test.'])
                    ->setIngredients(['Cadre' => 'Test'])
                    ->setMedia(['gallery' => []])
                    ->setTools([])
                    ->setSkills([])
                    ->setPublished(true);
                $em->persist($project);
                $created[] = $project;
            }
            $em->flush();

            foreach ($created as $project) {
                $crawler = $client->request('GET', '/a-la-carte/' . $project->getSlug());
                self::assertResponseIsSuccessful('La fiche avec galerie vide doit répondre en HTTP 200.');
                self::assertSame(0, $crawler->filter('.gallery-card')->count(), 'Aucune carte galerie vide ne doit être rendue.');
            }
            $projectDir = self::getContainer()->getParameter('kernel.project_dir');
            $layoutCss = (string) file_get_contents($projectDir . '/assets/styles/layout.css');
            self::assertMatchesRegularExpression('/\[hidden\]\s*\{\s*display:\s*none\s*!important;\s*\}/', $layoutCss);
            self::assertStringContainsString('.site-footer :focus-visible', $layoutCss);
        } finally {
            foreach ($created as $project) {
                $managed = $em->find(Project::class, $project->getId());
                if ($managed !== null) {
                    $em->remove($managed);
                }
            }
            $em->flush();
        }
    }

    public function testCustomErrorTemplatesAndRobotsTxt(): void
    {
        $client = static::createClient(['debug' => false]);
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');

        // Réponse HTTP 404 personnalisée réelle (sans fuite technique, sans canonical, avec X-Robots-Tag)
        $crawler404 = $client->request('GET', '/page-qui-nexiste-pas-du-tout');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('noindex, nofollow', $client->getResponse()->headers->get('X-Robots-Tag'));
        self::assertSame(0, $crawler404->filter('link[rel="canonical"]')->count());
        self::assertSame(0, $crawler404->filter('meta[property="og:url"]')->count());
        $html404 = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Ce plat ne figure plus au menu', $html404);
        self::assertSame(1, $crawler404->filter('meta[name="robots"][content="noindex, nofollow"]')->count());
        self::assertStringNotContainsString('Stack trace', $html404);
        self::assertStringNotContainsString('Symfony\\Component', $html404);
        self::assertStringNotContainsString('—', $html404);

        // Rendu des 4 templates d'erreur + autonomie totale de error500 et error (zéro dépendance BDD/base.html.twig)
        /** @var RequestStack $requestStack */
        $requestStack = self::getContainer()->get('request_stack');
        $requestStack->push(Request::create('https://portfolio.chopard-clara.fr/erreur-test'));
        /** @var Environment $twig */
        $twig = self::getContainer()->get('twig');
        try {
            foreach (['error403.html.twig', 'error404.html.twig', 'error500.html.twig', 'error.html.twig'] as $tpl) {
                $rendered = $twig->render('@Twig/Exception/' . $tpl, ['status_code' => 500, 'status_text' => 'Internal Server Error']);
                self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $rendered, "noindex manquant sur {$tpl}.");
                self::assertStringNotContainsString('fonts.googleapis.com', $rendered, "CDN externe interdit sur {$tpl}.");
                self::assertStringNotContainsString('cdn.jsdelivr.net', $rendered, "CDN externe interdit sur {$tpl}.");
                self::assertStringNotContainsString('—', $rendered, "Tiret cadratin interdit sur {$tpl}.");
            }
        } finally {
            $requestStack->pop();
        }

        foreach (['error500.html.twig', 'error.html.twig'] as $standaloneTpl) {
            $raw = (string) file_get_contents($projectDir . '/templates/bundles/TwigBundle/Exception/' . $standaloneTpl);
            self::assertStringNotContainsString("extends 'base.html.twig'", $raw, "{$standaloneTpl} doit être autonome.");
            foreach (['site_appearance', 'site_contact_info', 'protected_contact', 'is_granted', 'asset('] as $forbidden) {
                self::assertStringNotContainsString($forbidden, $raw, "{$standaloneTpl} ne doit pas appeler {$forbidden}.");
            }
            $rendered = $twig->render('@Twig/Exception/' . $standaloneTpl);
            self::assertStringContainsString('Petit imprévu en cuisine', $rendered);
        }

        // Vérification de public/robots.txt
        $robotsPath = $projectDir . '/public/robots.txt';
        self::assertFileExists($robotsPath);
        $robots = (string) file_get_contents($robotsPath);
        self::assertStringContainsString('Allow: /', $robots);
        self::assertStringContainsString('Disallow: /admin', $robots);
        self::assertStringContainsString('Sitemap: https://portfolio.chopard-clara.fr/sitemap.xml', $robots);
    }

    public function testEditableAnnotationsOnContactAndHomeShowcase(): void
    {
        $client = static::createClient();

        $contactCrawler = $client->request('GET', '/la-reservation');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $contactCrawler->filter('.contact-info [data-editable-key="contact_email"]')->count());
        self::assertSame(1, $contactCrawler->filter('.contact-info [data-editable-key="contact_phone"]')->count());
        self::assertSame(0, $contactCrawler->filter('.menu-form-card input[data-editable-key], .menu-form-card textarea[data-editable-key]')->count());

        $homeCrawler = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $homeCrawler->filter('#a-la-carte-showcase[data-editable-section="a-la-carte-showcase"]')->count());
        self::assertGreaterThan(0, $homeCrawler->filter('script[src*="swiper-bundle"]')->count());

        // Séparation assets vendeurs (Swiper / GLightbox non chargés sur les pages sans besoin)
        $legalCrawler = $client->request('GET', '/mentions-legales');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $legalCrawler->filter('script[src*="swiper-bundle"], script[src*="glightbox"]')->count());
        self::assertSame(0, $contactCrawler->filter('script[src*="swiper-bundle"], script[src*="glightbox"]')->count());

        $projCrawler = $client->request('GET', '/a-la-carte/couverture-comme-la-nonna');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $projCrawler->filter('script[src*="glightbox"]')->count());
        self::assertSame('article', (string) $projCrawler->filter('meta[property="og:type"]')->attr('content'));

        // En-têtes Cache-Control optimisés
        $client->request('GET', '/telecharger-cv');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-cache', (string) $client->getResponse()->headers->get('Cache-Control'));

        $client->request('GET', '/theme-custom.css');
        self::assertResponseIsSuccessful();
        $unversionedCache = (string) $client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('max-age=60', $unversionedCache);
        self::assertStringContainsString('must-revalidate', $unversionedCache);
        self::assertStringNotContainsString('immutable', $unversionedCache);
        self::assertNotEmpty($client->getResponse()->headers->get('ETag'));

        /** @var \App\Service\SiteContentProvider $contentProvider */
        $contentProvider = self::getContainer()->get(\App\Service\SiteContentProvider::class);
        /** @var \App\Service\ThemePaletteService $paletteService */
        $paletteService = self::getContainer()->get(\App\Service\ThemePaletteService::class);
        $themeVersion = $paletteService->getVersionHash($contentProvider->getAppearance());
        $client->request('GET', '/theme-custom.css?v=' . rawurlencode($themeVersion));
        self::assertResponseIsSuccessful();
        $versionedCache = (string) $client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('max-age=31536000', $versionedCache);
        self::assertStringContainsString('immutable', $versionedCache);

        $tokensCss = (string) file_get_contents(self::getContainer()->getParameter('kernel.project_dir') . '/assets/styles/tokens.css');
        self::assertStringContainsString('body.card-style-shadow :is(', $tokensCss);
        self::assertStringContainsString('.carte-grid-card', $tokensCss);
        self::assertStringContainsString('.recipe-row', $tokensCss);
        self::assertStringContainsString('body.card-style-minimal :is(', $tokensCss);

        $client->request('GET', '/sitemap.xml');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('max-age=3600', (string) $client->getResponse()->headers->get('Cache-Control'));

        // JSON-LD protégé par JSON_HEX_TAG
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertStringContainsString('JSON_HEX_TAG', (string) file_get_contents($projectDir . '/templates/home/index.html.twig'));
        self::assertStringContainsString('JSON_HEX_TAG', (string) file_get_contents($projectDir . '/templates/partials/_project_jsonld.html.twig'));
    }

    public function testMobileBurgerMenuLayoutAndReducedMotionGuards(): void
    {
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');
        $layoutCss = (string) file_get_contents($projectDir . '/assets/styles/layout.css');

        $desktopNavPos = strpos($layoutCss, '.site-nav {');
        $mobileMediaPos = strpos($layoutCss, '@media (max-width: 980px)');
        self::assertNotFalse($desktopNavPos, 'Règle desktop .site-nav introuvable.');
        self::assertNotFalse($mobileMediaPos, 'Media query mobile 980px introuvable.');
        self::assertGreaterThan($desktopNavPos, $mobileMediaPos, 'La media query mobile doit surcharger la règle desktop .site-nav.');

        $mobileBlock = substr($layoutCss, $mobileMediaPos);
        foreach ([
            'position: fixed;',
            'height: 100dvh;',
            'env(safe-area-inset-top',
            'visibility: hidden;',
            'pointer-events: none;',
            'opacity: 0;',
            'clip-path: inset(0 0 100% 0);',
            '.site-nav.is-open {',
            'visibility: visible;',
            'pointer-events: auto;',
            'opacity: 1;',
            'clip-path: inset(0 0 0 0);',
            '.site-header.is-nav-open',
            'prefers-reduced-motion: reduce',
            'body.motion-static',
            'body.motion-none',
            'body.motion-subtle',
            'body.is-nav-open',
        ] as $needle) {
            self::assertStringContainsString($needle, $mobileBlock, "Garde CSS mobile manquante : {$needle}");
        }
        self::assertStringContainsString(':focus:not(:focus-visible)', $layoutCss, 'Les contours de focus au clic/tap doivent être supprimés.');
    }

    public function testContactFormPreventsDuplicateSubmissionAndDoubleClickSpam(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => '10.3.0.42']);
        $crawler = $client->request('GET', '/la-reservation');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $crawler->filter('button[data-contact-submit]')->count());

        /** @var ContactMessageRepository $msgRepo */
        $msgRepo = self::getContainer()->get(ContactMessageRepository::class);
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $beforeIds = array_map(static fn ($m): ?int => $m->getId(), $msgRepo->findAll());
        $before = count($beforeIds);

        try {
            /** @var ContactFormGuard $guard */
            $guard = self::getContainer()->get(ContactFormGuard::class);
            $past = $guard->createTimestampToken(time() - 10);

            $values = [
                'contact[fullName]' => 'Camille Doubleclic',
                'contact[email]' => 'doubleclic@maison-exemple.fr',
                'contact[subject]' => 'Test anti doublon',
                'contact[message]' => 'Ce message ne doit être envoyé et enregistré qu’une seule fois.',
                'contact[issuedAt]' => $past['ts'],
                'contact[issuedSig]' => $past['sig'],
            ];

            // 1er envoi -> 1 message persisté + 1 e-mail envoyé
            $form1 = $crawler->selectButton('Envoyer la réservation')->form($values);
            $form1['contact[rgpdConsent]']->tick();
            $client->submit($form1);
            self::assertResponseRedirects('/la-reservation');
            self::assertEmailCount(1);
            self::assertCount($before + 1, $msgRepo->findAll());

            // 2e et 3e envois rapides (double/triple clic) -> 0 doublon BDD, 0 e-mail supplémentaire
            for ($i = 0; $i < 2; $i++) {
                $crawlerReload = $client->request('GET', '/la-reservation');
                $dupForm = $crawlerReload->selectButton('Envoyer la réservation')->form($values);
                $dupForm['contact[rgpdConsent]']->tick();
                $client->submit($dupForm);
                self::assertResponseRedirects('/la-reservation');
                self::assertEmailCount(0);
                self::assertCount($before + 1, $msgRepo->findAll());
            }
        } finally {
            foreach ($msgRepo->findAll() as $msg) {
                if (!in_array($msg->getId(), $beforeIds, true)) {
                    $em->remove($msg);
                }
            }
            $em->flush();
        }
    }
}
