<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\SiteContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AboutController extends AbstractController
{
    #[Route('/en-cuisine', name: 'app_about', methods: ['GET'])]
    public function index(SiteContentProvider $contentProvider): Response
    {
        return $this->render('about/index.html.twig', [
            'about' => $contentProvider->getAboutData(),
            'aboutBlocks' => $contentProvider->getPageBlocks(SiteContentProvider::KEY_ABOUT_BLOCKS),
        ]);
    }
}
