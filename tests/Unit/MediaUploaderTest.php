<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\MediaUploader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MediaUploaderTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/portfolio_uploader_test_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0775, true);
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->tmpDir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->tmpDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $entry) {
            if ($entry->isDir()) {
                @rmdir($entry->getPathname());
            } else {
                @unlink($entry->getPathname());
            }
        }
        @rmdir($this->tmpDir);
    }

    public function testUploadImageRejectsInvalidSubdir(): void
    {
        $uploader = new MediaUploader($this->tmpDir);
        $filePath = $this->tmpDir . '/fake.jpg';
        file_put_contents($filePath, 'not an image');
        $upload = new UploadedFile($filePath, 'fake.jpg', 'image/jpeg', null, true);

        $this->expectException(\InvalidArgumentException::class);
        $uploader->uploadImage($upload, '../escape', 'test');
    }

    public function testUploadImageRejectsTextFileDisguisedAsJpg(): void
    {
        $uploader = new MediaUploader($this->tmpDir);
        $filePath = $this->tmpDir . '/evil.jpg';
        file_put_contents($filePath, '<?php echo "hello";');
        $upload = new UploadedFile($filePath, 'evil.jpg', 'image/jpeg', null, true);

        $this->expectException(\RuntimeException::class);
        $uploader->uploadImage($upload, 'projects', 'evil');
    }

    public function testUploadCvPdfRejectsEmptyFile(): void
    {
        $uploader = new MediaUploader($this->tmpDir);
        $filePath = $this->tmpDir . '/empty.pdf';
        file_put_contents($filePath, '');
        $upload = new UploadedFile($filePath, 'empty.pdf', 'application/pdf', null, true);

        $this->expectException(\RuntimeException::class);
        $uploader->uploadCvPdf($upload);
    }

    public function testUploadCvPdfRejectsSpoofedPdfWithoutHeader(): void
    {
        $uploader = new MediaUploader($this->tmpDir);
        $filePath = $this->tmpDir . '/fake.pdf';
        file_put_contents($filePath, 'NOT A PDF DOCUMENT AT ALL');
        $upload = new UploadedFile($filePath, 'fake.pdf', 'application/pdf', null, true);

        $this->expectException(\RuntimeException::class);
        $uploader->uploadCvPdf($upload);
    }

    public function testUploadImageRejectsOversizedDimensions(): void
    {
        $uploader = new MediaUploader($this->tmpDir);
        $filePath = $this->tmpDir . '/bomb.png';
        // En-tête PNG valide avec IHDR 7000x7000 px (8-bit RGB)
        $ihdrData = pack('NNCCCCC', 7000, 7000, 8, 2, 0, 0, 0);
        $ihdrChunk = pack('N', strlen($ihdrData)) . 'IHDR' . $ihdrData . pack('N', crc32('IHDR' . $ihdrData));
        $iendChunk = pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
        file_put_contents($filePath, "\x89PNG\r\n\x1a\n" . $ihdrChunk . $iendChunk);
        $upload = new UploadedFile($filePath, 'bomb.png', 'image/png', null, true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('6000');
        $uploader->uploadImage($upload, 'projects', 'bomb');
    }
}
