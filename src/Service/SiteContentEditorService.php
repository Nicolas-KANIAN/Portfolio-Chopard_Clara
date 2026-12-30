<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Service partagé de validation et de sauvegarde section par section des contenus
 * du portfolio (réutilisé par l'Éditeur unifié AJAX et les formulaires historiques).
 */
final class SiteContentEditorService
{
    public const ALLOWED_SECTIONS = [
        'home_hero',
        'home_bio',
        'home_skills',
        'home_display',
        'home_blocks',
        'about_intro',
        'about_hats',
        'about_pillars',
        'about_expertise',
        'about_blocks',
        'journey_highlight',
        'journey_blocks',
        'reservation_availability',
        'reservation_contact',
    ];

    public function __construct(
        private readonly SiteContentProvider $contentProvider,
        private readonly ContentBlockSanitizer $blockSanitizer,
    ) {
    }

    public static function sanitizeAdminReturnUrl(?string $raw): ?string
    {
        $clean = trim((string) $raw);
        if ($clean === '' || str_contains($clean, '\\') || str_contains($clean, "\r") || str_contains($clean, "\n")) {
            return null;
        }
        if (str_starts_with($clean, '//')) {
            return null;
        }
        if ($clean === '/admin' || str_starts_with($clean, '/admin/') || str_starts_with($clean, '/admin?')) {
            return $clean;
        }

        return null;
    }

    public static function sanitizeReturnUrl(?string $raw): ?string
    {
        $admin = self::sanitizeAdminReturnUrl($raw);
        if ($admin !== null) {
            return $admin;
        }

        $clean = trim((string) $raw);
        if ($clean === '' || str_contains($clean, '\\') || str_contains($clean, "\r") || str_contains($clean, "\n") || str_starts_with($clean, '//')) {
            return null;
        }

        if (preg_match('#^/(|en-cuisine|a-la-carte(/[a-z0-9-]+)?|le-parcours|la-reservation|mentions-legales)(\?[^\#\r\n\\\\]*)?$#', $clean) === 1) {
            return $clean;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    public function saveSection(string $section, array $data): array
    {
        if (!in_array($section, self::ALLOWED_SECTIONS, true)) {
            return [
                'ok' => false,
                'message' => '',
                'errors' => ['Section de contenu inconnue.'],
                'warnings' => [],
            ];
        }

        return match ($section) {
            'home_hero' => $this->saveHomeHero($data),
            'home_bio' => $this->saveHomeBio($data),
            'home_skills' => $this->saveHomeSkills($data),
            'home_display' => $this->saveHomeDisplay($data),
            'home_blocks' => $this->saveBlocks(SiteContentProvider::KEY_HOME_BLOCKS, $data),
            'about_intro' => $this->saveAboutIntro($data),
            'about_hats' => $this->saveAboutHats($data),
            'about_pillars' => $this->saveAboutPillars($data),
            'about_expertise' => $this->saveAboutExpertise($data),
            'about_blocks' => $this->saveBlocks(SiteContentProvider::KEY_ABOUT_BLOCKS, $data),
            'journey_highlight' => $this->saveJourneyHighlight($data),
            'journey_blocks' => $this->saveBlocks(SiteContentProvider::KEY_JOURNEY_BLOCKS, $data),
            'reservation_availability' => $this->saveReservationAvailability($data),
            'reservation_contact' => $this->saveReservationContact($data),
        };
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveHomeHero(array $data): array
    {
        $title = trim((string) ($data['hero_title'] ?? ''));
        if ($title === '') {
            return $this->fail(['L’accroche principale ne peut pas être vide.']);
        }

        $currentHero = $this->contentProvider->getHomeHero();
        $this->contentProvider->save(SiteContentProvider::KEY_HOME_HERO, [
            'eyebrow' => trim((string) ($data['hero_eyebrow'] ?? $currentHero['eyebrow'] ?? '')),
            'title' => $title,
            'subtitle' => trim((string) ($data['hero_subtitle'] ?? $currentHero['subtitle'] ?? '')),
            'lead' => trim((string) ($data['hero_lead'] ?? $currentHero['lead'] ?? '')),
        ], false);

        $currentStatus = $this->contentProvider->getAlternanceStatus();
        $statusUpdate = [];
        if (array_key_exists('status_hero_meta', $data)) {
            $statusUpdate['heroMeta'] = trim((string) $data['status_hero_meta']);
        }
        if (array_key_exists('status_short', $data)) {
            $statusUpdate['shortLabel'] = trim((string) $data['status_short']);
        }
        if ($statusUpdate !== []) {
            $this->contentProvider->save(SiteContentProvider::KEY_STATUS_ALTERNANCE, array_merge($currentStatus, $statusUpdate), false);
        }

        return $this->ok('L’en-tête de la page d’accueil a bien été enregistré.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveHomeBio(array $data): array
    {
        $title = trim((string) ($data['bio_title'] ?? ''));
        if ($title === '') {
            return $this->fail(['Le titre de la présentation ne peut pas être vide.']);
        }

        $currentBio = $this->contentProvider->getHomeBio();
        $images = array_replace(SiteContentProvider::DEFAULT_BIO_IMAGES, $currentBio['images'] ?? []);
        $errors = [];

        foreach (['dish', 'portrait', 'spices'] as $slot) {
            $field = 'bio_img_' . $slot;
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $norm = MediaLibraryService::normalizeMediaPath((string) $data[$field]);
            if ($norm === '') {
                $images[$slot] = SiteContentProvider::DEFAULT_BIO_IMAGES[$slot];
            } elseif (!MediaLibraryService::isValidMediaPath($norm)) {
                $errors[] = sprintf('Le chemin de la photo « %s » est invalide.', $slot);
            } else {
                $images[$slot] = $norm;
            }
        }

        if ($errors !== []) {
            return $this->fail($errors);
        }

        $paragraphs = array_key_exists('bio_paragraphs', $data)
            ? $this->splitParagraphs((string) $data['bio_paragraphs'])
            : ($currentBio['paragraphs'] ?? []);

        $this->contentProvider->save(SiteContentProvider::KEY_HOME_BIO, [
            'title' => $title,
            'images' => $images,
            'paragraphs' => $paragraphs,
        ], false);

        return $this->ok('La présentation et les photos de l’accueil ont été enregistrées.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveHomeSkills(array $data): array
    {
        $columns = [];
        for ($i = 0; $i < 2; $i++) {
            $colTitle = trim((string) ($data['skill_title_' . $i] ?? ''));
            $colItems = $this->splitLines((string) ($data['skill_items_' . $i] ?? ''));
            if ($colTitle !== '' && $colItems !== []) {
                $columns[$colTitle] = $colItems;
            }
        }

        if ($columns === []) {
            return $this->fail(['Renseignez au moins une colonne « Savoir-faire » avec un titre et un élément.']);
        }

        $this->contentProvider->save(SiteContentProvider::KEY_SKILLS_COLUMNS, ['columns' => $columns], false);

        return $this->ok('Les savoir-faire ont bien été enregistrés.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveHomeDisplay(array $data): array
    {
        $current = $this->contentProvider->getAppearance();
        $style = (string) ($data['homeProjectsStyle'] ?? $current['homeProjectsStyle'] ?? 'scrollytelling');
        if (!in_array($style, ['scrollytelling', 'grid'], true)) {
            $style = 'scrollytelling';
        }

        $this->contentProvider->save(SiteContentProvider::KEY_APPEARANCE, array_merge($current, [
            'homeProjectsStyle' => $style,
            'showSkillsSection' => $this->toBool($data['showSkillsSection'] ?? false),
            'showNextStepsSection' => $this->toBool($data['showNextStepsSection'] ?? false),
        ]), false);

        return $this->ok('L’affichage des sections de l’accueil a été mis à jour.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveAboutIntro(array $data): array
    {
        $current = $this->contentProvider->getAboutData();
        $introPhoto = (string) ($current['introPhoto'] ?? SiteContentProvider::DEFAULT_ABOUT_INTRO_PHOTO);
        if (array_key_exists('about_intro_photo', $data)) {
            $norm = MediaLibraryService::normalizeMediaPath((string) $data['about_intro_photo']);
            if ($norm === '') {
                $introPhoto = SiteContentProvider::DEFAULT_ABOUT_INTRO_PHOTO;
            } elseif (!MediaLibraryService::isValidMediaPath($norm)) {
                return $this->fail(['Le chemin de la photo portrait est invalide.']);
            } else {
                $introPhoto = $norm;
            }
        }

        $this->contentProvider->save(SiteContentProvider::KEY_ABOUT_PROFILE, array_merge($current, [
            'subtitle' => trim((string) ($data['about_subtitle'] ?? $current['subtitle'] ?? '')),
            'introPhoto' => $introPhoto,
            'introPhotoAlt' => trim((string) ($data['about_intro_photo_alt'] ?? $current['introPhotoAlt'] ?? '')),
            'presentationParagraphs' => array_key_exists('about_presentation', $data)
                ? $this->splitParagraphs((string) $data['about_presentation'])
                : ($current['presentationParagraphs'] ?? []),
        ]), false);

        return $this->ok('L’en-tête et le portrait « En cuisine » ont été enregistrés.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveAboutHats(array $data): array
    {
        $current = $this->contentProvider->getAboutData();
        $defaultHats = $this->contentProvider->getDefaults()[SiteContentProvider::KEY_ABOUT_PROFILE]['hats'];
        $hats = $current['hats'] ?? $defaultHats;
        $errors = [];

        for ($i = 0; $i < 2; $i++) {
            if (!isset($hats[$i])) {
                continue;
            }
            $hats[$i]['title'] = trim((string) ($data['hat_title_' . $i] ?? $hats[$i]['title'] ?? ''));
            $hats[$i]['text'] = trim((string) ($data['hat_text_' . $i] ?? $hats[$i]['text'] ?? ''));
            if (array_key_exists('hat_image_' . $i, $data)) {
                $norm = MediaLibraryService::normalizeMediaPath((string) $data['hat_image_' . $i]);
                if ($norm === '') {
                    $hats[$i]['image'] = $defaultHats[$i]['image'] ?? $hats[$i]['image'] ?? '';
                } elseif (!MediaLibraryService::isValidMediaPath($norm)) {
                    $errors[] = sprintf('Le chemin de la photo casquette %d est invalide.', $i + 1);
                } else {
                    $hats[$i]['image'] = $norm;
                }
            }
        }

        if ($errors !== []) {
            return $this->fail($errors);
        }

        $this->contentProvider->save(SiteContentProvider::KEY_ABOUT_PROFILE, array_merge($current, [
            'hats' => $hats,
        ]), false);

        return $this->ok('Les deux casquettes ont bien été enregistrées.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveAboutPillars(array $data): array
    {
        $current = $this->contentProvider->getAboutData();
        $this->contentProvider->save(SiteContentProvider::KEY_ABOUT_PROFILE, array_merge($current, [
            'passions' => array_key_exists('passions', $data) ? $this->splitLines((string) $data['passions']) : ($current['passions'] ?? []),
            'qualities' => array_key_exists('qualities', $data) ? $this->splitLines((string) $data['qualities']) : ($current['qualities'] ?? []),
            'values' => array_key_exists('values', $data) ? $this->splitLines((string) $data['values']) : ($current['values'] ?? []),
        ]), false);

        return $this->ok('Les passions, qualités et valeurs ont bien été enregistrées.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveAboutExpertise(array $data): array
    {
        $current = $this->contentProvider->getAboutData();
        $warnings = [];
        $languages = $current['languages'] ?? [];

        if (array_key_exists('languages', $data)) {
            $parsed = [];
            $invalid = [];
            foreach ($this->splitLines((string) $data['languages']) as $line) {
                if (str_contains($line, ':')) {
                    [$name, $level] = array_map('trim', explode(':', $line, 2));
                    if ($name !== '' && $level !== '') {
                        $parsed[] = ['name' => $name, 'level' => $level];
                    } else {
                        $invalid[] = $line;
                    }
                } else {
                    $invalid[] = $line;
                }
            }
            if ($invalid !== []) {
                $warnings[] = 'Langue(s) ignorée(s) faute de format « Langue : Niveau » : ' . implode(', ', $invalid) . '.';
            }
            if ($parsed !== []) {
                $languages = $parsed;
            }
        }

        $this->contentProvider->save(SiteContentProvider::KEY_ABOUT_PROFILE, array_merge($current, [
            'technicalSkills' => array_key_exists('technical_skills', $data) ? $this->splitLines((string) $data['technical_skills']) : ($current['technicalSkills'] ?? []),
            'languages' => $languages,
        ]), false);

        return $this->ok('Les compétences, outils et langues ont été enregistrés.', $warnings);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveJourneyHighlight(array $data): array
    {
        $title = trim((string) ($data['hl_title'] ?? ''));
        if ($title === '') {
            return $this->fail(['Le titre de l’expérience marquante est obligatoire.']);
        }

        $current = $this->contentProvider->get(SiteContentProvider::KEY_JOURNEY_HIGHLIGHT);
        $image = (string) ($current['image'] ?? SiteContentProvider::DEFAULT_HIGHLIGHT_IMAGE);
        if (array_key_exists('hl_image', $data)) {
            $norm = MediaLibraryService::normalizeMediaPath((string) $data['hl_image']);
            if ($norm === '') {
                $image = SiteContentProvider::DEFAULT_HIGHLIGHT_IMAGE;
            } elseif (!MediaLibraryService::isValidMediaPath($norm)) {
                return $this->fail(['Le chemin de la photo de l’expérience marquante est invalide.']);
            } else {
                $image = $norm;
            }
        }

        $this->contentProvider->save(SiteContentProvider::KEY_JOURNEY_HIGHLIGHT, array_merge($current, [
            'badge' => trim((string) ($data['hl_badge'] ?? $current['badge'] ?? '')),
            'period' => trim((string) ($data['hl_period'] ?? $current['period'] ?? '')),
            'title' => $title,
            'quote' => trim((string) ($data['hl_quote'] ?? $current['quote'] ?? '')),
            'description' => trim((string) ($data['hl_description'] ?? $current['description'] ?? '')),
            'image' => $image,
        ]), false);

        return $this->ok('L’expérience marquante a bien été enregistrée.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveReservationAvailability(array $data): array
    {
        $current = $this->contentProvider->getAlternanceStatus();
        $this->contentProvider->save(SiteContentProvider::KEY_STATUS_ALTERNANCE, array_merge($current, [
            'contactTitle' => trim((string) ($data['status_contact_title'] ?? $current['contactTitle'] ?? '')),
            'contactText' => trim((string) ($data['status_contact_text'] ?? $current['contactText'] ?? '')),
        ]), false);

        return $this->ok('L’encadré disponibilité a bien été enregistré.');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveReservationContact(array $data): array
    {
        $current = $this->contentProvider->getContactInfo();
        $email = trim((string) ($data['contact_email'] ?? $current['email']));
        if ($email === '' || filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            return $this->fail(['Veuillez saisir une adresse e-mail valide.']);
        }

        $warnings = [];
        $linkedin = trim((string) ($data['linkedin_url'] ?? $current['linkedinUrl']));
        if ($linkedin !== '' && !preg_match('#^https?://#i', $linkedin)) {
            if (preg_match('#^[a-z0-9.-]+\.[a-z]{2,}/#i', $linkedin) === 1) {
                $linkedin = 'https://' . ltrim($linkedin, '/');
            } else {
                $warnings[] = 'Lien LinkedIn invalide : il doit commencer par https://. L’ancien lien a été conservé.';
                $linkedin = $current['linkedinUrl'];
            }
        }

        $this->contentProvider->save(SiteContentProvider::KEY_CONTACT_INFO, [
            'email' => $email,
            'phone' => trim((string) ($data['contact_phone'] ?? $current['phone'])),
            'linkedinUrl' => $linkedin,
            'city' => trim((string) ($data['contact_city'] ?? $current['city'])),
            'mobility' => trim((string) ($data['contact_mobility'] ?? $current['mobility'])),
        ], false);

        return $this->ok('Les coordonnées ont bien été enregistrées.', $warnings);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function saveBlocks(string $key, array $data): array
    {
        $raw = (string) ($data['contentBlocksJson'] ?? '[]');
        $this->contentProvider->save($key, [
            'blocks' => $this->blockSanitizer->sanitizeFromJson($raw),
        ], false);

        return $this->ok('Les blocs de mise en page ont bien été enregistrés.');
    }

    /**
     * @param list<string> $errors
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function fail(array $errors): array
    {
        return ['ok' => false, 'message' => '', 'errors' => $errors, 'warnings' => []];
    }

    /**
     * @param list<string> $warnings
     *
     * @return array{ok: bool, message: string, errors: list<string>, warnings: list<string>}
     */
    private function ok(string $message, array $warnings = []): array
    {
        return ['ok' => true, 'message' => $message, 'errors' => [], 'warnings' => $warnings];
    }

    public static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        $str = strtolower(trim((string) $value));

        return in_array($str, ['1', 'true', 'on', 'yes'], true);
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
