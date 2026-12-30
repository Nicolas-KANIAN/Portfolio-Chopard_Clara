<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

final class DocumentController extends AbstractController
{
    #[Route('/telecharger-cv', name: 'app_download_cv', methods: ['GET'])]
    public function downloadCv(#[Autowire('%kernel.project_dir%')] string $projectDir): BinaryFileResponse
    {
        $path = $projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        if (!is_file($path)) {
            throw $this->createNotFoundException('Le CV demandé est introuvable.');
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Cache-Control', 'no-cache, must-revalidate');
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            'CV-Clara-Chopard.pdf'
        );

        return $response;
    }
}
