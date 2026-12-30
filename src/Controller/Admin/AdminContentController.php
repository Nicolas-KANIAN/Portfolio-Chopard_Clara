<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\SiteContentEditorService;
use App\Service\SiteContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/contenus')]
final class AdminContentController extends AbstractController
{
    public function __construct(
        private readonly SiteContentProvider $contentProvider,
        private readonly SiteContentEditorService $editorService,
    ) {
    }

    #[Route('', name: 'app_admin_contents', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $tab = (string) $request->query->get('onglet', 'accueil');
        if ($tab === 'coordonnees') {
            $tab = 'reservation';
        }
        if (!in_array($tab, ['accueil', 'cuisine', 'reservation'], true)) {
            $tab = 'accueil';
        }

        if ($request->isMethod('POST')) {
            $csrfTab = (string) $request->query->get('onglet', $tab);
            if (
                !$this->isCsrfTokenValid('contents_' . $tab, (string) $request->request->get('_csrf_token'))
                && !$this->isCsrfTokenValid('contents_' . $csrfTab, (string) $request->request->get('_csrf_token'))
            ) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $data = $request->request->all();
            $sections = match ($tab) {
                'accueil' => ['home_hero', 'home_bio', 'home_skills', 'home_blocks'],
                'cuisine' => ['about_intro', 'about_hats', 'about_pillars', 'about_expertise', 'about_blocks'],
                default => ['reservation_availability', 'reservation_contact'],
            };

            $errors = [];
            $warnings = [];
            $savedSections = 0;
            foreach ($sections as $section) {
                if (str_ends_with($section, '_blocks') && !array_key_exists('contentBlocksJson', $data)) {
                    continue;
                }
                $result = $this->editorService->saveSection($section, $data);
                if (!$result['ok']) {
                    $errors = array_merge($errors, $result['errors']);
                } else {
                    $savedSections++;
                }
                if ($result['warnings'] !== []) {
                    $warnings = array_merge($warnings, $result['warnings']);
                }
            }

            $this->contentProvider->flush();

            if ($errors === [] && $warnings === []) {
                $this->addFlash('success', 'Les textes et images ont bien été enregistrés et sont visibles sur le site.');
            } else {
                if ($savedSections > 0) {
                    $this->addFlash('success', 'Les modifications valides ont été enregistrées.');
                }
                foreach (array_merge($errors, $warnings) as $msg) {
                    $this->addFlash('error', $msg);
                }
            }

            $params = ['onglet' => $tab];
            $retour = SiteContentEditorService::sanitizeAdminReturnUrl($request->query->getString('retour', ''));
            if ($retour !== null) {
                $params['retour'] = $retour;
            }

            return $this->redirectToRoute('app_admin_contents', $params);
        }

        $hero = $this->contentProvider->getHomeHero();
        $bio = $this->contentProvider->getHomeBio();
        $status = $this->contentProvider->getAlternanceStatus();
        $skills = $this->contentProvider->getSkillsColumns();
        $skillEntries = [];
        foreach ($skills as $colTitle => $colItems) {
            $skillEntries[] = ['title' => $colTitle, 'items' => implode("\n", $colItems)];
        }
        while (count($skillEntries) < 2) {
            $skillEntries[] = ['title' => '', 'items' => ''];
        }

        $about = $this->contentProvider->getAboutData();
        $contact = $this->contentProvider->getContactInfo();
        $highlight = $this->contentProvider->get(SiteContentProvider::KEY_JOURNEY_HIGHLIGHT);

        $langsText = [];
        foreach ($about['languages'] ?? [] as $lang) {
            $langsText[] = ($lang['name'] ?? '') . ' : ' . ($lang['level'] ?? '');
        }

        $pageBlocksKey = match ($tab) {
            'accueil' => SiteContentProvider::KEY_HOME_BLOCKS,
            'cuisine' => SiteContentProvider::KEY_ABOUT_BLOCKS,
            default => null,
        };

        return $this->render('admin/contents/index.html.twig', [
            'tab' => $tab,
            'hero' => $hero,
            'bioTitle' => (string) ($bio['title'] ?? 'Mais qui suis-je ?'),
            'bioImages' => array_replace(SiteContentProvider::DEFAULT_BIO_IMAGES, $bio['images'] ?? []),
            'bioDefaultImages' => SiteContentProvider::DEFAULT_BIO_IMAGES,
            'bioText' => implode("\n\n", $bio['paragraphs'] ?? []),
            'status' => $status,
            'skillEntries' => $skillEntries,
            'about' => $about,
            'aboutDefaultIntroPhoto' => SiteContentProvider::DEFAULT_ABOUT_INTRO_PHOTO,
            'aboutPresentationText' => implode("\n\n", $about['presentationParagraphs'] ?? []),
            'passionsText' => implode("\n", $about['passions'] ?? []),
            'qualitiesText' => implode("\n", $about['qualities'] ?? []),
            'valuesText' => implode("\n", $about['values'] ?? []),
            'technicalSkillsText' => implode("\n", $about['technicalSkills'] ?? []),
            'languagesText' => implode("\n", $langsText),
            'contact' => $contact,
            'highlight' => $highlight,
            'defaultHighlightImage' => SiteContentProvider::DEFAULT_HIGHLIGHT_IMAGE,
            'blocksJson' => $pageBlocksKey !== null
                ? (json_encode($this->contentProvider->getPageBlocks($pageBlocksKey), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '[]')
                : '[]',
        ]);
    }
}
