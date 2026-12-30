<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\MediaLibraryService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MediaLibraryServiceTest extends KernelTestCase
{
    private function getService(): MediaLibraryService
    {
        self::bootKernel();

        /** @var MediaLibraryService $service */
        $service = self::getContainer()->get(MediaLibraryService::class);

        return $service;
    }

    public function testDeleteUploadedImageRejectsNullByte(): void
    {
        $service = $this->getService();
        $this->expectException(\InvalidArgumentException::class);
        $service->deleteUploadedImage("uploads/projects/test.jpg\0.png");
    }

    public function testDeleteUploadedImageRejectsTraversal(): void
    {
        $service = $this->getService();
        $this->expectException(\InvalidArgumentException::class);
        $service->deleteUploadedImage('uploads/projects/../../.env');
    }

    public function testDeleteUploadedImageRejectsNonUploadDirectory(): void
    {
        $service = $this->getService();
        $this->expectException(\RuntimeException::class);
        $service->deleteUploadedImage('images/gastronomie/menu-editorial.jpg');
    }

    public function testListAllAndOrphanDetection(): void
    {
        $service = $this->getService();
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');
        $uploadsDir = $projectDir . '/public/uploads/projects';
        if (!is_dir($uploadsDir)) {
            mkdir($uploadsDir, 0775, true);
        }

        $filename = 'orphan-unit-check-' . bin2hex(random_bytes(4)) . '.png';
        $fullPath = $uploadsDir . '/' . $filename;
        $relPath = 'uploads/projects/' . $filename;
        // Minimal valid 1x1 PNG
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        self::assertIsString($pngBytes);
        file_put_contents($fullPath, $pngBytes);

        try {
            $service->reset();

            $all = $service->listAll('all');
            self::assertNotEmpty($all);
            $first = $all[0];
            foreach (['path', 'url', 'name', 'folder', 'scope', 'width', 'height', 'sizeKb', 'deletable', 'usages'] as $key) {
                self::assertArrayHasKey($key, $first);
            }

            $uploads = $service->listAll('uploads', $filename);
            self::assertCount(1, $uploads);
            self::assertSame($relPath, $uploads[0]['path']);
            self::assertSame('uploads', $uploads[0]['scope']);
            self::assertTrue($uploads[0]['deletable']);
            self::assertSame([], $uploads[0]['usages']);

            $orphans = $service->findOrphanedUploads();
            $orphanPaths = array_column($orphans, 'path');
            self::assertContains($relPath, $orphanPaths);
        } finally {
            @unlink($fullPath);
            $service->reset();
        }
    }
}
