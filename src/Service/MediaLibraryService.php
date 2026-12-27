<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Repository\SiteContentRepository;
use App\Twig\MediaExtension;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Inventorie les images de la médiathèque (imports admin dans public/uploads/
 * et visuels d'origine dans assets/images/) ainsi que leurs utilisations.
 */
final class MediaLibraryService
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly MediaExtension $mediaExtension,
        private readonly ProjectRepository $projectRepository,
        private readonly JourneyEntryRepository $journeyRepository,
        private readonly SiteContentRepository $contentRepository,
    ) {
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
        $normalized = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($normalized === '' || str_contains($normalized, '..')) {
            throw new \InvalidArgumentException('Chemin de fichier invalide.');
        }

        if (!str_starts_with($normalized, 'uploads/projects/') && !str_starts_with($normalized, 'uploads/parcours/')) {
            throw new \RuntimeException('Seules les images importées depuis l’administration peuvent être supprimées.');
        }

        $ext = strtolower(pathinfo($normalized, \PATHINFO_EXTENSION));
        if (!in_array($ext, self::IMAGE_EXTENSIONS, true)) {
            throw new \RuntimeException('Extension de fichier non autorisée.');
        }

        $full = $this->projectDir . '/public/' . $normalized;
        if (!is_file($full)) {
            throw new \RuntimeException('Le fichier demandé est introuvable.');
        }

        if (!@unlink($full)) {
            throw new \RuntimeException('Impossible de supprimer ce fichier.');
        }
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

        foreach ($this->contentRepository->findAll() as $content) {
            $scanArray($content->getPayload(), 'Contenu : ' . $content->getContentKey());
        }

        return $map;
    }
}
