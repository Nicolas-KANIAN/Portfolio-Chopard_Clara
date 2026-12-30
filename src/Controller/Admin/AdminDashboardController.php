<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AdminUser;
use App\Repository\ContactMessageRepository;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Service\DashboardHealthService;
use App\Service\SiteContentProvider;
use App\Service\ThemePaletteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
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
        DashboardHealthService $healthService,
        Security $security,
    ): Response {
        $allProjects = $projectRepository->findAllOrdered();
        $publishedList = array_values(array_filter($allProjects, static fn ($p): bool => $p->isPublished()));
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

        $health = $healthService->build(
            $publishedList,
            $projectsDraft,
            $journeyHidden,
            $unreadCount,
            $staleUnreadCount,
            $appearance,
        );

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

        return $this->render('admin/dashboard.html.twig', array_merge([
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
        ], $health));
    }
}
