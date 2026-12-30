<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Valide et assainit les blocs modulaires envoyés par le constructeur de pages.
 * Liste blanche stricte des 9 types, aucune balise HTML brute, URL sécurisées.
 */
final class ContentBlockSanitizer
{
    private const MAX_BLOCKS = 40;

    public const ALLOWED_TYPES = [
        'text',
        'text_image',
        'image_full',
        'gallery',
        'quote',
        'stats',
        'before_after',
        'media_cta',
        'divider',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function sanitizeFromJson(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        try {
            $decoded = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!is_array($decoded)) {
            return [];
        }

        return $this->sanitize($decoded);
    }

    /**
     * @param array<mixed> $blocks
     *
     * @return list<array<string, mixed>>
     */
    public function sanitize(array $blocks): array
    {
        $result = [];

        foreach ($blocks as $block) {
            if (count($result) >= self::MAX_BLOCKS) {
                break;
            }
            if (!is_array($block)) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');
            if (!in_array($type, self::ALLOWED_TYPES, true)) {
                continue;
            }

            $result[] = match ($type) {
                'text' => [
                    'type' => 'text',
                    'heading' => $this->text($block['heading'] ?? '', 180),
                    'body' => $this->text($block['body'] ?? '', 5000),
                    'align' => ($block['align'] ?? 'left') === 'center' ? 'center' : 'left',
                ],
                'text_image' => [
                    'type' => 'text_image',
                    'heading' => $this->text($block['heading'] ?? '', 180),
                    'body' => $this->text($block['body'] ?? '', 4000),
                    'image' => $this->mediaPath($block['image'] ?? ''),
                    'imageAlt' => $this->text($block['imageAlt'] ?? '', 255),
                    'side' => ($block['side'] ?? 'right') === 'left' ? 'left' : 'right',
                    'fit' => ($block['fit'] ?? 'contain') === 'cover' ? 'cover' : 'contain',
                ],
                'image_full' => [
                    'type' => 'image_full',
                    'image' => $this->mediaPath($block['image'] ?? ''),
                    'imageAlt' => $this->text($block['imageAlt'] ?? '', 255),
                    'caption' => $this->text($block['caption'] ?? '', 400),
                    'fit' => ($block['fit'] ?? 'contain') === 'cover' ? 'cover' : 'contain',
                ],
                'gallery' => [
                    'type' => 'gallery',
                    'heading' => $this->text($block['heading'] ?? '', 180),
                    'layout' => in_array($block['layout'] ?? 'cols-2', ['cols-2', 'cols-3', 'bento'], true) ? (string) ($block['layout'] ?? 'cols-2') : 'cols-2',
                    'items' => $this->sanitizeGalleryItems($block['items'] ?? []),
                ],
                'quote' => [
                    'type' => 'quote',
                    'text' => $this->text($block['text'] ?? '', 1200),
                    'author' => $this->text($block['author'] ?? '', 180),
                ],
                'stats' => [
                    'type' => 'stats',
                    'heading' => $this->text($block['heading'] ?? '', 180),
                    'items' => $this->sanitizeStats($block['items'] ?? []),
                ],
                'before_after' => [
                    'type' => 'before_after',
                    'heading' => $this->text($block['heading'] ?? '', 180),
                    'beforeImage' => $this->mediaPath($block['beforeImage'] ?? ''),
                    'beforeLabel' => $this->text($block['beforeLabel'] ?? 'Avant', 80),
                    'afterImage' => $this->mediaPath($block['afterImage'] ?? ''),
                    'afterLabel' => $this->text($block['afterLabel'] ?? 'Après', 80),
                ],
                'media_cta' => [
                    'type' => 'media_cta',
                    'mode' => ($block['mode'] ?? 'cta') === 'video' ? 'video' : 'cta',
                    'videoPath' => $this->mediaPath($block['videoPath'] ?? ''),
                    'videoCaption' => $this->text($block['videoCaption'] ?? '', 300),
                    'captionTrack' => $this->mediaPath($block['captionTrack'] ?? ''),
                    'transcript' => $this->text($block['transcript'] ?? '', 8000),
                    'ctaLabel' => $this->text($block['ctaLabel'] ?? '', 120),
                    'ctaUrl' => $this->safeUrl($block['ctaUrl'] ?? ''),
                    'ctaText' => $this->text($block['ctaText'] ?? '', 300),
                ],
                'divider' => [
                    'type' => 'divider',
                    'style' => ($block['style'] ?? 'gold') === 'dotted' ? 'dotted' : 'gold',
                ],
            };
        }

        return $result;
    }

    /**
     * @param mixed $items
     *
     * @return list<array{src: string, alt: string, caption: string}>
     */
    private function sanitizeGalleryItems(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $clean = [];
        foreach (array_slice($items, 0, 12) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $src = $this->mediaPath($item['src'] ?? '');
            if ($src === '') {
                continue;
            }
            $caption = $this->text($item['caption'] ?? '', 240);
            $clean[] = [
                'src' => $src,
                'alt' => $this->text($item['alt'] ?? $caption, 240),
                'caption' => $caption,
            ];
        }

        return $clean;
    }

    /**
     * @param mixed $items
     *
     * @return list<array{value: string, label: string}>
     */
    private function sanitizeStats(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $clean = [];
        foreach (array_slice($items, 0, 4) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $value = $this->text($item['value'] ?? '', 40);
            $label = $this->text($item['label'] ?? '', 100);
            if ($value === '' && $label === '') {
                continue;
            }
            $clean[] = ['value' => $value, 'label' => $label];
        }

        return $clean;
    }

    private function text(mixed $value, int $maxLength): string
    {
        $str = trim((string) $value);
        // Supprime les caractères de contrôle hors sauts de ligne / tabulations
        $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $str) ?? '';

        return mb_substr($str, 0, $maxLength);
    }

    private function mediaPath(mixed $value): string
    {
        $path = MediaLibraryService::normalizeMediaPath((string) $value);
        if (!MediaLibraryService::isValidMediaPath($path)) {
            return '';
        }

        return $path;
    }

    private function safeUrl(mixed $value): string
    {
        $url = trim((string) $value);
        if ($url === '' || str_contains($url, "\0")) {
            return '';
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return mb_substr($url, 0, 255);
        }

        if (preg_match('#^https?://#i', $url) === 1 && filter_var($url, \FILTER_VALIDATE_URL)) {
            return mb_substr($url, 0, 255);
        }

        return '';
    }
}
