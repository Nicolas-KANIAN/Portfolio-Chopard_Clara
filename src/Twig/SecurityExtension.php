<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\ContactObfuscator;
use App\Service\SiteContentProvider;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class SecurityExtension extends AbstractExtension
{
    public function __construct(
        private readonly ContactObfuscator $obfuscator,
        private readonly SiteContentProvider $contentProvider,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('protected_contact', [$this->obfuscator, 'getPayload']),
            new TwigFunction('site_contact_info', [$this->contentProvider, 'getContactInfo']),
            new TwigFunction('site_alternance_status', [$this->contentProvider, 'getAlternanceStatus']),
            new TwigFunction('site_appearance', [$this->contentProvider, 'getAppearance']),
        ];
    }
}
