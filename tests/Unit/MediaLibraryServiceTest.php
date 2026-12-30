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
}
