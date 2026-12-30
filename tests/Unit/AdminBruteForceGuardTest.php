<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\AdminBruteForceGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class AdminBruteForceGuardTest extends TestCase
{
    public function testProgressiveCooldownTiersAndDecay(): void
    {
        $guard = new AdminBruteForceGuard(new ArrayAdapter());
        $ip = '203.0.113.10';
        $t0 = 1_700_000_000;

        for ($i = 1; $i <= 4; $i++) {
            $res = $guard->recordFailure($ip, $t0 + $i);
            self::assertSame($i, $res['failures']);
            self::assertFalse($res['blocked']);
            self::assertSame(0, $res['retryAfter']);
        }

        // 5e échec -> 15 min (900 s)
        $tier1 = $guard->recordFailure($ip, $t0 + 5);
        self::assertTrue($tier1['blocked']);
        self::assertSame(AdminBruteForceGuard::COOLDOWN_TIER_1, $tier1['retryAfter']);
        self::assertTrue($guard->isBlocked($ip, $t0 + 5 + 899));
        self::assertFalse($guard->isBlocked($ip, $t0 + 5 + 901));

        // 10e échec -> 1 h (3600 s)
        for ($i = 6; $i <= 9; $i++) {
            $guard->recordFailure($ip, $t0 + $i);
        }
        $tier2 = $guard->recordFailure($ip, $t0 + 10);
        self::assertSame(AdminBruteForceGuard::COOLDOWN_TIER_2, $tier2['retryAfter']);

        // 20e échec -> 24 h (86400 s)
        for ($i = 11; $i <= 19; $i++) {
            $guard->recordFailure($ip, $t0 + $i);
        }
        $tier3 = $guard->recordFailure($ip, $t0 + 20);
        self::assertSame(AdminBruteForceGuard::COOLDOWN_TIER_3, $tier3['retryAfter']);
    }

    public function testRecordSuccessUnbanAndIpv6Support(): void
    {
        $guard = new AdminBruteForceGuard(new ArrayAdapter());
        $ipv6 = '2001:db8::42';
        $t0 = 1_700_000_000;

        for ($i = 0; $i < 5; $i++) {
            $guard->recordFailure($ipv6, $t0);
        }
        self::assertTrue($guard->isBlocked($ipv6, $t0));

        // Déblocage manuel
        self::assertTrue($guard->unban($ipv6));
        self::assertFalse($guard->isBlocked($ipv6, $t0));
        self::assertSame(0, $guard->getStatus($ipv6, $t0)['failures']);
        self::assertFalse($guard->unban($ipv6));

        // Reset sur succès
        for ($i = 0; $i < 5; $i++) {
            $guard->recordFailure($ipv6, $t0);
        }
        self::assertTrue($guard->isBlocked($ipv6, $t0));
        $guard->recordSuccess($ipv6);
        self::assertFalse($guard->isBlocked($ipv6, $t0));
    }
}
