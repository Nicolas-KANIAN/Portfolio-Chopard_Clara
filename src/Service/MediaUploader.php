<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Gère le téléversement sécurisé des images (JPG, PNG, WebP) et du CV PDF
 * avec vérification stricte du vrai type MIME et de la taille maximale.
 */
final class MediaUploader
{
    private const ALLOWED_IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private const ALLOWED_SUBDIRS = ['projects', 'parcours'];
    private const MAX_IMAGE_BYTES = 4 * 1024 * 1024; // 4 Mo
    private const MAX_IMAGE_DIMENSION = 6000;
    private const MAX_PDF_BYTES = 5 * 1024 * 1024; // 5 Mo

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function uploadImage(UploadedFile $file, string $subDir, string $baseName): string
    {
        if (!in_array($subDir, self::ALLOWED_SUBDIRS, true)) {
            throw new \InvalidArgumentException('Dossier de destination non autorisé.');
        }

        if (!$file->isValid()) {
            throw new \RuntimeException('Le fichier image n’a pas pu être envoyé correctement.');
        }

        if (($file->getSize() ?? 0) <= 0 || $file->getSize() > self::MAX_IMAGE_BYTES) {
            throw new \RuntimeException('L’image dépasse la taille maximale autorisée (4 Mo).');
        }

        $mime = $this->detectMimeType($file->getPathname());
        if (!array_key_exists($mime, self::ALLOWED_IMAGE_MIMES)) {
            throw new \RuntimeException('Format non pris en charge. Utilisez un fichier JPG, PNG ou WebP.');
        }

        $imageInfo = @getimagesize($file->getPathname());
        if ($imageInfo === false) {
            throw new \RuntimeException('Le fichier envoyé ne semble pas être une image valide.');
        }

        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);
        if ($width <= 0 || $height <= 0 || $width > self::MAX_IMAGE_DIMENSION || $height > self::MAX_IMAGE_DIMENSION) {
            throw new \RuntimeException(sprintf(
                'Les dimensions de l’image dépassent la limite autorisée (%d × %d px).',
                self::MAX_IMAGE_DIMENSION,
                self::MAX_IMAGE_DIMENSION
            ));
        }

        $slugger = new AsciiSlugger('fr');
        $safeBase = strtolower($slugger->slug($baseName !== '' ? $baseName : 'media')->slice(0, 60)->toString());
        if ($safeBase === '') {
            $safeBase = 'media';
        }

        $filename = sprintf('%s-%s.%s', $safeBase, bin2hex(random_bytes(4)), self::ALLOWED_IMAGE_MIMES[$mime]);
        $targetDir = $this->projectDir . '/public/uploads/' . $subDir;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new \RuntimeException('Impossible de créer le dossier d’enregistrement des images.');
        }

        $file->move($targetDir, $filename);
        $this->stripExifMetadata($targetDir . '/' . $filename, $mime);

        return 'uploads/' . $subDir . '/' . $filename;
    }

    public function uploadCvPdf(UploadedFile $file): void
    {
        if (!$file->isValid()) {
            throw new \RuntimeException('Le fichier PDF n’a pas pu être envoyé correctement.');
        }

        if (($file->getSize() ?? 0) <= 0 || $file->getSize() > self::MAX_PDF_BYTES) {
            throw new \RuntimeException('Le CV PDF dépasse la taille maximale autorisée (5 Mo).');
        }

        $mime = $this->detectMimeType($file->getPathname());
        if ($mime !== 'application/pdf') {
            throw new \RuntimeException('Le fichier doit être un véritable document PDF.');
        }

        $header = @file_get_contents($file->getPathname(), false, null, 0, 5);
        if ($header !== '%PDF-') {
            throw new \RuntimeException('La signature du fichier PDF est invalide.');
        }

        $targetDir = $this->projectDir . '/public/documents';
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new \RuntimeException('Impossible de créer le dossier des documents.');
        }

        // Remplacement atomique via fichier temporaire dans le même répertoire
        $tmpName = sprintf('CV-Clara-Chopard.pdf.%s.tmp', bin2hex(random_bytes(6)));
        $tmpPath = $targetDir . '/' . $tmpName;
        $finalPath = $targetDir . '/CV-Clara-Chopard.pdf';

        try {
            $file->move($targetDir, $tmpName);
            @chmod($tmpPath, 0644);
            if (!@rename($tmpPath, $finalPath)) {
                throw new \RuntimeException('Impossible de remplacer le fichier CV PDF de façon atomique.');
            }
        } catch (\Throwable $e) {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
            throw $e;
        }
    }

    private function detectMimeType(string $path): string
    {
        $finfo = new \finfo(\FILEINFO_MIME_TYPE);

        return (string) $finfo->file($path);
    }

    /**
     * Ré-encode proprement l'image via GD si disponible afin de supprimer
     * les métadonnées EXIF (GPS, appareil, etc.) tout en préservant la transparence PNG/WebP.
     */
    private function stripExifMetadata(string $filePath, string $mime): void
    {
        if (!\extension_loaded('gd')) {
            return;
        }

        $resource = match ($mime) {
            'image/jpeg' => \function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($filePath) : false,
            'image/png' => \function_exists('imagecreatefrompng') ? @imagecreatefrompng($filePath) : false,
            'image/webp' => \function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($filePath) : false,
            default => false,
        };

        if (!$resource instanceof \GdImage) {
            return;
        }

        $tmpPath = $filePath . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $saved = false;
        try {
            if ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($resource, false);
                imagesavealpha($resource, true);
            }

            $saved = match ($mime) {
                'image/jpeg' => \function_exists('imagejpeg') && imagejpeg($resource, $tmpPath, 88),
                'image/png' => \function_exists('imagepng') && imagepng($resource, $tmpPath, 6),
                'image/webp' => \function_exists('imagewebp') && imagewebp($resource, $tmpPath, 86),
                default => false,
            };

            if ($saved && is_file($tmpPath) && filesize($tmpPath) > 0) {
                @chmod($tmpPath, 0644);
                @rename($tmpPath, $filePath);
            }
        } finally {
            imagedestroy($resource);
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }
}
