<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Protège le formulaire de contact contre les bots (horodatage signé HMAC
 * + temps minimal de remplissage) et les injections d'en-têtes e-mail.
 */
final class ContactFormGuard
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
        #[Autowire('%app.contact_min_fill_seconds%')]
        private readonly int $minFillSeconds = 2,
    ) {
    }

    /**
     * @return array{ts: string, sig: string}
     */
    public function createTimestampToken(?int $now = null): array
    {
        $ts = (string) ($now ?? time());
        $sig = hash_hmac('sha256', 'contact-ts:' . $ts, $this->effectiveSecret());

        return ['ts' => $ts, 'sig' => $sig];
    }

    public function isValidFillDuration(?string $ts, ?string $sig, ?int $now = null): bool
    {
        if ($ts === null || $sig === null || !ctype_digit($ts) || $sig === '') {
            return false;
        }

        $expected = hash_hmac('sha256', 'contact-ts:' . $ts, $this->effectiveSecret());
        if (!hash_equals($expected, $sig)) {
            return false;
        }

        $elapsed = ($now ?? time()) - (int) $ts;

        // Rejette toute soumission trop rapide (< 2s) ou anormalement expirée (> 6h)
        return $elapsed >= $this->minFillSeconds && $elapsed <= 21600;
    }

    public function sanitizeHeaderValue(?string $value): string
    {
        $cleaned = str_replace(["\r", "\n", "\0"], ' ', (string) $value);
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $cleaned) ?? '';
        $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? '';

        return trim($cleaned);
    }

    private function effectiveSecret(): string
    {
        $secret = trim($this->secret);
        if ($secret === '') {
            throw new \RuntimeException('La variable APP_SECRET doit être définie et non vide pour sécuriser le formulaire de contact.');
        }

        return $secret;
    }
}
