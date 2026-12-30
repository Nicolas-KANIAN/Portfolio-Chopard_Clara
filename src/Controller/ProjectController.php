<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Project;
use App\Repository\ProjectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectController extends AbstractController
{
    #[Route('/a-la-carte', name: 'app_projects', methods: ['GET'])]
    public function index(Request $request, ProjectRepository $projectRepository): Response
    {
        // 1 seule requête SQL : les filtres disponibles sont calculés en mémoire
        $published = $projectRepository->findPublished();
        $availableCategories = $projectRepository->extractAvailableCategories($published);
        $allowedKeys = array_column($availableCategories, 'key');
        $rawCategory = $request->query->getString('categorie', 'tous');
        $activeCategory = in_array($rawCategory, $allowedKeys, true) ? $rawCategory : 'tous';

        $projects = array_map(
            static fn (Project $project): array => $project->toViewArray(),
            $published
        );

        return $this->render('project/index.html.twig', [
            'projects' => $projects,
            'activeCategory' => $activeCategory,
            'availableCategories' => $availableCategories,
        ]);
    }

    #[Route('/a-la-carte/{slug}', name: 'app_project_show', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function show(string $slug, Request $request, ProjectRepository $projectRepository): Response
    {
        $all = $projectRepository->findPublished();
        $currentIndex = null;
        foreach ($all as $idx => $candidate) {
            if ($candidate->getSlug() === $slug) {
                $currentIndex = $idx;
                break;
            }
        }

        if ($currentIndex === null) {
            $isAdminPreview = $request->query->get('admin_preview') === '1' && $this->isGranted('ROLE_ADMIN');
            if ($isAdminPreview) {
                $draftEntity = $projectRepository->findOneBy(['slug' => $slug]);
                if ($draftEntity !== null) {
                    return $this->render($draftEntity->getTemplate()->twigTemplate(), [
                        'project' => $draftEntity->toViewArray(),
                        'prevProject' => null,
                        'nextProject' => null,
                        'isDraftPreview' => true,
                    ]);
                }
            }

            throw $this->createNotFoundException('Cette réalisation est introuvable.');
        }

        $total = count($all);
        $currentEntity = $all[$currentIndex];
        $project = $currentEntity->toViewArray();
        $prevProject = $total > 1 ? $all[($currentIndex - 1 + $total) % $total]->toViewArray() : null;
        $nextProject = $total > 1 ? $all[($currentIndex + 1) % $total]->toViewArray() : null;

        return $this->render($currentEntity->getTemplate()->twigTemplate(), [
            'project' => $project,
            'prevProject' => $prevProject,
            'nextProject' => $nextProject,
            'isDraftPreview' => false,
        ]);
    }
}
