<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Project;
use App\Enum\ProjectCategory;
use App\Enum\ProjectTemplate;
use App\Repository\ProjectRepository;
use App\Service\ContentBlockSanitizer;
use App\Service\MediaLibraryService;
use App\Service\MediaUploader;
use App\Service\SiteContentEditorService;
use App\Service\SortableOrderService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/projets')]
final class AdminProjectController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProjectRepository $projectRepository,
        private readonly MediaUploader $mediaUploader,
        private readonly ContentBlockSanitizer $blockSanitizer,
        private readonly SortableOrderService $orderService,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'app_admin_projects', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/projects/index.html.twig', [
            'projects' => $this->projectRepository->findAllOrdered(),
        ]);
    }

    #[Route('/nouveau', name: 'app_admin_project_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $nextPos = $this->projectRepository->findNextPosition();
        $project = (new Project())
            ->setPosition($nextPos)
            ->setNumberLabel(sprintf('Projet n° %02d', $nextPos))
            ->setCategory(ProjectCategory::Universitaire)
            ->setCategoryLabel(ProjectCategory::Universitaire->label())
            ->setTemplate(ProjectTemplate::Editorial)
            ->setMockup('editorial')
            ->setCover('images/gastronomie/menu-editorial.jpg')
            ->setCoverAlt('')
            ->setNoteLabel('Étude de cas')
            ->setNoteText('')
            ->setPublished(false);

        if ($request->isMethod('POST')) {
            return $this->handleSave($request, $project, true);
        }

        return $this->renderForm($project, true, Response::HTTP_OK, false, SiteContentEditorService::sanitizeReturnUrl($request->query->getString('retour', '')));
    }

    #[Route('/{id}/modifier', name: 'app_admin_project_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Project $project): Response
    {
        if ($request->isMethod('POST')) {
            return $this->handleSave($request, $project, false);
        }

        return $this->renderForm($project, false, Response::HTTP_OK, false, SiteContentEditorService::sanitizeReturnUrl($request->query->getString('retour', '')));
    }

    #[Route('/{id}/publier', name: 'app_admin_project_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, Project $project): Response
    {
        if (!$this->isCsrfTokenValid('project_toggle_' . $project->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $project->setPublished(!$project->isPublished());
        $this->entityManager->flush();

        $this->addFlash(
            'success',
            $project->isPublished()
                ? sprintf('Le projet « %s » est maintenant publié.', $project->getTitle())
                : sprintf('Le projet « %s » est passé en brouillon.', $project->getTitle())
        );

        return $this->redirectToRoute('app_admin_projects');
    }

    #[Route('/{id}/deplacer/{direction}', name: 'app_admin_project_move', requirements: ['id' => '\d+', 'direction' => 'up|down'], methods: ['POST'])]
    public function move(Request $request, Project $project, string $direction): Response
    {
        if (!$this->isCsrfTokenValid('project_move_' . $project->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $all = $this->projectRepository->findAllOrdered();
        if ($this->orderService->move($all, $project, $direction)) {
            $this->entityManager->flush();
            $this->addFlash('success', 'L’ordre d’affichage des projets a été mis à jour.');
        }

        return $this->redirectToRoute('app_admin_projects');
    }

    #[Route('/reordonner', name: 'app_admin_project_reorder', methods: ['POST'])]
    public function reorder(Request $request): JsonResponse
    {
        $payload = json_decode((string) $request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Requête JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        if (!$this->isCsrfTokenValid('project_reorder', (string) ($payload['_csrf_token'] ?? ''))) {
            return new JsonResponse(['error' => 'Jeton CSRF invalide.'], Response::HTTP_FORBIDDEN);
        }

        $rawIds = $payload['ids'] ?? [];
        if (!is_array($rawIds) || $rawIds === []) {
            return new JsonResponse(['error' => 'Aucun identifiant fourni.'], Response::HTTP_BAD_REQUEST);
        }

        if ($this->orderService->reorder($this->projectRepository->findAllOrdered(), $rawIds)) {
            $this->entityManager->flush();
        }

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/{id}/galerie/supprimer/{index}', name: 'app_admin_project_gallery_delete', requirements: ['id' => '\d+', 'index' => '\d+'], methods: ['POST'])]
    public function deleteGalleryItem(Request $request, Project $project, int $index): Response
    {
        if (!$this->isCsrfTokenValid('project_gallery_del_' . $project->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $media = $project->getMedia();
        $gallery = array_values($media['gallery'] ?? []);
        if (isset($gallery[$index])) {
            array_splice($gallery, $index, 1);
            $media['gallery'] = $gallery;
            $project->setMedia($media);
            $this->entityManager->flush();
            $this->addFlash('success', 'L’image a été retirée de la galerie.');
        }

        $returnUrl = SiteContentEditorService::sanitizeReturnUrl(
            $request->request->getString('retour', '') ?: $request->query->getString('retour', '')
        );

        return $this->redirectToRoute('app_admin_project_edit', array_filter([
            'id' => $project->getId(),
            'retour' => $returnUrl,
        ]));
    }

    #[Route('/{id}/supprimer', name: 'app_admin_project_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Project $project): Response
    {
        if (!$this->isCsrfTokenValid('project_delete_' . $project->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $title = $project->getTitle();
        $this->entityManager->remove($project);
        $this->entityManager->flush();

        $this->addFlash('success', sprintf('Le projet « %s » a été supprimé.', $title));

        $returnUrl = SiteContentEditorService::sanitizeReturnUrl(
            $request->request->getString('retour', '') ?: $request->query->getString('retour', '')
        );
        if ($returnUrl !== null) {
            return $this->redirect($returnUrl);
        }

        return $this->redirectToRoute('app_admin_projects');
    }

    private function handleSave(Request $request, Project $project, bool $isNew): Response
    {
        $tokenId = $isNew ? 'project_new' : 'project_edit_' . $project->getId();
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        // Réhydratation complète des champs saisis avant validation (zéro perte de saisie en cas d'erreur 422)
        $title = trim((string) $request->request->get('title', ''));
        $rawSlug = trim((string) $request->request->get('slug', ''));
        $slugger = new AsciiSlugger('fr');
        $slugSource = $rawSlug !== '' ? $rawSlug : $title;
        $slug = $slugSource !== '' ? strtolower($slugger->slug($slugSource)->toString()) : '';
        if ($rawSlug === '' && strlen($slug) > 120) {
            $slug = rtrim(substr($slug, 0, 120), '-');
        }
        if ($slug === '' && $title !== '') {
            $slug = 'projet-' . time();
        }

        $category = ProjectCategory::tryFrom((string) $request->request->get('category')) ?? ProjectCategory::Universitaire;
        $template = ProjectTemplate::tryFrom((string) $request->request->get('template')) ?? ProjectTemplate::Editorial;

        $allowedMockups = ['book', 'editorial', 'magazine', 'browser', 'cinema'];
        $mockup = (string) $request->request->get('mockup', 'editorial');
        if (!in_array($mockup, $allowedMockups, true)) {
            $mockup = 'editorial';
        }

        $descRaw = (string) $request->request->get('description', '');
        $description = array_values(array_filter(
            array_map('trim', preg_split('/\R{2,}/', $descRaw) ?: []),
            static fn (string $p): bool => $p !== ''
        ));

        $ingredientsRaw = (string) $request->request->get('ingredients', '');
        $ingredients = [];
        foreach (preg_split('/\R/', $ingredientsRaw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, ':')) {
                [$k, $v] = array_map('trim', explode(':', $line, 2));
                if ($k !== '' && $v !== '') {
                    $ingredients[$k] = $v;
                }
            }
        }

        $toolsRaw = (string) $request->request->get('tools', '');
        $tools = [];
        foreach (explode(',', $toolsRaw) as $toolLabel) {
            $label = trim($toolLabel);
            if ($label === '') {
                continue;
            }
            $tools[] = [
                'type' => $this->guessToolType($label),
                'label' => $label,
            ];
        }

        $skillsRaw = (string) $request->request->get('skills', '');
        $skills = explode(',', $skillsRaw);
        $externalUrl = trim((string) $request->request->get('externalUrl', ''));

        $project
            ->setSlug($slug)
            ->setTitle($title)
            ->setSubtitle(trim((string) $request->request->get('subtitle', '')))
            ->setNumberLabel(trim((string) $request->request->get('numberLabel', $project->getNumberLabel())))
            ->setCategory($category)
            ->setCategoryLabel($category->label())
            ->setTemplate($template)
            ->setMockup($mockup)
            ->setDiscipline(trim((string) $request->request->get('discipline', '')))
            ->setYearLabel(trim((string) $request->request->get('yearLabel', '')))
            ->setSummary(trim((string) $request->request->get('summary', '')))
            ->setContextShort(trim((string) $request->request->get('contextShort', '')))
            ->setDeliverablesShort(trim((string) $request->request->get('deliverablesShort', '')))
            ->setNoteLabel(trim((string) $request->request->get('noteLabel', '')))
            ->setNoteText(trim((string) $request->request->get('noteText', '')))
            ->setCoverAlt(trim((string) $request->request->get('coverAlt', $title)))
            ->setDescription($description)
            ->setIngredients($ingredients)
            ->setTools($tools)
            ->setSkills($skills)
            ->setExternalUrl($externalUrl !== '' ? $externalUrl : null)
            ->setExternalLabel(trim((string) $request->request->get('externalLabel', '')) ?: null)
            ->setExternalNote(trim((string) $request->request->get('externalNote', '')) ?: null)
            ->setPublished($request->request->getBoolean('published'));

        $media = $project->getMedia();
        $videoNote = trim((string) $request->request->get('videoNote', ''));
        if ($videoNote !== '') {
            $media['videoNote'] = $videoNote;
        } else {
            unset($media['videoNote']);
        }
        $videoPath = MediaLibraryService::normalizeMediaPath((string) $request->request->get('videoPath', ''));
        $blocksJson = $request->request->get('contentBlocksJson');
        if (is_string($blocksJson)) {
            $project->setContentBlocks($this->blockSanitizer->sanitizeFromJson($blocksJson));
        }

        // Validations avec retour HTTP 422 et conservation intégrale des saisies
        $validationError = null;
        $openAdvanced = false;
        if ($title === '') {
            $validationError = 'Le titre du projet est obligatoire.';
        } else {
            $existingWithSlug = $this->projectRepository->findOneBy(['slug' => $slug]);
            if ($existingWithSlug !== null && $existingWithSlug->getId() !== $project->getId()) {
                $validationError = 'Cette adresse web courte est déjà utilisée par un autre projet.';
                $openAdvanced = true;
            } elseif ($externalUrl !== '' && !preg_match('#^https?://#i', $externalUrl)) {
                $validationError = 'Le lien externe doit commencer par http:// ou https://.';
                $openAdvanced = true;
            } elseif ($videoPath !== '' && !MediaLibraryService::isValidMediaPath($videoPath)) {
                $validationError = 'Le chemin de la vidéo locale est invalide (format attendu : uploads/... ou images/...).';
                $openAdvanced = true;
            }
        }

        $coverFile = $request->files->get('coverFile');
        $coverPath = MediaLibraryService::normalizeMediaPath((string) $request->request->get('cover', ''));
        if ($validationError === null && !$coverFile instanceof UploadedFile && $coverPath !== '') {
            if (!MediaLibraryService::isValidMediaPath($coverPath)) {
                $validationError = 'Le chemin de l’image de couverture est invalide (format attendu : uploads/... ou images/...).';
            } else {
                $project->setCover($coverPath);
            }
        }

        if ($validationError === null) {
            $violations = $this->validator->validate($project);
            if ($violations->count() > 0) {
                $validationError = (string) $violations->get(0)->getMessage();
                if ($violations->get(0)->getPropertyPath() === 'slug' || str_starts_with($violations->get(0)->getPropertyPath(), 'external')) {
                    $openAdvanced = true;
                }
            }
        }

        $returnUrl = SiteContentEditorService::sanitizeReturnUrl(
            $request->request->getString('retour', '') ?: $request->query->getString('retour', '')
        );

        if ($validationError !== null) {
            if ($videoPath === '' && array_key_exists('videoPath', $media)) {
                $media['videoPath'] = null;
            } elseif ($videoPath !== '') {
                $media['videoPath'] = $videoPath;
            }
            $project->setMedia($media);
            $this->addFlash('error', $validationError);

            return $this->renderForm($project, $isNew, Response::HTTP_UNPROCESSABLE_ENTITY, $openAdvanced, $returnUrl);
        }

        if ($videoPath !== '') {
            $media['videoPath'] = $videoPath;
        } elseif (array_key_exists('videoPath', $media)) {
            $media['videoPath'] = null;
        }

        // Gestion de l'image de couverture (fichier uploadé)
        $previousCover = $project->getCover();
        $newlyUploadedCoverPath = null;
        if ($coverFile instanceof UploadedFile) {
            try {
                $uploadedPath = $this->mediaUploader->uploadImage($coverFile, 'projects', $slug);
                $newlyUploadedCoverPath = $uploadedPath;
                $project->setCover($uploadedPath);
            } catch (\Throwable $e) {
                $project->setMedia($media);
                $this->addFlash('error', $e->getMessage());

                return $this->renderForm($project, $isNew, Response::HTTP_UNPROCESSABLE_ENTITY, false, $returnUrl);
            }
        }

        $newlyUploadedGalleryPath = null;
        $galleryFile = $request->files->get('galleryFile');
        if ($galleryFile instanceof UploadedFile) {
            try {
                $newGalPath = $this->mediaUploader->uploadImage($galleryFile, 'projects', $slug . '-galerie');
                $newlyUploadedGalleryPath = $newGalPath;
                $caption = trim((string) $request->request->get('galleryCaption', '')) ?: $title;
                $gallery = $media['gallery'] ?? [];
                $gallery[] = [
                    'src' => $newGalPath,
                    'alt' => $caption,
                    'caption' => $caption,
                ];
                $media['gallery'] = $gallery;
            } catch (\Throwable $e) {
                if ($newlyUploadedCoverPath !== null) {
                    @unlink($this->getParameter('kernel.project_dir') . '/public/' . $newlyUploadedCoverPath);
                    $project->setCover($previousCover);
                }
                $project->setMedia($media);
                $this->addFlash('error', $e->getMessage());

                return $this->renderForm($project, $isNew, Response::HTTP_UNPROCESSABLE_ENTITY, false, $returnUrl);
            }
        }

        $project->setMedia($media);

        try {
            if ($isNew) {
                $this->entityManager->persist($project);
            }
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            if ($newlyUploadedCoverPath !== null) {
                @unlink($this->getParameter('kernel.project_dir') . '/public/' . $newlyUploadedCoverPath);
            }
            if ($newlyUploadedGalleryPath !== null) {
                @unlink($this->getParameter('kernel.project_dir') . '/public/' . $newlyUploadedGalleryPath);
            }
            throw $e;
        }

        $this->addFlash('success', $isNew ? 'Le nouveau projet a bien été créé.' : 'Les modifications du projet ont été enregistrées.');

        if ($returnUrl !== null) {
            return $this->redirect($returnUrl);
        }

        return $this->redirectToRoute('app_admin_project_edit', [
            'id' => $project->getId(),
        ]);
    }

    private function renderForm(Project $project, bool $isNew, int $status = Response::HTTP_OK, bool $openAdvanced = false, ?string $returnUrl = null): Response
    {
        $ingredientsLines = [];
        foreach ($project->getIngredients() as $k => $v) {
            $ingredientsLines[] = $k . ' : ' . $v;
        }

        $toolsList = array_map(static fn (array $t): string => (string) ($t['label'] ?? ''), $project->getTools());

        return $this->render('admin/projects/form.html.twig', [
            'project' => $project,
            'isNew' => $isNew,
            'openAdvanced' => $openAdvanced,
            'returnUrl' => $returnUrl,
            'categories' => ProjectCategory::cases(),
            'templates' => ProjectTemplate::cases(),
            'descriptionText' => implode("\n\n", $project->getDescription()),
            'ingredientsText' => implode("\n", $ingredientsLines),
            'toolsText' => implode(', ', array_filter($toolsList)),
            'skillsText' => implode(', ', $project->getSkills()),
            'blocksJson' => json_encode($project->getContentBlocks(), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '[]',
            'initialDirty' => $status === Response::HTTP_UNPROCESSABLE_ENTITY,
        ], new Response('', $status));
    }

    private function guessToolType(string $label): string
    {
        $lower = mb_strtolower($label);

        return match (true) {
            str_contains($lower, 'photoshop') => 'ps',
            str_contains($lower, 'illustrator') => 'ai',
            str_contains($lower, 'indesign') => 'id',
            str_contains($lower, 'premiere') => 'pr',
            str_contains($lower, 'wordpress') => 'wp',
            str_contains($lower, 'canva') => 'canva',
            str_contains($lower, 'smartphone') || str_contains($lower, 'caméra') || str_contains($lower, 'camera') => 'camera',
            str_contains($lower, 'sound') || str_contains($lower, 'audio') => 'audio',
            str_contains($lower, 'web') || str_contains($lower, 'tiktok') => 'web',
            default => 'strategy',
        };
    }
}
