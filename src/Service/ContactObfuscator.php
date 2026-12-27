<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Obfusque l'e-mail et le téléphone côté serveur afin qu'aucune coordonnée
 * en clair (texte brut, mailto:, tel:) n'apparaisse dans le HTML rendu.
 */
final class ContactObfuscator
{
    public function __construct(
        #[Autowire('%app.contact_recipient_email%')]
        private readonly string $email,
        #[Autowire('%app.contact_phone%')]
        private readonly string $phone,
        private readonly ?SiteContentProvider $contentProvider = null,
    ) {
    }

    /**
     * @return array{kind: string, codes: string, key: int, buttonLabel: string}
     */
    public function getPayload(string $kind): array
    {
        $info = $this->contentProvider?->getContactInfo();
        $email = $info !== null && $info['email'] !== '' ? $info['email'] : $this->email;
        $phone = $info !== null && $info['phone'] !== '' ? $info['phone'] : $this->phone;

        return match ($kind) {
            'email' => $this->encode('email', $email, 'Afficher l’e-mail'),
            'phone' => $this->encode('phone', $phone, 'Afficher le numéro'),
            default => throw new \InvalidArgumentException('Type de coordonnée non pris en charge.'),
        };
    }

    /**
     * @return array{kind: string, codes: string, key: int, buttonLabel: string}
     */
    private function encode(string $kind, string $value, string $buttonLabel): array
    {
        $key = random_int(7, 23);
        $reversed = strrev($value);
        $bytes = [];
        $len = strlen($reversed);
        for ($i = 0; $i < $len; $i++) {
            $bytes[] = ord($reversed[$i]) + $key + ($i % 5);
        }

        return [
            'kind' => $kind,
            'codes' => implode('.', $bytes),
            'key' => $key,
            'buttonLabel' => $buttonLabel,
        ];
    }
}
