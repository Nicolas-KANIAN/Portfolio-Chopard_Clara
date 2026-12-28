<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\ContactMessageRepository;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Service\SiteContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminDashboardController extends AbstractController
{
    #[Route('/admin', name: 'app_admin_dashboard', methods: ['GET'])]
    public function index(
        ProjectRepository $projectRepository,
        JourneyEntryRepository $journeyRepository,
        ContactMessageRepository $messageRepository,
        SiteContentProvider $contentProvider,
        #[Autowire('%kernel.project_dir%')] string $projectDir,
    ): Response {
        $allProjects = $projectRepository->findAllOrdered();
        $publishedProjects = count(array_filter($allProjects, static fn ($p): bool => $p->isPublished()));
        $unreadCount = $messageRepository->countUnread();
        $cvPath = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        $cvExists = is_file($cvPath);
        $hero = $contentProvider->getHomeHero();
        $bio = $contentProvider->getHomeBio();
        $textsComplete = trim((string) ($hero['title'] ?? '')) !== ''
            && count($bio['paragraphs'] ?? []) > 0;
        $projectsQuickList = array_map(static fn ($p): array => [
            'id' => $p->getId(),
            'title' => $p->getTitle(),
        ], $allProjects);

        return $this->render('admin/dashboard.html.twig', [
            'projectsPublished' => $publishedProjects,
            'projectsTotal' => count($allProjects),
            'journeyPublished' => $journeyRepository->countPublished(),
            'journeyTotal' => $journeyRepository->countAll(),
            'messagesTotal' => $messageRepository->countAll(),
            'unreadCount' => $unreadCount,
            'alternanceStatus' => $contentProvider->getAlternanceStatus(),
            'recentMessages' => array_slice($messageRepository->findAllNewestFirst(), 0, 3),
            'cvExists' => $cvExists,
            'cvSizeKb' => $cvExists ? round((int) filesize($cvPath) / 1024, 1) : 0,
            'cvUpdatedAt' => $cvExists ? (new \DateTimeImmutable())->setTimestamp((int) filemtime($cvPath)) : null,
            'textsComplete' => $textsComplete,
            'projectsQuickList' => $projectsQuickList,
        ]);
    }
}
