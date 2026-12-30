<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\ContentBlockSanitizer;
use PHPUnit\Framework\TestCase;

final class ContentBlockSanitizerTest extends TestCase
{
    public function testInvalidOrEmptyJsonReturnsEmptyArray(): void
    {
        $sanitizer = new ContentBlockSanitizer();
        self::assertSame([], $sanitizer->sanitizeFromJson(null));
        self::assertSame([], $sanitizer->sanitizeFromJson(''));
        self::assertSame([], $sanitizer->sanitizeFromJson('{invalide'));
        self::assertSame([], $sanitizer->sanitizeFromJson('"texte"'));
    }

    public function testSanitizesAllowedTypesAndBlocksXssAndTraversal(): void
    {
        $sanitizer = new ContentBlockSanitizer();
        $result = $sanitizer->sanitize([
            ['type' => 'unknown_type', 'body' => 'Doit être ignoré'],
            ['type' => 'text', 'heading' => 'Titre', 'body' => "Texte\x00propre", 'align' => 'center'],
            [
                'type' => 'stats',
                'heading' => 'KPI',
                'items' => [
                    ['value' => '1', 'label' => 'A'],
                    ['value' => '2', 'label' => 'B'],
                    ['value' => '3', 'label' => 'C'],
                    ['value' => '4', 'label' => 'D'],
                    ['value' => '5', 'label' => 'Trop'],
                ],
            ],
            [
                'type' => 'media_cta',
                'mode' => 'cta',
                'ctaLabel' => 'Cliquez',
                'ctaUrl' => 'javascript:alert(1)',
                'videoPath' => '../etc/passwd',
            ],
            [
                'type' => 'media_cta',
                'mode' => 'cta',
                'ctaLabel' => 'Sûr',
                'ctaUrl' => '//evil.example/x',
            ],
            [
                'type' => 'media_cta',
                'mode' => 'cta',
                'ctaLabel' => 'Interne',
                'ctaUrl' => '/a-la-carte',
            ],
            [
                'type' => 'gallery',
                'items' => [
                    ['src' => 'uploads/projects/ok.jpg', 'caption' => 'OK'],
                    ['src' => '../../secret.jpg', 'caption' => 'NON'],
                ],
            ],
            ['type' => 'divider', 'style' => 'dotted'],
        ]);

        self::assertCount(7, $result);
        self::assertSame('text', $result[0]['type']);
        self::assertSame('Textepropre', $result[0]['body']);
        self::assertSame('center', $result[0]['align']);

        // Plafond de 4 statistiques
        self::assertCount(4, $result[1]['items']);

        // Neutralisation javascript:, //evil et path traversal
        self::assertSame('', $result[2]['ctaUrl']);
        self::assertSame('', $result[2]['videoPath']);
        self::assertSame('', $result[3]['ctaUrl']);
        self::assertSame('/a-la-carte', $result[4]['ctaUrl']);

        // Galerie : seul le chemin valide est conservé
        self::assertCount(1, $result[5]['items']);
        self::assertSame('uploads/projects/ok.jpg', $result[5]['items'][0]['src']);

        self::assertSame('dotted', $result[6]['style']);
    }

    public function testEnforcesMaxFortyBlocksLimit(): void
    {
        $sanitizer = new ContentBlockSanitizer();
        $many = array_fill(0, 55, ['type' => 'divider', 'style' => 'gold']);
        $clean = $sanitizer->sanitize($many);

        self::assertCount(40, $clean);
    }
}
