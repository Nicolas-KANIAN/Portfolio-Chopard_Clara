<?php

declare(strict_types=1);

namespace App\AssetMapper;

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\Compiler\AssetCompilerInterface;
use Symfony\Component\AssetMapper\MappedAsset;

/**
 * Réécrit les imports ES relatifs (./modules/*.js et ./admin/*.js) vers leurs noms hashés
 * afin que app.js et admin.js fonctionnent directement sous script-src 'self' sans importmap inline.
 */
final class DigestedModuleImportCompiler implements AssetCompilerInterface
{
    public function supports(MappedAsset $asset): bool
    {
        $ext = isset($asset->publicExtension) ? $asset->publicExtension : pathinfo($asset->logicalPath, \PATHINFO_EXTENSION);

        return 'js' === $ext
            && (
                'app.js' === $asset->logicalPath
                || str_starts_with($asset->logicalPath, 'modules/')
                || 'admin.js' === $asset->logicalPath
                || str_starts_with($asset->logicalPath, 'admin/')
            );
    }

    public function compile(string $content, MappedAsset $asset, AssetMapperInterface $assetMapper): string
    {
        $isApp = 'app.js' === $asset->logicalPath;
        $isAdmin = 'admin.js' === $asset->logicalPath;
        $isAdminModule = str_starts_with($asset->logicalPath, 'admin/');

        return preg_replace_callback(
            '/(from\s+[\'"])(\.\/(?:(?:modules|admin)\/)?[a-z0-9_-]+\.js)([\'"])/i',
            static function (array $matches) use ($assetMapper, $isApp, $isAdmin, $isAdminModule): string {
                if ($isApp || $isAdmin) {
                    $targetLogicalPath = ltrim($matches[2], './');
                    $dirPrefix = $isApp ? './modules/' : './admin/';
                } else {
                    $folder = $isAdminModule ? 'admin' : 'modules';
                    $targetLogicalPath = $folder . '/' . basename($matches[2]);
                    $dirPrefix = './';
                }

                $target = $assetMapper->getAsset($targetLogicalPath);
                if (null === $target) {
                    return $matches[0];
                }

                return $matches[1] . $dirPrefix . basename($target->publicPath) . $matches[3];
            },
            $content
        ) ?? $content;
    }
}
