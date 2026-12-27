<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\ContactMessageRepository;
use App\Service\MediaLibraryService;
use App\Service\MediaUploader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/medias')]
final class AdminMediaController extends AbstractController
{
    public function __construct(
        private readonly MediaLibraryService $mediaLibrary,
        private readonly MediaUploader $mediaUploader,
        private readonly ContactMessageRepository $messageRepository,
    ) {
    }

    #[Route('', name: 'app_admin_medias', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $scope = (string) $request->query->get('filtre', 'all');
        if (!in_array($scope, ['all', 'uploads', 'site'], true)) {
            $scope = 'all';
        }
        $query = trim((string) $request->query->get('q', ''));
        $items = $this->mediaLibrary->listAll($scope, $query);

        return $this->render('admin/media/index.html.twig', [
            'items' => $items,
            'scope' => $scope,
            'query' => $query,
            'uploadsCount' => count($this->mediaLibrary->listAll('uploads')),
            'siteCount' => count($this->mediaLibrary->listAll('site')),
            'unreadCount' => $this->messageRepository->countUnread(),
        ]);
    }

    #[Route('/liste', name: 'app_admin_media_list', methods: ['GET'])]
    public function listJson(Request $request): JsonResponse
    {
        $scope = (string) $request->query->get('filtre', 'all');
        if (!in_array($scope, ['all', 'uploads', 'site'], true)) {
            $scope = 'all';
        }
        $query = trim((string) $request->query->get('q', ''));

        return new JsonResponse([
            'items' => $this->mediaLibrary->listAll($scope, $query),
        ]);
    }

    #[Route('/upload', name: 'app_admin_media_upload', methods: ['POST'])]
    public function upload(Request $request): Response
    {
        $isAjax = $request->isXmlHttpRequest() || str_contains((string) $request->headers->get('Accept'), 'application/json');

        if (!$this->isCsrfTokenValid('media_upload', (string) $request->request->get('_csrf_token'))) {
            if ($isAjax) {
                return new JsonResponse(['error' => 'Jeton CSRF invalide.'], Response::HTTP_FORBIDDEN);
            }
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $folder = (string) $request->request->get('folder', 'projects');
        if (!in_array($folder, ['projects', 'parcours'], true)) {
            $folder = 'projects';
        }

        $rawFiles = $request->files->all('files');
        if ($rawFiles === []) {
            $single = $request->files->get('file');
            if ($single instanceof UploadedFile) {
                $rawFiles = [$single];
            }
        }

        $uploaded = [];
        $errors = [];
        foreach ($rawFiles as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }
            try {
                $base = pathinfo($file->getClientOriginalName(), \PATHINFO_FILENAME);
                $path = $this->mediaUploader->uploadImage($file, $folder, $base);
                $uploaded[] = [
                    'path' => $path,
                    'url' => '/' . $path,
                    'name' => basename($path),
                ];
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        if ($isAjax) {
            return new JsonResponse([
                'uploaded' => $uploaded,
                'errors' => $errors,
            ], $uploaded === [] && $errors !== [] ? Response::HTTP_BAD_REQUEST : Response::HTTP_OK);
        }

        if ($uploaded !== []) {
            $this->addFlash('success', sprintf('%d image(s) ajoutée(s) à la médiathèque.', count($uploaded)));
        }
        foreach ($errors as $error) {
            $this->addFlash('error', $error);
        }

        return $this->redirectToRoute('app_admin_medias', ['filtre' => 'uploads']);
    }

    #[Route('/supprimer', name: 'app_admin_media_delete', methods: ['POST'])]
    public function delete(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('media_delete', (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $path = (string) $request->request->get('path', '');
        try {
            $this->mediaLibrary->deleteUploadedImage($path);
            $this->addFlash('success', 'L’image a bien été supprimée de la médiathèque.');
        } catch (\Throwable $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_medias', ['filtre' => 'uploads']);
    }
}
