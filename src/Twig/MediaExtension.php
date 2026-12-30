<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Expose les dimensions natives (width/height) et l'URL finale des médias,
 * qu'ils viennent d'AssetMapper (assets/) ou d'un téléversement admin (public/uploads/).
 */
final class MediaExtension extends AbstractExtension implements ResetInterface
{
    /** @var array<string, array{width: int, height: int}|null> */
    private array $cache = [];

    public function reset(): void
    {
        $this->cache = [];
    }

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly Packages $packages,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('image_dimensions', [$this, 'getDimensions']),
            new TwigFunction('media_url', [$this, 'getMediaUrl']),
            new TwigFunction('cv_exists', [$this, 'cvExists']),
        ];
    }

    public function cvExists(): bool
    {
        return is_file($this->projectDir . '/public/documents/CV-Clara-Chopard.pdf');
    }

    public function getMediaUrl(string $assetPath): string
    {
        $normalized = ltrim($assetPath, '/');
        if (str_starts_with($normalized, 'uploads/')) {
            return '/' . $normalized;
        }

        return $this->packages->getUrl($normalized);
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public function getDimensions(string $assetPath): ?array
    {
        $normalized = ltrim($assetPath, '/');
        if (array_key_exists($normalized, $this->cache)) {
            return $this->cache[$normalized];
        }

        if ($normalized === '' || str_contains($normalized, '..')) {
            return $this->cache[$normalized] = null;
        }

        $fullPath = str_starts_with($normalized, 'uploads/')
            ? $this->projectDir . '/public/' . $normalized
            : $this->projectDir . '/assets/' . $normalized;

        if (!is_file($fullPath)) {
            return $this->cache[$normalized] = null;
        }

        $size = @getimagesize($fullPath);
        if (!is_array($size) || $size[0] <= 0 || $size[1] <= 0) {
            return $this->cache[$normalized] = null;
        }

        return $this->cache[$normalized] = [
            'width' => (int) $size[0],
            'height' => (int) $size[1],
        ];
    }
}
