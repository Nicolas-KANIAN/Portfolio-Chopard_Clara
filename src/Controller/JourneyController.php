<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\SiteContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class JourneyController extends AbstractController
{
    #[Route('/le-parcours', name: 'app_journey', methods: ['GET'])]
    public function index(SiteContentProvider $contentProvider): Response
    {
        return $this->render('journey/index.html.twig', [
            'journey' => $contentProvider->getJourneyData(),
            'journeyBlocks' => $contentProvider->getPageBlocks(SiteContentProvider::KEY_JOURNEY_BLOCKS),
        ]);
    }
}
