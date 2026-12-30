<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\JourneyEntry;
use App\Repository\JourneyEntryRepository;
use App\Service\MediaLibraryService;
use App\Service\MediaUploader;
use App\Service\SiteContentEditorService;
use App\Service\SiteContentProvider;
use App\Service\SortableOrderService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/parcours')]
final class AdminJourneyController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly JourneyEntryRepository $journeyRepository,
        private readonly MediaUploader $mediaUploader,
        private readonly SortableOrderService $orderService,
        private readonly SiteContentProvider $contentProvider,
        private readonly SiteContentEditorService $editorService,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'app_admin_journey', methods: ['GET'])]
    public function index(): Response
    {
        $grouped = [
            JourneyEntry::SECTION_STAGES => [],
            JourneyEntry::SECTION_EXPERIENCES => [],
            JourneyEntry::SECTION_BENEVOLAT => [],
            JourneyEntry::SECTION_FORMATIONS => [],
        ];
        foreach ($this->journeyRepository->findAllOrdered() as $entry) {
            if (isset($grouped[$entry->getSection()])) {
                $grouped[$entry->getSection()][] = $entry;
            }
        }

        return $this->render('admin/journey/index.html.twig', [
            'stages' => $grouped[JourneyEntry::SECTION_STAGES],
            'experiences' => $grouped[JourneyEntry::SECTION_EXPERIENCES],
            'benevolat' => $grouped[JourneyEntry::SECTION_BENEVOLAT],
            'formations' => $grouped[JourneyEntry::SECTION_FORMATIONS],
            'highlight' => $this->contentProvider->get(SiteContentProvider::KEY_JOURNEY_HIGHLIGHT),
            'defaultHighlightImage' => SiteContentProvider::DEFAULT_HIGHLIGHT_IMAGE,
        ]);
    }

    #[Route('/experience-marquante', name: 'app_admin_journey_highlight', methods: ['POST'])]
    public function saveHighlight(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('journey_highlight', (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $result = $this->editorService->saveSection('journey_highlight', $request->request->all());
        if ($result['ok']) {
            $this->contentProvider->flush();
            $this->addFlash('success', $result['message']);
        } else {
            foreach ($result['errors'] as $err) {
                $this->addFlash('error', $err);
            }
        }

        return $this->redirectToRoute('app_admin_journey');
    }

    #[Route('/nouveau', name: 'app_admin_journey_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $section = (string) $request->query->get('section', JourneyEntry::SECTION_EXPERIENCES);
        if (!array_key_exists($section, JourneyEntry::SECTIONS)) {
            $section = JourneyEntry::SECTION_EXPERIENCES;
        }

        $entry = (new JourneyEntry())
            ->setSection($section)
            ->setPosition($this->journeyRepository->findNextPosition($section))
            ->setIsPublished(true);

        if ($request->isMethod('POST')) {
            return $this->handleSave($request, $entry, true);
        }

        return $this->renderForm($entry, true, Response::HTTP_OK, SiteContentEditorService::sanitizeReturnUrl($request->query->getString('retour', '')));
    }

    #[Route('/{id}/modifier', name: 'app_admin_journey_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, JourneyEntry $entry): Response
    {
        if ($request->isMethod('POST')) {
            return $this->handleSave($request, $entry, false);
        }

        return $this->renderForm($entry, false, Response::HTTP_OK, SiteContentEditorService::sanitizeReturnUrl($request->query->getString('retour', '')));
    }

    #[Route('/{id}/publier', name: 'app_admin_journey_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, JourneyEntry $entry): Response
    {
        if (!$this->isCsrfTokenValid('journey_toggle_' . $entry->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $entry->setIsPublished(!$entry->isPublished());
        $this->entityManager->flush();

        $this->addFlash('success', $entry->isPublished() ? 'L’entrée est maintenant visible sur le site.' : 'L’entrée est maintenant masquée.');

        return $this->redirectToRoute('app_admin_journey');
    }

    #[Route('/{id}/deplacer/{direction}', name: 'app_admin_journey_move', requirements: ['id' => '\d+', 'direction' => 'up|down'], methods: ['POST'])]
    public function move(Request $request, JourneyEntry $entry, string $direction): Response
    {
        if (!$this->isCsrfTokenValid('journey_move_' . $entry->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $items = $this->journeyRepository->findAllBySection($entry->getSection());
        if ($this->orderService->move($items, $entry, $direction)) {
            $this->entityManager->flush();
            $this->addFlash('success', 'L’ordre a été mis à jour.');
        }

        return $this->redirectToRoute('app_admin_journey');
    }

    #[Route('/reordonner', name: 'app_admin_journey_reorder', methods: ['POST'])]
    public function reorder(Request $request): JsonResponse
    {
        $payload = json_decode((string) $request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Requête JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        if (!$this->isCsrfTokenValid('journey_reorder', (string) ($payload['_csrf_token'] ?? ''))) {
            return new JsonResponse(['error' => 'Jeton CSRF invalide.'], Response::HTTP_FORBIDDEN);
        }

        $section = (string) ($payload['section'] ?? '');
        if (!array_key_exists($section, JourneyEntry::SECTIONS)) {
            return new JsonResponse(['error' => 'Rubrique invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $rawIds = $payload['ids'] ?? [];
        if (!is_array($rawIds) || $rawIds === []) {
            return new JsonResponse(['error' => 'Aucun identifiant fourni.'], Response::HTTP_BAD_REQUEST);
        }

        if ($this->orderService->reorder($this->journeyRepository->findAllBySection($section), $rawIds)) {
            $this->entityManager->flush();
        }

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/{id}/supprimer', name: 'app_admin_journey_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, JourneyEntry $entry): Response
    {
        if (!$this->isCsrfTokenValid('journey_delete_' . $entry->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->entityManager->remove($entry);
        $this->entityManager->flush();

        $this->addFlash('success', 'L’entrée du parcours a été supprimée.');

        $returnUrl = SiteContentEditorService::sanitizeReturnUrl(
            $request->request->getString('retour', '') ?: $request->query->getString('retour', '')
        );
        if ($returnUrl !== null) {
            return $this->redirect($returnUrl);
        }

        return $this->redirectToRoute('app_admin_journey');
    }

    private function handleSave(Request $request, JourneyEntry $entry, bool $isNew): Response
    {
        $tokenId = $isNew ? 'journey_new' : 'journey_edit_' . $entry->getId();
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $title = trim((string) $request->request->get('title', ''));
        $org = trim((string) $request->request->get('organization', ''));
        $period = trim((string) $request->request->get('period', ''));
        $section = (string) $request->request->get('section', JourneyEntry::SECTION_EXPERIENCES);

        if (!array_key_exists($section, JourneyEntry::SECTIONS)) {
            $section = JourneyEntry::SECTION_EXPERIENCES;
        }

        $bulletsRaw = (string) $request->request->get('bullets', '');
        $bullets = preg_split('/\R/', $bulletsRaw) ?: [];

        $skillsRaw = (string) $request->request->get('skills', '');
        $skills = explode(',', $skillsRaw);

        // Réhydratation complète avant validation (zéro perte de saisie en cas d'erreur 422)
        $entry
            ->setSection($section)
            ->setTitle($title)
            ->setOrganization($org)
            ->setPeriod($period)
            ->setBadge((string) $request->request->get('badge', ''))
            ->setBullets($bullets)
            ->setSkills($skills)
            ->setImageAlt((string) $request->request->get('imageAlt', ''))
            ->setIsPortrait($request->request->getBoolean('isPortrait'))
            ->setIsUpcoming($request->request->getBoolean('isUpcoming'))
            ->setIsPublished($request->request->getBoolean('isPublished'));

        $returnUrl = SiteContentEditorService::sanitizeReturnUrl(
            $request->request->getString('retour', '') ?: $request->query->getString('retour', '')
        );

        if ($title === '' || $org === '' || $period === '') {
            $this->addFlash('error', 'L’intitulé, l’établissement et la période sont obligatoires.');

            return $this->renderForm($entry, $isNew, Response::HTTP_UNPROCESSABLE_ENTITY, $returnUrl);
        }

        $violations = $this->validator->validate($entry);
        if ($violations->count() > 0) {
            $this->addFlash('error', (string) $violations->get(0)->getMessage());

            return $this->renderForm($entry, $isNew, Response::HTTP_UNPROCESSABLE_ENTITY, $returnUrl);
        }

        $imageFile = $request->files->get('imageFile');
        if ($request->request->getBoolean('removeImage')) {
            $entry->setImage(null);
        } elseif (!$imageFile instanceof UploadedFile) {
            $selectedImage = MediaLibraryService::normalizeMediaPath((string) $request->request->get('imagePath', ''));
            if ($selectedImage !== '') {
                if (!MediaLibraryService::isValidMediaPath($selectedImage)) {
                    $this->addFlash('error', 'Le chemin de la photo est invalide (format attendu : uploads/... ou images/...).');

                    return $this->renderForm($entry, $isNew, Response::HTTP_UNPROCESSABLE_ENTITY, $returnUrl);
                }
                $entry->setImage($selectedImage);
            }
        }

        if ($imageFile instanceof UploadedFile) {
            try {
                $path = $this->mediaUploader->uploadImage($imageFile, 'parcours', $org !== '' ? $org : $title);
                $entry->setImage($path);
            } catch (\Throwable $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->renderForm($entry, $isNew, Response::HTTP_UNPROCESSABLE_ENTITY, $returnUrl);
            }
        }

        if ($isNew) {
            $entry->setPosition($this->journeyRepository->findNextPosition($section));
            $this->entityManager->persist($entry);
        }
        $this->entityManager->flush();

        $this->addFlash('success', $isNew ? 'L’entrée a été ajoutée au parcours.' : 'L’entrée du parcours a été mise à jour.');

        if ($returnUrl !== null) {
            return $this->redirect($returnUrl);
        }

        return $this->redirectToRoute('app_admin_journey');
    }

    private function renderForm(JourneyEntry $entry, bool $isNew, int $status = Response::HTTP_OK, ?string $returnUrl = null): Response
    {
        return $this->render('admin/journey/form.html.twig', [
            'entry' => $entry,
            'isNew' => $isNew,
            'returnUrl' => $returnUrl,
            'sections' => JourneyEntry::SECTIONS,
            'bulletsText' => implode("\n", $entry->getBullets()),
            'skillsText' => implode(', ', $entry->getSkills()),
            'initialDirty' => $status === Response::HTTP_UNPROCESSABLE_ENTITY,
        ], new Response('', $status));
    }
}
