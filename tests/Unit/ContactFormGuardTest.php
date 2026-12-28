<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\ContactFormGuard;
use PHPUnit\Framework\TestCase;

final class ContactFormGuardTest extends TestCase
{
    public function testValidTimestampTokenIsAcceptedWithinWindow(): void
    {
        $guard = new ContactFormGuard('test-secret-key', 2);
        $token = $guard->createTimestampToken(1000);

        self::assertTrue($guard->isValidFillDuration($token['ts'], $token['sig'], 1002));
        self::assertTrue($guard->isValidFillDuration($token['ts'], $token['sig'], 1060));
        self::assertTrue($guard->isValidFillDuration($token['ts'], $token['sig'], 22600));
    }

    public function testTooFastExpiredOrTamperedTokenIsRejected(): void
    {
        $guard = new ContactFormGuard('test-secret-key', 2);
        $token = $guard->createTimestampToken(1000);

        self::assertFalse($guard->isValidFillDuration($token['ts'], $token['sig'], 1001));
        self::assertFalse($guard->isValidFillDuration($token['ts'], $token['sig'], 22601));
        self::assertFalse($guard->isValidFillDuration($token['ts'], 'invalid-signature', 1010));
        self::assertFalse($guard->isValidFillDuration('not-a-number', $token['sig'], 1010));
        self::assertFalse($guard->isValidFillDuration(null, null, 1010));
    }

    public function testSanitizeHeaderValueStripsCrlfAndControlChars(): void
    {
        $guard = new ContactFormGuard('test-secret-key');

        self::assertSame(
            'Bonjour Bcc: evil@example.com',
            $guard->sanitizeHeaderValue("Bonjour\r\nBcc: evil@example.com\0")
        );
        self::assertSame('Nom Propre', $guard->sanitizeHeaderValue("  Nom\t\nPropre  "));
        self::assertSame('', $guard->sanitizeHeaderValue(null));
    }

    public function testEmptySecretThrowsRuntimeExceptionOnCreateToken(): void
    {
        $guard = new ContactFormGuard('');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('APP_SECRET');

        $guard->createTimestampToken(1000);
    }

    public function testWhitespaceSecretThrowsRuntimeExceptionOnValidateToken(): void
    {
        $guard = new ContactFormGuard('   ');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('APP_SECRET');

        $guard->isValidFillDuration('1000', 'deadbeef', 1010);
    }
}
