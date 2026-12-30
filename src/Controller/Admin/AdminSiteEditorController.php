<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\JourneyEntry;
use App\Entity\Project;
use App\Enum\ProjectCategory;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Service\MediaLibraryService;
use App\Service\SiteContentEditorService;
use App\Service\SiteContentProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/editeur')]
final class AdminSiteEditorController extends AbstractController
{
    private const PAGES = [
        'accueil' => ['label' => 'Accueil', 'previewRoute' => 'app_home'],
        'en-cuisine' => ['label' => 'En cuisine', 'previewRoute' => 'app_about'],
        'a-la-carte' => ['label' => 'À la carte', 'previewRoute' => 'app_projects'],
        'le-parcours' => ['label' => 'Le parcours', 'previewRoute' => 'app_journey'],
        'la-reservation' => ['label' => 'La réservation', 'previewRoute' => 'app_contact'],
    ];

    public function __construct(
        private readonly SiteContentProvider $contentProvider,
        private readonly SiteContentEditorService $editorService,
        private readonly ProjectRepository $projectRepository,
        private readonly JourneyEntryRepository $journeyRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('/sauvegarder-contenu', name: 'app_admin_editor_save_content', methods: ['POST'])]
    public function saveContent(Request $request): JsonResponse
    {
        $payload = $this->decodePayload($request);
        if (!$this->isCsrfTokenValid('editor_save_content', (string) ($payload['_csrf_token'] ?? ''))) {
            return new JsonResponse(['ok' => false, 'errors' => ['Jeton CSRF invalide.']], Response::HTTP_FORBIDDEN);
        }

        $section = (string) ($payload['section'] ?? '');
        $result = $this->editorService->saveSection($section, $payload);

        if (!$result['ok']) {
            return new JsonResponse($result, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->contentProvider->flush();

        return new JsonResponse($result);
    }

    #[Route('/projet/{id}/rapide', name: 'app_admin_editor_project_quick', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function quickSaveProject(Request $request, Project $project): JsonResponse
    {
        $payload = $this->decodePayload($request);
        if (!$this->isCsrfTokenValid('editor_project_quick', (string) ($payload['_csrf_token'] ?? ''))) {
            return new JsonResponse(['ok' => false, 'errors' => ['Jeton CSRF invalide.']], Response::HTTP_FORBIDDEN);
        }

        $title = trim((string) ($payload['title'] ?? ''));
        if ($title === '') {
            return new JsonResponse(['ok' => false, 'errors' => ['Le titre du projet est obligatoire.']], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $coverRaw = trim((string) ($payload['cover'] ?? ''));
        if ($coverRaw !== '') {
            $coverNorm = MediaLibraryService::normalizeMediaPath($coverRaw);
            if (!MediaLibraryService::isValidMediaPath($coverNorm)) {
                return new JsonResponse(['ok' => false, 'errors' => ['Le chemin de l’image de couverture est invalide.']], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $project->setCover($coverNorm);
        }

        $category = ProjectCategory::tryFrom((string) ($payload['category'] ?? '')) ?? $project->getCategory();
        $project
            ->setTitle($title)
            ->setSubtitle(trim((string) ($payload['subtitle'] ?? '')))
            ->setCategory($category)
            ->setCategoryLabel($category->label())
            ->setDiscipline(trim((string) ($payload['discipline'] ?? '')))
            ->setYearLabel(trim((string) ($payload['yearLabel'] ?? '')))
            ->setSummary(trim((string) ($payload['summary'] ?? '')))
            ->setPublished(SiteContentEditorService::toBool($payload['published'] ?? false));

        $violations = $this->validator->validate($project);
        if ($violations->count() > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = (string) $violation->getMessage();
            }

            return new JsonResponse(['ok' => false, 'errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return new JsonResponse([
            'ok' => true,
            'message' => sprintf('Projet « %s » mis à jour.', $project->getTitle()),
            'project' => [
                'id' => $project->getId(),
                'title' => $project->getTitle(),
                'subtitle' => $project->getSubtitle(),
                'category' => $project->getCategory()->value,
                'categoryLabel' => $project->getCategory()->label(),
                'discipline' => $project->getDiscipline(),
                'yearLabel' => $project->getYearLabel(),
                'summary' => $project->getSummary(),
                'cover' => $project->getCover(),
                'published' => $project->isPublished(),
            ],
        ]);
    }

    #[Route('/projet/{id}/publier', name: 'app_admin_editor_project_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleProject(Request $request, Project $project): JsonResponse
    {
        $payload = $this->decodePayload($request);
        if (!$this->isCsrfTokenValid('editor_project_quick', (string) ($payload['_csrf_token'] ?? ''))) {
            return new JsonResponse(['ok' => false, 'errors' => ['Jeton CSRF invalide.']], Response::HTTP_FORBIDDEN);
        }

        $project->setPublished(!$project->isPublished());
        $this->entityManager->flush();

        return new JsonResponse([
            'ok' => true,
            'published' => $project->isPublished(),
            'message' => $project->isPublished()
                ? sprintf('« %s » est maintenant publié.', $project->getTitle())
                : sprintf('« %s » est passé en brouillon.', $project->getTitle()),
        ]);
    }

    #[Route('/parcours/{id}/rapide', name: 'app_admin_editor_journey_quick', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function quickSaveJourney(Request $request, JourneyEntry $entry): JsonResponse
    {
        $payload = $this->decodePayload($request);
        if (!$this->isCsrfTokenValid('editor_journey_quick', (string) ($payload['_csrf_token'] ?? ''))) {
            return new JsonResponse(['ok' => false, 'errors' => ['Jeton CSRF invalide.']], Response::HTTP_FORBIDDEN);
        }

        $title = trim((string) ($payload['title'] ?? ''));
        $organization = trim((string) ($payload['organization'] ?? ''));
        $period = trim((string) ($payload['period'] ?? ''));
        $errors = [];
        if ($title === '') {
            $errors[] = 'L’intitulé est obligatoire.';
        }
        if ($organization === '') {
            $errors[] = 'L’organisation ou le lieu est obligatoire.';
        }
        if ($period === '') {
            $errors[] = 'La période est obligatoire.';
        }

        $imageRaw = trim((string) ($payload['image'] ?? ''));
        $normalizedImage = null;
        if ($imageRaw !== '') {
            $norm = MediaLibraryService::normalizeMediaPath($imageRaw);
            if (!MediaLibraryService::isValidMediaPath($norm)) {
                $errors[] = 'Le chemin de la photo est invalide.';
            } else {
                $normalizedImage = $norm;
            }
        }

        if ($errors !== []) {
            return new JsonResponse(['ok' => false, 'errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $bulletsRaw = (string) ($payload['bullets'] ?? '');
        $bullets = preg_split('/\R/', $bulletsRaw) ?: [];

        $entry
            ->setTitle($title)
            ->setOrganization($organization)
            ->setPeriod($period)
            ->setBadge((string) ($payload['badge'] ?? ''))
            ->setBullets($bullets)
            ->setImage($normalizedImage)
            ->setIsPublished(SiteContentEditorService::toBool($payload['isPublished'] ?? false));

        $violations = $this->validator->validate($entry);
        if ($violations->count() > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = (string) $violation->getMessage();
            }

            return new JsonResponse(['ok' => false, 'errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return new JsonResponse([
            'ok' => true,
            'message' => sprintf('Étape « %s » mise à jour.', $entry->getTitle()),
            'entry' => [
                'id' => $entry->getId(),
                'section' => $entry->getSection(),
                'title' => $entry->getTitle(),
                'organization' => $entry->getOrganization(),
                'period' => $entry->getPeriod(),
                'badge' => $entry->getBadge() ?? '',
                'image' => $entry->getImage() ?? '',
                'bulletsText' => implode("\n", $entry->getBullets()),
                'isPublished' => $entry->isPublished(),
            ],
        ]);
    }

    #[Route('/parcours/{id}/publier', name: 'app_admin_editor_journey_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleJourney(Request $request, JourneyEntry $entry): JsonResponse
    {
        $payload = $this->decodePayload($request);
        if (!$this->isCsrfTokenValid('editor_journey_quick', (string) ($payload['_csrf_token'] ?? ''))) {
            return new JsonResponse(['ok' => false, 'errors' => ['Jeton CSRF invalide.']], Response::HTTP_FORBIDDEN);
        }

        $entry->setIsPublished(!$entry->isPublished());
        $this->entityManager->flush();

        return new JsonResponse([
            'ok' => true,
            'isPublished' => $entry->isPublished(),
            'message' => $entry->isPublished()
                ? sprintf('« %s » est maintenant visible.', $entry->getTitle())
                : sprintf('« %s » est maintenant masqué.', $entry->getTitle()),
        ]);
    }

    #[Route('/{page}', name: 'app_admin_editor', defaults: ['page' => 'accueil'], methods: ['GET'])]
    public function index(string $page): Response
    {
        if (!array_key_exists($page, self::PAGES)) {
            throw $this->createNotFoundException('Cette page de l’éditeur n’existe pas.');
        }

        $meta = self::PAGES[$page];
        $context = [
            'page' => $page,
            'pageLabel' => $meta['label'],
            'previewRoute' => $meta['previewRoute'],
            'pagesNav' => self::PAGES,
            'categories' => ProjectCategory::cases(),
            'projects' => [],
            'journeyGroups' => [],
            'allJourneyEntries' => [],
        ];

        if ($page === 'accueil') {
            $bio = $this->contentProvider->getHomeBio();
            $skills = $this->contentProvider->getSkillsColumns();
            $skillEntries = [];
            foreach ($skills as $colTitle => $colItems) {
                $skillEntries[] = ['title' => $colTitle, 'items' => implode("\n", $colItems)];
            }
            while (count($skillEntries) < 2) {
                $skillEntries[] = ['title' => '', 'items' => ''];
            }

            $context = array_merge($context, [
                'hero' => $this->contentProvider->getHomeHero(),
                'status' => $this->contentProvider->getAlternanceStatus(),
                'bioTitle' => (string) ($bio['title'] ?? 'Mais qui suis-je ?'),
                'bioImages' => array_replace(SiteContentProvider::DEFAULT_BIO_IMAGES, $bio['images'] ?? []),
                'bioDefaultImages' => SiteContentProvider::DEFAULT_BIO_IMAGES,
                'bioText' => implode("\n\n", $bio['paragraphs'] ?? []),
                'skillEntries' => $skillEntries,
                'appearance' => $this->contentProvider->getAppearance(),
                'blocksJson' => json_encode($this->contentProvider->getPageBlocks(SiteContentProvider::KEY_HOME_BLOCKS), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '[]',
                'projects' => $this->projectRepository->findAllOrdered(),
            ]);
        } elseif ($page === 'en-cuisine') {
            $about = $this->contentProvider->getAboutData();
            $langsText = [];
            foreach ($about['languages'] ?? [] as $lang) {
                $langsText[] = ($lang['name'] ?? '') . ' : ' . ($lang['level'] ?? '');
            }

            $defaultHats = $this->contentProvider->getDefaults()[SiteContentProvider::KEY_ABOUT_PROFILE]['hats'] ?? [];
            $context = array_merge($context, [
                'about' => $about,
                'aboutDefaultIntroPhoto' => SiteContentProvider::DEFAULT_ABOUT_INTRO_PHOTO,
                'aboutDefaultHats' => $defaultHats,
                'aboutPresentationText' => implode("\n\n", $about['presentationParagraphs'] ?? []),
                'passionsText' => implode("\n", $about['passions'] ?? []),
                'qualitiesText' => implode("\n", $about['qualities'] ?? []),
                'valuesText' => implode("\n", $about['values'] ?? []),
                'technicalSkillsText' => implode("\n", $about['technicalSkills'] ?? []),
                'languagesText' => implode("\n", $langsText),
                'blocksJson' => json_encode($this->contentProvider->getPageBlocks(SiteContentProvider::KEY_ABOUT_BLOCKS), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '[]',
            ]);
        } elseif ($page === 'a-la-carte') {
            $context['projects'] = $this->projectRepository->findAllOrdered();
        } elseif ($page === 'le-parcours') {
            $stages = $this->journeyRepository->findAllBySection(JourneyEntry::SECTION_STAGES);
            $experiences = $this->journeyRepository->findAllBySection(JourneyEntry::SECTION_EXPERIENCES);
            $benevolat = $this->journeyRepository->findAllBySection(JourneyEntry::SECTION_BENEVOLAT);
            $formations = $this->journeyRepository->findAllBySection(JourneyEntry::SECTION_FORMATIONS);

            $context = array_merge($context, [
                'highlight' => $this->contentProvider->get(SiteContentProvider::KEY_JOURNEY_HIGHLIGHT),
                'defaultHighlightImage' => SiteContentProvider::DEFAULT_HIGHLIGHT_IMAGE,
                'blocksJson' => json_encode($this->contentProvider->getPageBlocks(SiteContentProvider::KEY_JOURNEY_BLOCKS), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '[]',
                'journeyGroups' => [
                    ['title' => 'Stage en communication', 'key' => JourneyEntry::SECTION_STAGES, 'entries' => $stages],
                    ['title' => 'Expériences professionnelles', 'key' => JourneyEntry::SECTION_EXPERIENCES, 'entries' => $experiences],
                    ['title' => 'Bénévolat', 'key' => JourneyEntry::SECTION_BENEVOLAT, 'entries' => $benevolat],
                    ['title' => 'Formations', 'key' => JourneyEntry::SECTION_FORMATIONS, 'entries' => $formations],
                ],
                'allJourneyEntries' => array_merge($stages, $experiences, $benevolat, $formations),
            ]);
        } elseif ($page === 'la-reservation') {
            $context = array_merge($context, [
                'status' => $this->contentProvider->getAlternanceStatus(),
                'contact' => $this->contentProvider->getContactInfo(),
            ]);
        }

        return $this->render('admin/editor/index.html.twig', $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePayload(Request $request): array
    {
        $decoded = json_decode((string) $request->getContent(), true);
        if (is_array($decoded)) {
            return $decoded;
        }

        return $request->request->all();
    }
}
