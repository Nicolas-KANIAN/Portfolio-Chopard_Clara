<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\AssetMapper\DigestedModuleImportCompiler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\MappedAsset;

final class DigestedModuleImportCompilerTest extends TestCase
{
    public function testSupportsOnlyAppAndAdminJavascriptModules(): void
    {
        $compiler = new DigestedModuleImportCompiler();

        self::assertTrue($compiler->supports(new MappedAsset(logicalPath: 'app.js', publicPathWithoutDigest: '/assets/app.js', publicPath: '/assets/app-1234.js')));
        self::assertTrue($compiler->supports(new MappedAsset(logicalPath: 'modules/header.js', publicPathWithoutDigest: '/assets/modules/header.js', publicPath: '/assets/modules/header-1234.js')));
        self::assertTrue($compiler->supports(new MappedAsset(logicalPath: 'admin.js', publicPathWithoutDigest: '/assets/admin.js', publicPath: '/assets/admin-1234.js')));
        self::assertTrue($compiler->supports(new MappedAsset(logicalPath: 'admin/preview.js', publicPathWithoutDigest: '/assets/admin/preview.js', publicPath: '/assets/admin/preview-1234.js')));

        self::assertFalse($compiler->supports(new MappedAsset(logicalPath: 'styles/app.css', publicPathWithoutDigest: '/assets/styles/app.css', publicPath: '/assets/styles/app-1234.css')));
        self::assertFalse($compiler->supports(new MappedAsset(logicalPath: 'vendor/swiper.js', publicPathWithoutDigest: '/assets/vendor/swiper.js', publicPath: '/assets/vendor/swiper-1234.js')));
        self::assertFalse($compiler->supports(new MappedAsset(logicalPath: 'other.js', publicPathWithoutDigest: '/assets/other.js', publicPath: '/assets/other-1234.js')));
    }

    public function testCompileRewritesRelativePublicAndAdminImportsToDigestedNames(): void
    {
        $assets = [
            'modules/header.js' => new MappedAsset(logicalPath: 'modules/header.js', publicPathWithoutDigest: '/assets/modules/header.js', publicPath: '/assets/modules/header-deadbeef.js'),
            'admin/preview.js' => new MappedAsset(logicalPath: 'admin/preview.js', publicPathWithoutDigest: '/assets/admin/preview.js', publicPath: '/assets/admin/preview-cafebabe.js'),
            'admin/preview-sync.js' => new MappedAsset(logicalPath: 'admin/preview-sync.js', publicPathWithoutDigest: '/assets/admin/preview-sync.js', publicPath: '/assets/admin/preview-sync-11223344.js'),
        ];

        $mapper = $this->createStub(AssetMapperInterface::class);
        $mapper->method('getAsset')->willReturnCallback(
            static fn (string $logicalPath): ?MappedAsset => $assets[$logicalPath] ?? null
        );

        $compiler = new DigestedModuleImportCompiler();

        $appAsset = new MappedAsset(logicalPath: 'app.js', publicPathWithoutDigest: '/assets/app.js', publicPath: '/assets/app-0001.js');
        $appCompiled = $compiler->compile(
            "import { initHeader } from './modules/header.js';\nimport { missing } from './modules/unknown.js';",
            $appAsset,
            $mapper
        );
        self::assertSame(
            "import { initHeader } from './modules/header-deadbeef.js';\nimport { missing } from './modules/unknown.js';",
            $appCompiled
        );

        $adminAsset = new MappedAsset(logicalPath: 'admin.js', publicPathWithoutDigest: '/assets/admin.js', publicPath: '/assets/admin-0002.js');
        $adminCompiled = $compiler->compile(
            "import { initPreview } from './admin/preview.js';",
            $adminAsset,
            $mapper
        );
        self::assertSame(
            "import { initPreview } from './admin/preview-cafebabe.js';",
            $adminCompiled
        );

        $adminModuleAsset = new MappedAsset(logicalPath: 'admin/preview.js', publicPathWithoutDigest: '/assets/admin/preview.js', publicPath: '/assets/admin/preview-cafebabe.js');
        $adminModuleCompiled = $compiler->compile(
            'import { sync } from "./preview-sync.js";',
            $adminModuleAsset,
            $mapper
        );
        self::assertSame(
            'import { sync } from "./preview-sync-11223344.js";',
            $adminModuleCompiled
        );
    }
}
