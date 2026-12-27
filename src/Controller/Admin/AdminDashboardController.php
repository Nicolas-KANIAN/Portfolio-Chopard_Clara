<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\ContactMessageRepository;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Service\SiteContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
    ): Response {
        $allProjects = $projectRepository->findAllOrdered();
        $publishedProjects = count(array_filter($allProjects, static fn ($p): bool => $p->isPublished()));
        $unreadCount = $messageRepository->countUnread();

        return $this->render('admin/dashboard.html.twig', [
            'projectsPublished' => $publishedProjects,
            'projectsTotal' => count($allProjects),
            'journeyPublished' => $journeyRepository->countPublished(),
            'journeyTotal' => $journeyRepository->countAll(),
            'messagesTotal' => $messageRepository->countAll(),
            'unreadCount' => $unreadCount,
            'alternanceStatus' => $contentProvider->getAlternanceStatus(),
            'recentMessages' => array_slice($messageRepository->findAllNewestFirst(), 0, 3),
        ]);
    }
}
