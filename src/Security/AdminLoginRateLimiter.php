<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\RequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Limitation de débit à double niveau sur /admin/connexion :
 * - Par couple (IP, identifiant) : max 5 tentatives / 15 min
 * - Globale par IP : max 20 tentatives / 15 min (absorbe le spray multi-comptes)
 * Les clés sont hashées SHA-256 pour ne stocker aucun identifiant en clair.
 */
final class AdminLoginRateLimiter implements RequestRateLimiterInterface
{
    public function __construct(
        #[Autowire(service: 'limiter.admin_login_local')]
        private readonly RateLimiterFactory $localLimiter,
        #[Autowire(service: 'limiter.admin_login_ip')]
        private readonly RateLimiterFactory $ipLimiter,
    ) {
    }

    public function consume(Request $request): RateLimit
    {
        [$localKey, $ipKey] = $this->buildKeys($request);

        $localLimit = $this->localLimiter->create($localKey)->consume(1);
        $ipLimit = $this->ipLimiter->create($ipKey)->consume(1);

        if (!$localLimit->isAccepted() && !$ipLimit->isAccepted()) {
            return $ipLimit->getRetryAfter() >= $localLimit->getRetryAfter() ? $ipLimit : $localLimit;
        }
        if (!$localLimit->isAccepted()) {
            return $localLimit;
        }
        if (!$ipLimit->isAccepted()) {
            return $ipLimit;
        }

        return $ipLimit->getRemainingTokens() <= $localLimit->getRemainingTokens() ? $ipLimit : $localLimit;
    }

    public function reset(Request $request): void
    {
        [$localKey, $ipKey] = $this->buildKeys($request);
        $this->localLimiter->create($localKey)->reset();
        $this->ipLimiter->create($ipKey)->reset();
    }

    public function resetForIp(string $ip, ?string $username = null): void
    {
        $normalizedIp = trim($ip) !== '' ? trim($ip) : 'unknown';
        $this->ipLimiter->create($this->buildIpKey($normalizedIp))->reset();

        if ($username !== null && trim($username) !== '') {
            $this->localLimiter->create($this->buildLocalKey($normalizedIp, $username))->reset();
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function buildKeys(Request $request): array
    {
        $ip = trim((string) ($request->getClientIp() ?? 'unknown'));
        if ($ip === '') {
            $ip = 'unknown';
        }
        $username = (string) $request->request->get('_username', '');

        return [
            $this->buildLocalKey($ip, $username),
            $this->buildIpKey($ip),
        ];
    }

    private function buildLocalKey(string $ip, string $username): string
    {
        return hash('sha256', 'login-local|' . $ip . '|' . mb_strtolower(trim($username)));
    }

    private function buildIpKey(string $ip): string
    {
        return hash('sha256', 'login-ip|' . $ip);
    }
}
