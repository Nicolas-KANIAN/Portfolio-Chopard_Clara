<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Protège le formulaire de contact contre :
 * - les bots (horodatage signé HMAC + temps minimal de remplissage),
 * - les injections d'en-têtes e-mail,
 * - les doubles/triples envois simultanés (verrou exclusif flock + déduplication
 *   à usage unique du jeton et de l'empreinte du message).
 */
final class ContactFormGuard
{
    public const DUPLICATE_WINDOW_SECONDS = 120;
    public const TOKEN_TTL_SECONDS = 21600;

    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
        #[Autowire('%app.contact_min_fill_seconds%')]
        private readonly int $minFillSeconds = 2,
        #[Autowire(service: 'cache.contact_dedup')]
        private readonly ?CacheItemPoolInterface $dedupCache = null,
        #[Autowire('%kernel.cache_dir%')]
        private readonly ?string $cacheDir = null,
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
        return $elapsed >= $this->minFillSeconds && $elapsed <= self::TOKEN_TTL_SECONDS;
    }

    /**
     * Exécute $callback une seule fois pour un couple (IP, jeton) ou un contenu identique
     * soumis dans la fenêtre anti-double-clic (verrou exclusif anti race-condition).
     * Retourne false si la soumission est un doublon déjà traité.
     */
    public function runOncePerSubmission(
        string $ip,
        string $email,
        string $subject,
        string $message,
        string $issuedSig,
        callable $callback,
    ): bool {
        if ($this->dedupCache === null) {
            $callback();

            return true;
        }

        $normIp = trim($ip) !== '' ? trim($ip) : 'unknown';
        $fingerprintHash = hash(
            'sha256',
            $normIp . '|' . mb_strtolower(trim($email)) . '|' . mb_strtolower(trim($subject)) . '|' . mb_strtolower(trim($message))
        );
        $fingerprintKey = 'contact_fp_' . $fingerprintHash;
        $tokenKey = 'contact_tok_' . hash('sha256', $normIp . '|' . trim($issuedSig));

        $lockHandle = $this->acquireLock($fingerprintHash);
        try {
            $fpItem = $this->dedupCache->getItem($fingerprintKey);
            $tokItem = $issuedSig !== '' ? $this->dedupCache->getItem($tokenKey) : null;

            if ($fpItem->isHit() || ($tokItem !== null && $tokItem->isHit())) {
                return false;
            }

            // Marque immédiatement avant persistance / SMTP afin de bloquer tout clic concurrent
            $fpItem->set(time());
            $fpItem->expiresAfter(self::DUPLICATE_WINDOW_SECONDS);
            $this->dedupCache->save($fpItem);

            if ($tokItem !== null) {
                $tokItem->set(time());
                $tokItem->expiresAfter(self::TOKEN_TTL_SECONDS);
                $this->dedupCache->save($tokItem);
            }

            $callback();

            return true;
        } finally {
            if (is_resource($lockHandle)) {
                @flock($lockHandle, \LOCK_UN);
                @fclose($lockHandle);
            }
        }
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

    /**
     * @return resource|null
     */
    private function acquireLock(string $hash)
    {
        $baseDir = $this->cacheDir !== null && $this->cacheDir !== ''
            ? rtrim($this->cacheDir, '/\\') . \DIRECTORY_SEPARATOR . 'contact_locks'
            : sys_get_temp_dir() . \DIRECTORY_SEPARATOR . 'portfolio_contact_locks';

        if (!is_dir($baseDir) && !@mkdir($baseDir, 0775, true) && !is_dir($baseDir)) {
            return null;
        }

        $handle = @fopen($baseDir . \DIRECTORY_SEPARATOR . $hash . '.lock', 'c+');
        if (!is_resource($handle)) {
            return null;
        }

        if (!@flock($handle, \LOCK_EX)) {
            @fclose($handle);

            return null;
        }

        return $handle;
    }
}
