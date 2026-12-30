<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ban IP temporaire à cooldown progressif contre le brute-force sur /admin/connexion.
 * Stockage PSR-6 (pool filesystem partagé HTTP/CLI en prod, isolé en test).
 * Zéro mot de passe ni identifiant e-mail stocké ou journalisé.
 */
final class AdminBruteForceGuard
{
    public const THRESHOLD_TIER_1 = 5;
    public const COOLDOWN_TIER_1 = 900;     // 15 minutes

    public const THRESHOLD_TIER_2 = 10;
    public const COOLDOWN_TIER_2 = 3600;    // 1 heure

    public const THRESHOLD_TIER_3 = 20;
    public const COOLDOWN_TIER_3 = 86400;   // 24 heures

    public const DECAY_WINDOW = 86400;      // 24 heures sans échec -> remise à zéro

    private readonly LoggerInterface $logger;

    public function __construct(
        #[Autowire(service: 'cache.security_bruteforce')]
        private readonly CacheItemPoolInterface $cache,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function normalizeIp(?string $ip): string
    {
        $clean = trim((string) ($ip ?? ''));

        return $clean !== '' ? $clean : 'unknown';
    }

    /**
     * @return array{ip: string, failures: int, blocked: bool, retryAfter: int, blockedUntil: ?int, lastFailureAt: int}
     */
    public function recordFailure(?string $ip, ?int $now = null): array
    {
        $normIp = $this->normalizeIp($ip);
        $ts = $now ?? time();
        $item = $this->cache->getItem($this->cacheKey($normIp));

        $state = $item->isHit() && is_array($item->get()) ? $item->get() : [];
        $lastFailureAt = isset($state['last_failure_at']) ? (int) $state['last_failure_at'] : 0;
        $failures = isset($state['failures']) ? (int) $state['failures'] : 0;
        $blockedUntil = isset($state['blocked_until']) ? (int) $state['blocked_until'] : 0;

        if ($lastFailureAt > 0 && ($ts - $lastFailureAt) > self::DECAY_WINDOW && $blockedUntil <= $ts) {
            $failures = 0;
            $blockedUntil = 0;
        }

        $failures++;
        $cooldown = $this->cooldownForFailures($failures);
        if ($cooldown > 0) {
            $blockedUntil = max($blockedUntil, $ts + $cooldown);
        }

        $ttl = max(self::DECAY_WINDOW, $blockedUntil > $ts ? ($blockedUntil - $ts) : 0);
        $item->set([
            'failures' => $failures,
            'blocked_until' => $blockedUntil > $ts ? $blockedUntil : 0,
            'last_failure_at' => $ts,
        ]);
        $item->expiresAfter($ttl);
        $this->cache->save($item);

        $retryAfter = max(0, $blockedUntil - $ts);
        if ($retryAfter > 0) {
            $this->logger->warning('Blocage temporaire anti brute-force activé sur /admin/connexion.', [
                'ip' => $normIp,
                'failures' => $failures,
                'retry_after' => $retryAfter,
            ]);
        }

        return [
            'ip' => $normIp,
            'failures' => $failures,
            'blocked' => $retryAfter > 0,
            'retryAfter' => $retryAfter,
            'blockedUntil' => $retryAfter > 0 ? $blockedUntil : null,
            'lastFailureAt' => $ts,
        ];
    }

    public function recordSuccess(?string $ip): void
    {
        $normIp = $this->normalizeIp($ip);
        $this->cache->deleteItem($this->cacheKey($normIp));
    }

    public function isBlocked(?string $ip, ?int $now = null): bool
    {
        return $this->retryAfterSeconds($ip, $now) > 0;
    }

    public function retryAfterSeconds(?string $ip, ?int $now = null): int
    {
        $status = $this->getStatus($ip, $now);

        return $status['retryAfter'];
    }

    /**
     * @return array{ip: string, failures: int, blocked: bool, retryAfter: int, blockedUntil: ?int, lastFailureAt: ?int}
     */
    public function getStatus(?string $ip, ?int $now = null): array
    {
        $normIp = $this->normalizeIp($ip);
        $ts = $now ?? time();
        $item = $this->cache->getItem($this->cacheKey($normIp));

        if (!$item->isHit() || !is_array($item->get())) {
            return [
                'ip' => $normIp,
                'failures' => 0,
                'blocked' => false,
                'retryAfter' => 0,
                'blockedUntil' => null,
                'lastFailureAt' => null,
            ];
        }

        $state = $item->get();
        $failures = isset($state['failures']) ? (int) $state['failures'] : 0;
        $blockedUntil = isset($state['blocked_until']) ? (int) $state['blocked_until'] : 0;
        $lastFailureAt = isset($state['last_failure_at']) ? (int) $state['last_failure_at'] : null;

        if ($lastFailureAt !== null && ($ts - $lastFailureAt) > self::DECAY_WINDOW && $blockedUntil <= $ts) {
            return [
                'ip' => $normIp,
                'failures' => 0,
                'blocked' => false,
                'retryAfter' => 0,
                'blockedUntil' => null,
                'lastFailureAt' => null,
            ];
        }

        $retryAfter = max(0, $blockedUntil - $ts);

        return [
            'ip' => $normIp,
            'failures' => $failures,
            'blocked' => $retryAfter > 0,
            'retryAfter' => $retryAfter,
            'blockedUntil' => $retryAfter > 0 ? $blockedUntil : null,
            'lastFailureAt' => $lastFailureAt,
        ];
    }

    public function unban(?string $ip): bool
    {
        $normIp = $this->normalizeIp($ip);
        $key = $this->cacheKey($normIp);
        $item = $this->cache->getItem($key);
        $existed = $item->isHit();

        $this->cache->deleteItem($key);
        if ($existed) {
            $this->logger->info('Déblocage manuel IP sur /admin/connexion.', [
                'ip' => $normIp,
            ]);
        }

        return $existed;
    }

    private function cooldownForFailures(int $failures): int
    {
        if ($failures >= self::THRESHOLD_TIER_3) {
            return self::COOLDOWN_TIER_3;
        }
        if ($failures >= self::THRESHOLD_TIER_2) {
            return self::COOLDOWN_TIER_2;
        }
        if ($failures >= self::THRESHOLD_TIER_1) {
            return self::COOLDOWN_TIER_1;
        }

        return 0;
    }

    private function cacheKey(string $normalizedIp): string
    {
        return 'admin_bf_' . hash('sha256', $normalizedIp);
    }
}
