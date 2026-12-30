<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Repository\SiteContentRepository;
use App\Twig\MediaExtension;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Inventorie les images de la médiathèque (imports admin dans public/uploads/
 * et visuels d'origine dans assets/images/) ainsi que leurs utilisations.
 */
final class MediaLibraryService implements ResetInterface
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** @var array<string, list<string>>|null */
    private ?array $usagesMapCache = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly MediaExtension $mediaExtension,
        private readonly ProjectRepository $projectRepository,
        private readonly JourneyEntryRepository $journeyRepository,
        private readonly SiteContentRepository $contentRepository,
        private readonly SiteContentProvider $contentProvider,
    ) {
    }

    public function reset(): void
    {
        $this->usagesMapCache = null;
    }

    public static function normalizeMediaPath(?string $raw): string
    {
        return ltrim(str_replace('\\', '/', trim((string) $raw)), '/');
    }

    public static function isValidMediaPath(?string $raw): bool
    {
        $path = self::normalizeMediaPath($raw);
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            return false;
        }

        return preg_match('#^(images|uploads)/[a-zA-Z0-9._/\-]+$#', $path) === 1;
    }

    public static function safeMediaPath(?string $raw, string $fallback): string
    {
        $path = self::normalizeMediaPath($raw);

        return self::isValidMediaPath($path) ? $path : $fallback;
    }

    /**
     * @return list<string>
     */
    public function getUsagesForPath(string $path): array
    {
        $normalized = self::normalizeMediaPath($path);
        if ($normalized === '') {
            return [];
        }

        $map = $this->buildUsagesMap();

        return $map[$normalized] ?? [];
    }

    /**
     * @return list<array{
     *     path: string,
     *     url: string,
     *     name: string,
     *     folder: string,
     *     scope: string,
     *     width: int,
     *     height: int,
     *     sizeKb: float,
     *     deletable: bool,
     *     usages: list<string>
     * }>
     */
    public function listAll(?string $scope = null, ?string $query = null): array
    {
        $usagesMap = $this->buildUsagesMap();
        $items = [];

        // 1. Imports utilisateur (public/uploads/projects et public/uploads/parcours)
        if ($scope === null || $scope === 'all' || $scope === 'uploads') {
            foreach (['projects', 'parcours'] as $sub) {
                $dir = $this->projectDir . '/public/uploads/' . $sub;
                if (!is_dir($dir)) {
                    continue;
                }
                foreach (scandir($dir) ?: [] as $file) {
                    if ($file === '.' || $file === '..' || $file === '.gitkeep') {
                        continue;
                    }
                    $ext = strtolower(pathinfo($file, \PATHINFO_EXTENSION));
                    if (!in_array($ext, self::IMAGE_EXTENSIONS, true)) {
                        continue;
                    }
                    $full = $dir . '/' . $file;
                    if (!is_file($full)) {
                        continue;
                    }
                    $relPath = 'uploads/' . $sub . '/' . $file;
                    $items[] = $this->describe($full, $relPath, 'uploads/' . $sub, 'uploads', true, $usagesMap);
                }
            }
        }

        // 2. Visuels d'origine (assets/images/)
        if ($scope === null || $scope === 'all' || $scope === 'site') {
            $base = $this->projectDir . '/assets/images';
            if (is_dir($base)) {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($iterator as $fileInfo) {
                    if (!$fileInfo instanceof \SplFileInfo || !$fileInfo->isFile()) {
                        continue;
                    }
                    $ext = strtolower($fileInfo->getExtension());
                    if (!in_array($ext, self::IMAGE_EXTENSIONS, true)) {
                        continue;
                    }
                    $full = str_replace('\\', '/', $fileInfo->getPathname());
                    $marker = '/assets/';
                    $pos = strpos($full, $marker);
                    if ($pos === false) {
                        continue;
                    }
                    $relPath = substr($full, $pos + strlen($marker));
                    $folder = dirname($relPath);
                    $items[] = $this->describe($full, $relPath, $folder, 'site', false, $usagesMap);
                }
            }
        }

        if ($query !== null && trim($query) !== '') {
            $needle = mb_strtolower(trim($query));
            $items = array_values(array_filter(
                $items,
                static fn (array $item): bool => str_contains(mb_strtolower($item['name']), $needle)
                    || str_contains(mb_strtolower($item['folder']), $needle)
            ));
        }

        usort($items, static function (array $a, array $b): int {
            if ($a['scope'] !== $b['scope']) {
                return $a['scope'] === 'uploads' ? -1 : 1;
            }

            return strcmp($a['path'], $b['path']);
        });

        return $items;
    }

    public function deleteUploadedImage(string $path): void
    {
        if (str_contains($path, "\0")) {
            throw new \InvalidArgumentException('Chemin de fichier invalide.');
        }

        $normalized = self::normalizeMediaPath($path);
        if ($normalized === '' || !self::isValidMediaPath($normalized)) {
            throw new \InvalidArgumentException('Chemin de fichier invalide.');
        }

        $usages = $this->getUsagesForPath($normalized);
        if ($usages !== []) {
            throw new \RuntimeException(sprintf(
                'Suppression impossible : cette image est encore utilisée (%s).',
                implode(', ', $usages)
            ));
        }

        if (!str_starts_with($normalized, 'uploads/projects/') && !str_starts_with($normalized, 'uploads/parcours/')) {
            throw new \RuntimeException('Seules les images importées depuis l’administration peuvent être supprimées.');
        }

        $ext = strtolower(pathinfo($normalized, \PATHINFO_EXTENSION));
        if (!in_array($ext, self::IMAGE_EXTENSIONS, true)) {
            throw new \RuntimeException('Extension de fichier non autorisée.');
        }

        $uploadsRoot = realpath($this->projectDir . '/public/uploads');
        $full = $this->projectDir . '/public/' . $normalized;
        if (!is_file($full)) {
            throw new \RuntimeException('Le fichier demandé est introuvable.');
        }

        $resolvedFull = realpath($full);
        if ($uploadsRoot === false || $resolvedFull === false || !str_starts_with($resolvedFull, $uploadsRoot . \DIRECTORY_SEPARATOR)) {
            throw new \InvalidArgumentException('Chemin de fichier invalide.');
        }

        if (!@unlink($resolvedFull)) {
            throw new \RuntimeException('Impossible de supprimer ce fichier.');
        }

        $this->usagesMapCache = null;
    }

    /**
     * Liste uniquement les images téléversées dans public/uploads/ (jpg, jpeg, png, webp)
     * qui ne sont référencées par aucun projet, bloc, entrée de parcours ou contenu actif.
     *
     * @return list<array{path: string, fullPath: string, sizeBytes: int}>
     */
    public function findOrphanedUploads(): array
    {
        $usagesMap = $this->buildUsagesMap();
        $uploadsRoot = $this->projectDir . '/public/uploads';
        if (!is_dir($uploadsRoot)) {
            return [];
        }

        $orphans = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($uploadsRoot, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo || !$fileInfo->isFile()) {
                continue;
            }
            $ext = strtolower($fileInfo->getExtension());
            if (!in_array($ext, self::IMAGE_EXTENSIONS, true)) {
                continue;
            }
            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $marker = '/public/';
            $pos = strpos($full, $marker);
            if ($pos === false) {
                continue;
            }
            $relPath = substr($full, $pos + strlen($marker));
            if (($usagesMap[$relPath] ?? []) !== []) {
                continue;
            }

            $orphans[] = [
                'path' => $relPath,
                'fullPath' => $full,
                'sizeBytes' => (int) ($fileInfo->getSize() ?: 0),
            ];
        }

        usort($orphans, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        return $orphans;
    }

    /**
     * @param array<string, list<string>> $usagesMap
     *
     * @return array{
     *     path: string,
     *     url: string,
     *     name: string,
     *     folder: string,
     *     scope: string,
     *     width: int,
     *     height: int,
     *     sizeKb: float,
     *     deletable: bool,
     *     usages: list<string>
     * }
     */
    private function describe(
        string $fullPath,
        string $relPath,
        string $folder,
        string $scope,
        bool $deletable,
        array $usagesMap,
    ): array {
        $dim = $this->mediaExtension->getDimensions($relPath);

        return [
            'path' => $relPath,
            'url' => $this->mediaExtension->getMediaUrl($relPath),
            'name' => basename($relPath),
            'folder' => $folder,
            'scope' => $scope,
            'width' => $dim['width'] ?? 0,
            'height' => $dim['height'] ?? 0,
            'sizeKb' => round(((int) @filesize($fullPath)) / 1024, 1),
            'deletable' => $deletable,
            'usages' => $usagesMap[$relPath] ?? [],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function buildUsagesMap(): array
    {
        if ($this->usagesMapCache !== null) {
            return $this->usagesMapCache;
        }

        $map = [];
        $register = static function (string $path, string $label) use (&$map): void {
            $norm = ltrim(str_replace('\\', '/', $path), '/');
            if ($norm === '') {
                return;
            }
            $map[$norm] ??= [];
            if (!in_array($label, $map[$norm], true)) {
                $map[$norm][] = $label;
            }
        };

        $scanArray = static function (mixed $node, string $label) use (&$scanArray, $register): void {
            if (is_string($node)) {
                if (preg_match('#^(images|uploads)/[a-zA-Z0-9._/\-]+\.(jpe?g|png|webp)$#i', ltrim($node, '/')) === 1) {
                    $register($node, $label);
                }

                return;
            }
            if (is_array($node)) {
                foreach ($node as $val) {
                    $scanArray($val, $label);
                }
            }
        };

        foreach ($this->projectRepository->findAllOrdered() as $project) {
            $label = 'Projet : ' . $project->getTitle();
            $register($project->getCover(), $label);
            $scanArray($project->getMedia(), $label);
            $scanArray($project->getContentBlocks(), $label);
        }

        foreach ($this->journeyRepository->findAll() as $entry) {
            if ($entry->getImage() !== null) {
                $register($entry->getImage(), 'Parcours : ' . $entry->getTitle());
            }
        }

        // Clés éditoriales connues (libellés humains sans doublon technique "Contenu : ...")
        $knownContentKeys = [
            SiteContentProvider::KEY_HOME_BIO,
            SiteContentProvider::KEY_ABOUT_PROFILE,
            SiteContentProvider::KEY_JOURNEY_HIGHLIGHT,
            SiteContentProvider::KEY_HOME_BLOCKS,
            SiteContentProvider::KEY_ABOUT_BLOCKS,
            SiteContentProvider::KEY_JOURNEY_BLOCKS,
        ];

        $scanArray($this->contentProvider->getHomeBio()['images'] ?? [], 'Accueil : Mosaïque');
        $aboutData = $this->contentProvider->getAboutData();
        $scanArray($aboutData['introPhoto'] ?? '', 'En cuisine : Photo portrait');
        $scanArray($aboutData['hats'] ?? [], 'En cuisine : Deux casquettes');
        $scanArray($this->contentProvider->get(SiteContentProvider::KEY_JOURNEY_HIGHLIGHT)['image'] ?? '', 'Le parcours : Expérience marquante');
        $scanArray($this->contentProvider->getPageBlocks(SiteContentProvider::KEY_HOME_BLOCKS), 'Accueil : Blocs');
        $scanArray($this->contentProvider->getPageBlocks(SiteContentProvider::KEY_ABOUT_BLOCKS), 'En cuisine : Blocs');
        $scanArray($this->contentProvider->getPageBlocks(SiteContentProvider::KEY_JOURNEY_BLOCKS), 'Le parcours : Blocs');

        foreach ($this->contentRepository->findAll() as $content) {
            if (in_array($content->getContentKey(), $knownContentKeys, true)) {
                continue;
            }
            $scanArray($content->getPayload(), 'Contenu : ' . $content->getContentKey());
        }

        return $this->usagesMapCache = $map;
    }
}
