<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\ContactObfuscator;
use App\Service\SiteContentEditorService;
use App\Service\SiteContentProvider;
use App\Service\ThemePaletteService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class SecurityExtension extends AbstractExtension
{
    public function __construct(
        private readonly ContactObfuscator $obfuscator,
        private readonly SiteContentProvider $contentProvider,
        private readonly ThemePaletteService $paletteService,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('protected_contact', [$this->obfuscator, 'getPayload']),
            new TwigFunction('site_contact_info', [$this->contentProvider, 'getContactInfo']),
            new TwigFunction('site_alternance_status', [$this->contentProvider, 'getAlternanceStatus']),
            new TwigFunction('site_appearance', [$this->contentProvider, 'getAppearance']),
            new TwigFunction('site_seo_defaults', [$this, 'getSeoDefaults']),
            new TwigFunction('safe_return_url', [SiteContentEditorService::class, 'sanitizeReturnUrl']),
            new TwigFunction('theme_palette_version', [$this, 'getThemePaletteVersion']),
        ];
    }

    /**
     * @return array<string, array{urlPath: string, title: string, description: string}>
     */
    public function getSeoDefaults(): array
    {
        return SiteContentProvider::SEO_DEFAULTS;
    }

    public function getThemePaletteVersion(): string
    {
        return $this->paletteService->getVersionHash($this->contentProvider->getAppearance());
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('meta_truncate', [$this, 'truncateMetaDescription']),
            new TwigFilter('iso_year', [$this, 'extractIsoYear']),
        ];
    }

    public function extractIsoYear(?string $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }

        if (preg_match('/\b((?:19|20)\d{2})\b/', $raw, $matches) === 1) {
            return $matches[1];
        }

        return '';
    }

    public function truncateMetaDescription(?string $text, int $maxLength = 155): string
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', (string) $text));
        if ($normalized === '' || mb_strlen($normalized) <= $maxLength) {
            return $normalized;
        }

        $slice = mb_substr($normalized, 0, max(1, $maxLength - 1));
        $lastSpace = mb_strrpos($slice, ' ');
        if ($lastSpace !== false && $lastSpace >= (int) ($maxLength * 0.6)) {
            $slice = mb_substr($slice, 0, $lastSpace);
        }

        $slice = rtrim($slice, " ,;:.-\u{2013}");

        return $slice . '…';
    }
}
