<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\ContentBlockSanitizer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/apercu')]
final class AdminPreviewController extends AbstractController
{
    public function __construct(
        private readonly ContentBlockSanitizer $blockSanitizer,
    ) {
    }

    #[Route('/blocs', name: 'app_admin_preview_blocks', methods: ['POST'])]
    public function previewBlocks(Request $request): JsonResponse
    {
        $payload = json_decode((string) $request->getContent(), true);
        if (!is_array($payload)) {
            $payload = $request->request->all();
        }

        if (!$this->isCsrfTokenValid('preview_blocks', (string) ($payload['_csrf_token'] ?? ''))) {
            return new JsonResponse(['error' => 'Jeton CSRF invalide.'], Response::HTTP_FORBIDDEN);
        }

        if (isset($payload['blocks']) && is_array($payload['blocks'])) {
            $blocks = $this->blockSanitizer->sanitize($payload['blocks']);
        } else {
            $blocks = $this->blockSanitizer->sanitizeFromJson((string) ($payload['blocksJson'] ?? '[]'));
        }

        $html = $this->renderView('partials/_content_blocks.html.twig', [
            'blocks' => $blocks,
        ]);

        return new JsonResponse([
            'html' => $html,
            'count' => count($blocks),
        ]);
    }
}
