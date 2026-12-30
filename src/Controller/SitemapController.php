<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ProjectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SitemapController extends AbstractController
{
    #[Route('/sitemap.xml', name: 'app_sitemap', methods: ['GET'])]
    public function index(ProjectRepository $projectRepository): Response
    {
        $lastmod = (new \DateTimeImmutable())->format('Y-m-d');

        $urls = [
            ['loc' => $this->generateUrl('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '1.0', 'changefreq' => 'monthly', 'lastmod' => $lastmod],
            ['loc' => $this->generateUrl('app_about', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.8', 'changefreq' => 'monthly', 'lastmod' => $lastmod],
            ['loc' => $this->generateUrl('app_projects', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.9', 'changefreq' => 'monthly', 'lastmod' => $lastmod],
            ['loc' => $this->generateUrl('app_journey', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.8', 'changefreq' => 'monthly', 'lastmod' => $lastmod],
            ['loc' => $this->generateUrl('app_contact', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.7', 'changefreq' => 'yearly', 'lastmod' => $lastmod],
            ['loc' => $this->generateUrl('app_legal', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.3', 'changefreq' => 'yearly', 'lastmod' => $lastmod],
        ];

        foreach ($projectRepository->findPublished() as $project) {
            $urls[] = [
                'loc' => $this->generateUrl('app_project_show', ['slug' => $project->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL),
                'priority' => '0.8',
                'changefreq' => 'monthly',
                'lastmod' => $lastmod,
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $entry) {
            $loc = htmlspecialchars($entry['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= "    <url>\n";
            $xml .= "        <loc>{$loc}</loc>\n";
            $xml .= "        <lastmod>{$entry['lastmod']}</lastmod>\n";
            $xml .= "        <changefreq>{$entry['changefreq']}</changefreq>\n";
            $xml .= "        <priority>{$entry['priority']}</priority>\n";
            $xml .= "    </url>\n";
        }
        $xml .= '</urlset>' . "\n";

        $response = new Response($xml, Response::HTTP_OK, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
        $response->headers->set('Cache-Control', 'public, max-age=3600');

        return $response;
    }
}
