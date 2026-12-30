<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\ContentBlockSanitizer;
use App\Service\MediaLibraryService;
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
        private readonly ContentBlockSanitizer $blockSanitizer,
    ) {
    }

    #[Route('', name: 'app_admin_contents', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $tab = (string) $request->query->get('onglet', 'accueil');
        if (!in_array($tab, ['accueil', 'cuisine', 'coordonnees'], true)) {
            $tab = 'accueil';
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('contents_' . $tab, (string) $request->request->get('_csrf_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            if ($tab === 'accueil') {
                $warnings = $this->saveHome($request);
            } elseif ($tab === 'cuisine') {
                $warnings = $this->saveAbout($request);
            } else {
                $warnings = $this->saveContactAndHighlight($request);
            }

            $this->contentProvider->flush();

            if ($warnings === []) {
                $this->addFlash('success', 'Les textes et images ont bien été enregistrés et sont visibles sur le site.');
            } else {
                $this->addFlash('success', 'Les modifications valides ont été enregistrées.');
                foreach ($warnings as $warning) {
                    $this->addFlash('error', $warning);
                }
            }

            $params = ['onglet' => $tab];
            $retour = trim((string) $request->query->get('retour', ''));
            if ($retour !== '' && str_starts_with($retour, '/') && !str_starts_with($retour, '//')) {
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
            default => SiteContentProvider::KEY_JOURNEY_BLOCKS,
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
            'blocksJson' => json_encode($this->contentProvider->getPageBlocks($pageBlocksKey), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '[]',
        ]);
    }

    /**
     * @return list<string>
     */
    private function saveHome(Request $request): array
    {
        $warnings = [];

        $this->contentProvider->save(SiteContentProvider::KEY_HOME_HERO, [
            'eyebrow' => trim((string) $request->request->get('hero_eyebrow', '')),
            'title' => trim((string) $request->request->get('hero_title', '')),
            'subtitle' => trim((string) $request->request->get('hero_subtitle', '')),
            'lead' => trim((string) $request->request->get('hero_lead', '')),
        ], false);

        $bioImages = [
            'dish' => MediaLibraryService::safeMediaPath((string) $request->request->get('bio_img_dish'), SiteContentProvider::DEFAULT_BIO_IMAGES['dish']),
            'portrait' => MediaLibraryService::safeMediaPath((string) $request->request->get('bio_img_portrait'), SiteContentProvider::DEFAULT_BIO_IMAGES['portrait']),
            'spices' => MediaLibraryService::safeMediaPath((string) $request->request->get('bio_img_spices'), SiteContentProvider::DEFAULT_BIO_IMAGES['spices']),
        ];

        $paragraphs = $this->splitParagraphs((string) $request->request->get('bio_paragraphs', ''));
        $this->contentProvider->save(SiteContentProvider::KEY_HOME_BIO, [
            'title' => trim((string) $request->request->get('bio_title', 'Mais qui suis-je ?')),
            'images' => $bioImages,
            'paragraphs' => $paragraphs,
        ], false);

        $currentStatus = $this->contentProvider->getAlternanceStatus();
        $this->contentProvider->save(SiteContentProvider::KEY_STATUS_ALTERNANCE, [
            'shortLabel' => trim((string) $request->request->get('status_short', $currentStatus['shortLabel'] ?? '')),
            'heroMeta' => trim((string) $request->request->get('status_hero_meta', $currentStatus['heroMeta'] ?? '')),
            'contactTitle' => trim((string) $request->request->get('status_contact_title', $currentStatus['contactTitle'] ?? '')),
            'contactText' => trim((string) $request->request->get('status_contact_text', $currentStatus['contactText'] ?? '')),
        ], false);

        $columns = [];
        for ($i = 0; $i < 2; $i++) {
            $colTitle = trim((string) $request->request->get('skill_title_' . $i, ''));
            $colItems = $this->splitLines((string) $request->request->get('skill_items_' . $i, ''));
            if ($colTitle !== '' && $colItems !== []) {
                $columns[$colTitle] = $colItems;
            }
        }
        if ($columns !== []) {
            $this->contentProvider->save(SiteContentProvider::KEY_SKILLS_COLUMNS, ['columns' => $columns], false);
        } else {
            $warnings[] = 'Les colonnes « Les savoir-faire » étaient vides : les anciennes valeurs ont été conservées.';
        }

        $blocksJson = $request->request->get('contentBlocksJson');
        if (is_string($blocksJson)) {
            $this->contentProvider->save(SiteContentProvider::KEY_HOME_BLOCKS, [
                'blocks' => $this->blockSanitizer->sanitizeFromJson($blocksJson),
            ], false);
        }

        return $warnings;
    }

    /**
     * @return list<string>
     */
    private function saveAbout(Request $request): array
    {
        $warnings = [];
        $current = $this->contentProvider->getAboutData();
        $defaultHats = $this->contentProvider->getDefaults()[SiteContentProvider::KEY_ABOUT_PROFILE]['hats'];
        $hats = $current['hats'] ?? $defaultHats;
        for ($i = 0; $i < 2; $i++) {
            if (isset($hats[$i])) {
                $hats[$i]['title'] = trim((string) $request->request->get('hat_title_' . $i, $hats[$i]['title'] ?? ''));
                $hats[$i]['text'] = trim((string) $request->request->get('hat_text_' . $i, $hats[$i]['text'] ?? ''));
                $defaultHatImg = $defaultHats[$i]['image'] ?? $hats[$i]['image'] ?? '';
                $hats[$i]['image'] = MediaLibraryService::safeMediaPath((string) $request->request->get('hat_image_' . $i), $defaultHatImg);
            }
        }

        $languages = [];
        $invalidLanguages = [];
        foreach ($this->splitLines((string) $request->request->get('languages', '')) as $line) {
            if (str_contains($line, ':')) {
                [$name, $level] = array_map('trim', explode(':', $line, 2));
                if ($name !== '' && $level !== '') {
                    $languages[] = ['name' => $name, 'level' => $level];
                } else {
                    $invalidLanguages[] = $line;
                }
            } else {
                $invalidLanguages[] = $line;
            }
        }
        if ($invalidLanguages !== []) {
            $warnings[] = 'Langue(s) ignorée(s) faute de format « Langue : Niveau » : ' . implode(', ', $invalidLanguages) . '.';
        }

        $this->contentProvider->save(SiteContentProvider::KEY_ABOUT_PROFILE, [
            'subtitle' => trim((string) $request->request->get('about_subtitle', $current['subtitle'] ?? '')),
            'introPhoto' => MediaLibraryService::safeMediaPath((string) $request->request->get('about_intro_photo'), SiteContentProvider::DEFAULT_ABOUT_INTRO_PHOTO),
            'introPhotoAlt' => trim((string) $request->request->get('about_intro_photo_alt', $current['introPhotoAlt'] ?? '')),
            'presentationParagraphs' => $this->splitParagraphs((string) $request->request->get('about_presentation', '')),
            'hats' => $hats,
            'passions' => $this->splitLines((string) $request->request->get('passions', '')),
            'qualities' => $this->splitLines((string) $request->request->get('qualities', '')),
            'values' => $this->splitLines((string) $request->request->get('values', '')),
            'technicalSkills' => $this->splitLines((string) $request->request->get('technical_skills', '')),
            'languages' => $languages !== [] ? $languages : ($current['languages'] ?? []),
        ], false);

        $blocksJson = $request->request->get('contentBlocksJson');
        if (is_string($blocksJson)) {
            $this->contentProvider->save(SiteContentProvider::KEY_ABOUT_BLOCKS, [
                'blocks' => $this->blockSanitizer->sanitizeFromJson($blocksJson),
            ], false);
        }

        return $warnings;
    }

    /**
     * @return list<string>
     */
    private function saveContactAndHighlight(Request $request): array
    {
        $warnings = [];
        $current = $this->contentProvider->getContactInfo();
        $linkedin = trim((string) $request->request->get('linkedin_url', $current['linkedinUrl']));
        if ($linkedin !== '' && !preg_match('#^https?://#i', $linkedin)) {
            if (preg_match('#^[a-z0-9.-]+\.[a-z]{2,}/#i', $linkedin) === 1) {
                $linkedin = 'https://' . ltrim($linkedin, '/');
            } else {
                $warnings[] = 'Lien LinkedIn invalide : il doit commencer par https://. L’ancien lien a été conservé.';
                $linkedin = $current['linkedinUrl'];
            }
        }

        $this->contentProvider->save(SiteContentProvider::KEY_CONTACT_INFO, [
            'email' => trim((string) $request->request->get('contact_email', $current['email'])),
            'phone' => trim((string) $request->request->get('contact_phone', $current['phone'])),
            'linkedinUrl' => $linkedin,
            'city' => trim((string) $request->request->get('contact_city', $current['city'])),
            'mobility' => trim((string) $request->request->get('contact_mobility', $current['mobility'])),
        ], false);

        $currentHighlight = $this->contentProvider->get(SiteContentProvider::KEY_JOURNEY_HIGHLIGHT);
        $this->contentProvider->save(SiteContentProvider::KEY_JOURNEY_HIGHLIGHT, array_merge($currentHighlight, [
            'badge' => trim((string) $request->request->get('hl_badge', $currentHighlight['badge'] ?? '')),
            'title' => trim((string) $request->request->get('hl_title', $currentHighlight['title'] ?? '')),
            'period' => trim((string) $request->request->get('hl_period', $currentHighlight['period'] ?? '')),
            'quote' => trim((string) $request->request->get('hl_quote', $currentHighlight['quote'] ?? '')),
            'description' => trim((string) $request->request->get('hl_description', $currentHighlight['description'] ?? '')),
            'image' => MediaLibraryService::safeMediaPath((string) $request->request->get('hl_image'), SiteContentProvider::DEFAULT_HIGHLIGHT_IMAGE),
        ]), false);

        $blocksJson = $request->request->get('contentBlocksJson');
        if (is_string($blocksJson)) {
            $this->contentProvider->save(SiteContentProvider::KEY_JOURNEY_BLOCKS, [
                'blocks' => $this->blockSanitizer->sanitizeFromJson($blocksJson),
            ], false);
        }

        return $warnings;
    }

    /**
     * @return list<string>
     */
    private function splitParagraphs(string $raw): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R{2,}/', $raw) ?: []),
            static fn (string $v): bool => $v !== ''
        ));
    }

    /**
     * @return list<string>
     */
    private function splitLines(string $raw): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R/', $raw) ?: []),
            static fn (string $v): bool => $v !== ''
        ));
    }
}
