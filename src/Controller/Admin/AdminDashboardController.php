<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AdminUser;
use App\Repository\ContactMessageRepository;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Service\MediaLibraryService;
use App\Service\SiteContentProvider;
use App\Service\ThemePaletteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminDashboardController extends AbstractController
{
    private const THEME_LABELS = [
        'bordeaux' => 'Maison Bordeaux',
        'terracotta' => 'Terracotta et Lin',
        'sauge' => 'Sauge et Ivoire',
        'encre' => 'Encre & Parchemin',
        'prune' => 'Prune & Lin',
        'custom' => 'Palette sur mesure',
    ];

    #[Route('/admin', name: 'app_admin_dashboard', methods: ['GET'])]
    public function index(
        ProjectRepository $projectRepository,
        JourneyEntryRepository $journeyRepository,
        ContactMessageRepository $messageRepository,
        SiteContentProvider $contentProvider,
        MediaLibraryService $mediaLibrary,
        ThemePaletteService $paletteService,
        Security $security,
        #[Autowire('%kernel.project_dir%')] string $projectDir,
    ): Response {
        $allProjects = $projectRepository->findAllOrdered();
        $publishedList = array_filter($allProjects, static fn ($p): bool => $p->isPublished());
        $projectsPublished = count($publishedList);
        $projectsTotal = count($allProjects);
        $projectsDraft = $projectsTotal - $projectsPublished;

        $journeyPublished = $journeyRepository->countPublished();
        $journeyTotal = $journeyRepository->countAll();
        $journeyHidden = max(0, $journeyTotal - $journeyPublished);

        $messagesTotal = $messageRepository->countAll();
        $unreadCount = $messageRepository->countUnread();
        $staleUnreadCount = $messageRepository->countUnreadOlderThan(new \DateTimeImmutable('-48 hours'));
        $recentMessages = $messageRepository->findRecent(3);

        $user = $security->getUser();
        $lastLoginAt = $user instanceof AdminUser ? $user->getLastLoginAt() : null;

        $appearance = $contentProvider->getAppearance();
        $themeKey = (string) ($appearance['theme'] ?? 'bordeaux');
        $themeLabel = self::THEME_LABELS[$themeKey] ?? 'Maison Bordeaux';
        $styleLabel = ($appearance['homeProjectsStyle'] ?? 'scrollytelling') === 'grid' ? 'Grille' : 'Scrollytelling';

        // 1. CV PDF (alerte si manquant ou > 180 jours)
        $cvPath = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        $cvExists = is_file($cvPath);
        $cvSizeKb = $cvExists ? round((int) filesize($cvPath) / 1024, 1) : 0.0;
        $cvUpdatedAt = $cvExists ? (new \DateTimeImmutable())->setTimestamp((int) filemtime($cvPath)) : null;
        $cvStale = $cvUpdatedAt !== null && $cvUpdatedAt < new \DateTimeImmutable('-180 days');
        $cvCheck = [
            'label' => 'CV PDF en ligne',
            'status' => ($cvExists && !$cvStale) ? 'ok' : 'warn',
            'detail' => !$cvExists
                ? 'Manquant'
                : ($cvStale ? sprintf('Ancien (%s)', $cvUpdatedAt->format('d/m/Y')) : sprintf('%s Ko · %s', $cvSizeKb, $cvUpdatedAt->format('d/m/Y'))),
            'href' => $this->generateUrl('app_admin_cv'),
        ];

        // 2. Projets publiés & médias (couverture, alt, contenu non vide)
        $incompleteProjects = 0;
        foreach ($publishedList as $project) {
            $hasCover = trim($project->getCover()) !== '';
            $hasAlt = trim($project->getCoverAlt()) !== '';
            $hasBody = $project->getDescription() !== [] || $project->getContentBlocks() !== [];
            if (!$hasCover || !$hasAlt || !$hasBody) {
                $incompleteProjects++;
            }
        }
        $projectsCheck = [
            'label' => 'Projets publiés & médias',
            'status' => ($projectsPublished > 0 && $incompleteProjects === 0) ? 'ok' : 'warn',
            'detail' => $projectsPublished === 0
                ? 'Aucun projet publié'
                : ($incompleteProjects > 0 ? sprintf('%d fiche(s) à compléter', $incompleteProjects) : 'Complets'),
            'href' => $this->generateUrl('app_admin_editor', ['page' => 'a-la-carte']),
        ];

        // 3. Brouillons en attente
        $hiddenTotal = $projectsDraft + $journeyHidden;
        $draftsCheck = [
            'label' => 'Brouillons en attente',
            'status' => $hiddenTotal === 0 ? 'ok' : 'warn',
            'detail' => $hiddenTotal === 0
                ? 'Aucun brouillon'
                : sprintf('%d élément(s) masqué(s)', $hiddenTotal),
            'href' => $this->generateUrl('app_admin_editor', ['page' => $projectsDraft > 0 ? 'a-la-carte' : 'le-parcours']),
        ];

        // 4. SEO Google (vérifie longueurs custom > 65 / > 160 car.)
        $seoIssues = 0;
        foreach (($appearance['seo'] ?? []) as $pageSeo) {
            if (!is_array($pageSeo)) {
                continue;
            }
            $t = trim((string) ($pageSeo['title'] ?? ''));
            $d = trim((string) ($pageSeo['description'] ?? ''));
            if (($t !== '' && mb_strlen($t) > 65) || ($d !== '' && mb_strlen($d) > 160)) {
                $seoIssues++;
            }
        }
        $seoCheck = [
            'label' => 'SEO Google (titres & descriptions)',
            'status' => $seoIssues === 0 ? 'ok' : 'warn',
            'detail' => $seoIssues === 0 ? 'Longueurs optimales' : sprintf('%d page(s) trop longue(s)', $seoIssues),
            'href' => $this->generateUrl('app_admin_appearance') . '#apparence-seo',
        ];

        // 5. Contraste palette
        $contrastOk = true;
        $contrastDetail = 'Preset certifié AA';
        if ($themeKey === 'custom') {
            $pal = is_array($appearance['customPalette'] ?? null) ? $appearance['customPalette'] : [];
            $bg = (string) ($pal['bg'] ?? ThemePaletteService::DEFAULT_CUSTOM_PALETTE['bg']);
            $text = (string) ($pal['text'] ?? ThemePaletteService::DEFAULT_CUSTOM_PALETTE['text']);
            $surface = trim((string) ($pal['surface'] ?? ''));
            $effSurface = ThemePaletteService::isValidHex($surface) ? $surface : '#FFFFFF';
            $ratioBg = $paletteService->contrastRatio($text, $bg);
            $ratioSurf = $paletteService->contrastRatio($text, $effSurface);
            $minRatio = min($ratioBg, $ratioSurf);
            $contrastOk = $minRatio >= 4.5;
            $contrastDetail = $contrastOk
                ? sprintf('Lisible (%.1f:1)', $minRatio)
                : sprintf('Faible (%.1f:1)', $minRatio);
        }
        $contrastCheck = [
            'label' => 'Contraste palette',
            'status' => $contrastOk ? 'ok' : 'warn',
            'detail' => $contrastDetail,
            'href' => $this->generateUrl('app_admin_appearance'),
        ];

        // 6. Messages en attente (> 48h)
        $messagesCheck = [
            'label' => 'Messages en attente',
            'status' => $staleUnreadCount === 0 ? 'ok' : 'warn',
            'detail' => $staleUnreadCount > 0
                ? sprintf('%d non lu(s) > 48 h', $staleUnreadCount)
                : ($unreadCount > 0 ? sprintf('%d récent(s)', $unreadCount) : 'À jour'),
            'href' => $this->generateUrl('app_admin_messages'),
        ];

        // 7. Médias orphelins dans public/uploads/
        $orphanCount = count($mediaLibrary->findOrphanedUploads());
        $orphansCheck = [
            'label' => 'Médias orphelins (imports)',
            'status' => $orphanCount === 0 ? 'ok' : 'warn',
            'detail' => $orphanCount === 0 ? 'Aucun fichier inutile' : sprintf('%d fichier(s) non utilisé(s)', $orphanCount),
            'href' => $this->generateUrl('app_admin_medias', ['filtre' => 'unused']),
        ];

        // 8. Conformité RGPD (conservation max 12 mois)
        $expiredRgpdCount = $messageRepository->countOlderThan(new \DateTimeImmutable('-12 months'));
        $rgpdCheck = [
            'label' => 'Conformité RGPD (messages > 12 mois)',
            'status' => $expiredRgpdCount === 0 ? 'ok' : 'warn',
            'detail' => $expiredRgpdCount === 0
                ? 'Aucun message > 12 mois'
                : sprintf('%d message(s) > 12 mois à purger', $expiredRgpdCount),
            'href' => $this->generateUrl('app_admin_messages'),
        ];

        $healthChecks = [
            $cvCheck,
            $projectsCheck,
            $draftsCheck,
            $seoCheck,
            $contrastCheck,
            $messagesCheck,
            $orphansCheck,
            $rgpdCheck,
        ];
        $healthScore = count(array_filter($healthChecks, static fn (array $c): bool => $c['status'] === 'ok'));
        $healthWarnings = array_values(array_filter($healthChecks, static fn (array $c): bool => $c['status'] !== 'ok'));

        $allMedia = $mediaLibrary->listAll();
        $mediaTotal = count($allMedia);
        $mediaUsed = count(array_filter($allMedia, static fn (array $m): bool => $m['usages'] !== []));

        if ($themeKey === 'custom') {
            $pal = is_array($appearance['customPalette'] ?? null) ? $appearance['customPalette'] : [];
            $activePaletteColors = [
                ThemePaletteService::normalizeHex((string) ($pal['bg'] ?? ''), ThemePaletteService::DEFAULT_CUSTOM_PALETTE['bg']),
                ThemePaletteService::normalizeHex((string) ($pal['primary'] ?? ''), ThemePaletteService::DEFAULT_CUSTOM_PALETTE['primary']),
                ThemePaletteService::normalizeHex((string) ($pal['text'] ?? ''), ThemePaletteService::DEFAULT_CUSTOM_PALETTE['text']),
                ThemePaletteService::normalizeHex((string) ($pal['secondary'] ?? ''), ThemePaletteService::DEFAULT_CUSTOM_PALETTE['secondary']),
            ];
        } else {
            $preset = ThemePaletteService::PRESETS[$themeKey] ?? ThemePaletteService::PRESETS['bordeaux'];
            $activePaletteColors = [$preset['bg'], $preset['primary'], $preset['text'], $preset['secondary']];
        }

        return $this->render('admin/dashboard.html.twig', [
            'projectsPublished' => $projectsPublished,
            'projectsDraft' => $projectsDraft,
            'projectsTotal' => $projectsTotal,
            'journeyPublished' => $journeyPublished,
            'journeyHidden' => $journeyHidden,
            'journeyTotal' => $journeyTotal,
            'messagesTotal' => $messagesTotal,
            'unreadCount' => $unreadCount,
            'alternanceStatus' => $contentProvider->getAlternanceStatus(),
            'recentMessages' => $recentMessages,
            'lastLoginAt' => $lastLoginAt,
            'themeKey' => $themeKey,
            'themeLabel' => $themeLabel,
            'styleLabel' => $styleLabel,
            'activePaletteColors' => $activePaletteColors,
            'cvExists' => $cvExists,
            'cvSizeKb' => $cvSizeKb,
            'cvUpdatedAt' => $cvUpdatedAt,
            'mediaTotal' => $mediaTotal,
            'mediaUsed' => $mediaUsed,
            'healthChecks' => $healthChecks,
            'healthWarnings' => $healthWarnings,
            'healthScore' => $healthScore,
            'healthTotal' => count($healthChecks),
        ]);
    }
}
