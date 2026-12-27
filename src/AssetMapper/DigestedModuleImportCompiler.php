<?php

declare(strict_types=1);

namespace App\AssetMapper;

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\Compiler\AssetCompilerInterface;
use Symfony\Component\AssetMapper\MappedAsset;

/**
 * Réécrit les imports ES relatifs (./modules/*.js) vers leurs noms hashés
 * afin que app.js fonctionne directement sous script-src 'self' sans importmap inline.
 */
final class DigestedModuleImportCompiler implements AssetCompilerInterface
{
    public function supports(MappedAsset $asset): bool
    {
        return 'js' === $asset->publicExtension
            && ('app.js' === $asset->logicalPath || str_starts_with($asset->logicalPath, 'modules/'));
    }

    public function compile(string $content, MappedAsset $asset, AssetMapperInterface $assetMapper): string
    {
        $isApp = 'app.js' === $asset->logicalPath;

        return preg_replace_callback(
            '/(from\s+[\'"])(\.\/(?:modules\/)?[a-z0-9_-]+\.js)([\'"])/i',
            static function (array $matches) use ($assetMapper, $isApp): string {
                $targetLogicalPath = $isApp
                    ? ltrim($matches[2], './')
                    : 'modules/' . basename($matches[2]);

                $target = $assetMapper->getAsset($targetLogicalPath);
                if (null === $target) {
                    return $matches[0];
                }

                $prefix = $isApp ? './modules/' : './';

                return $matches[1] . $prefix . basename($target->publicPath) . $matches[3];
            },
            $content
        ) ?? $content;
    }
}
