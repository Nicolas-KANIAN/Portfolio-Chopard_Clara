<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Project;
use App\Repository\ProjectRepository;
use App\Service\SiteContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(ProjectRepository $projectRepository, SiteContentProvider $contentProvider): Response
    {
        $projects = array_map(
            static fn (Project $project): array => $project->toViewArray(),
            $projectRepository->findPublished()
        );

        return $this->render('home/index.html.twig', [
            'projects' => $projects,
            'skillsColumns' => $contentProvider->getSkillsColumns(),
            'hero' => $contentProvider->getHomeHero(),
            'bio' => $contentProvider->getHomeBio(),
            'alternanceStatus' => $contentProvider->getAlternanceStatus(),
            'homeBlocks' => $contentProvider->getPageBlocks(SiteContentProvider::KEY_HOME_BLOCKS),
        ]);
    }
}
