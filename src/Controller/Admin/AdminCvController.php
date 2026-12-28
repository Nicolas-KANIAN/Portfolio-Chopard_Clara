<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\ContactMessageRepository;
use App\Service\MediaUploader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/cv')]
final class AdminCvController extends AbstractController
{
    #[Route('', name: 'app_admin_cv', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        MediaUploader $mediaUploader,
        ContactMessageRepository $messageRepository,
        #[Autowire('%kernel.project_dir%')] string $projectDir,
    ): Response {
        $cvPath = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin_cv_upload', (string) $request->request->get('_csrf_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $file = $request->files->get('cvFile');
            if (!$file instanceof UploadedFile) {
                $this->addFlash('error', 'Merci de sélectionner un fichier PDF avant d’envoyer.');
            } else {
                try {
                    $mediaUploader->uploadCvPdf($file);
                    $this->addFlash('success', 'Votre nouveau CV PDF est en ligne et prêt au téléchargement.');

                    return $this->redirectToRoute('app_admin_cv');
                } catch (\Throwable $e) {
                    $this->addFlash('error', $e->getMessage());
                }
            }
        }

        $exists = is_file($cvPath);

        return $this->render('admin/cv/index.html.twig', [
            'cvExists' => $exists,
            'cvSizeKb' => $exists ? round((int) filesize($cvPath) / 1024, 1) : 0,
            'cvUpdatedAt' => $exists ? (new \DateTimeImmutable())->setTimestamp((int) filemtime($cvPath)) : null,
            'unreadCount' => $messageRepository->countUnread(),
        ]);
    }

    #[Route('/apercu', name: 'app_admin_cv_preview', methods: ['GET'])]
    public function preview(#[Autowire('%kernel.project_dir%')] string $projectDir): BinaryFileResponse
    {
        $cvPath = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        if (!is_file($cvPath)) {
            throw $this->createNotFoundException('Le CV demandé est introuvable.');
        }

        $response = new BinaryFileResponse($cvPath);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            'CV-Clara-Chopard.pdf'
        );

        return $response;
    }
}
