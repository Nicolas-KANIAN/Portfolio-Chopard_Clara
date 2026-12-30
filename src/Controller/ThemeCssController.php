<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\SiteContentProvider;
use App\Service\ThemePaletteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ThemeCssController extends AbstractController
{
    #[Route('/theme-custom.css', name: 'app_theme_custom_css', methods: ['GET'])]
    public function customCss(
        Request $request,
        SiteContentProvider $contentProvider,
        ThemePaletteService $paletteService,
    ): Response {
        $appearance = $contentProvider->getAppearance();
        $css = $paletteService->renderCustomCss($appearance);
        $versionHash = $paletteService->getVersionHash($appearance);
        $requestedVersion = trim($request->query->getString('v', ''));

        $response = new Response($css, Response::HTTP_OK, [
            'Content-Type' => 'text/css; charset=UTF-8',
        ]);
        $response->setPublic();
        $response->setEtag(hash('sha256', $css));

        if ($requestedVersion !== '' && hash_equals($versionHash, $requestedVersion)) {
            $response->setMaxAge(31536000);
            $response->setImmutable();
        } else {
            $response->setMaxAge(60);
            $response->headers->addCacheControlDirective('must-revalidate', true);
        }

        $response->isNotModified($request);

        return $response;
    }
}
