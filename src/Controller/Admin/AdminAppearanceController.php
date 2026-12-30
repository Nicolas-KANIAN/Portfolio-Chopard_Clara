<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\AppearanceSettingsService;
use App\Service\SiteContentProvider;
use App\Service\ThemePaletteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/apparence')]
final class AdminAppearanceController extends AbstractController
{
    public function __construct(
        private readonly SiteContentProvider $contentProvider,
        private readonly AppearanceSettingsService $settingsService,
    ) {
    }

    #[Route('', name: 'app_admin_appearance', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('appearance_save', (string) $request->request->get('_csrf_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $result = $this->settingsService->processRequest($request);
            $payload = $result['payload'];
            $validationErrors = $result['errors'];

            if ($validationErrors !== []) {
                foreach ($validationErrors as $err) {
                    $this->addFlash('error', $err);
                }

                return $this->render('admin/appearance/index.html.twig', [
                    'appearance' => $payload,
                    'seoPages' => AppearanceSettingsService::SEO_PAGES,
                    'seoDefaults' => SiteContentProvider::SEO_DEFAULTS,
                    'themePresets' => ThemePaletteService::PRESETS,
                    'defaultCustomPalette' => ThemePaletteService::DEFAULT_CUSTOM_PALETTE,
                    'initialDirty' => true,
                ], new Response('', Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->contentProvider->save(SiteContentProvider::KEY_APPEARANCE, $payload);
            $this->addFlash('success', 'Les réglages d’apparence et de visibilité Google ont été enregistrés.');

            return $this->redirectToRoute('app_admin_appearance');
        }

        return $this->render('admin/appearance/index.html.twig', [
            'appearance' => $this->contentProvider->getAppearance(),
            'seoPages' => AppearanceSettingsService::SEO_PAGES,
            'seoDefaults' => SiteContentProvider::SEO_DEFAULTS,
            'themePresets' => ThemePaletteService::PRESETS,
            'defaultCustomPalette' => ThemePaletteService::DEFAULT_CUSTOM_PALETTE,
            'initialDirty' => false,
        ]);
    }

    #[Route('/reinitialiser', name: 'app_admin_appearance_reset', methods: ['POST'])]
    public function reset(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('appearance_reset', (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $defaults = $this->contentProvider->getDefaults()[SiteContentProvider::KEY_APPEARANCE];
        $this->contentProvider->save(SiteContentProvider::KEY_APPEARANCE, $defaults);
        $this->addFlash('success', 'La charte graphique et les titres Google d’origine ont été restaurés.');

        return $this->redirectToRoute('app_admin_appearance');
    }
}
