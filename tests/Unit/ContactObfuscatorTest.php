<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\ContactObfuscator;
use PHPUnit\Framework\TestCase;

final class ContactObfuscatorTest extends TestCase
{
    public function testEmailAndPhoneAreObfuscatedAndReversible(): void
    {
        $email = 'contact@exemple.fr';
        $phone = '07 71 82 91 48';
        $obfuscator = new ContactObfuscator($email, $phone);

        foreach (['email' => $email, 'phone' => $phone] as $kind => $expected) {
            $payload = $obfuscator->getPayload($kind);
            self::assertSame($kind, $payload['kind']);
            self::assertGreaterThanOrEqual(7, $payload['key']);
            self::assertLessThanOrEqual(23, $payload['key']);
            self::assertStringNotContainsString($expected, $payload['codes']);
            self::assertSame($expected, $this->decode($payload['codes'], $payload['key']));
        }
    }

    public function testUnsupportedKindThrowsException(): void
    {
        $obfuscator = new ContactObfuscator('a@b.fr', '0600000000');

        $this->expectException(\InvalidArgumentException::class);
        $obfuscator->getPayload('fax');
    }

    private function decode(string $codes, int $key): string
    {
        $parts = explode('.', $codes);
        $chars = [];
        foreach ($parts as $idx => $part) {
            $chars[] = chr(((int) $part) - $key - ($idx % 5));
        }

        return strrev(implode('', $chars));
    }
}
