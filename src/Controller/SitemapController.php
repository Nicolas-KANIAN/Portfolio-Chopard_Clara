<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use App\Repository\SiteContentRepository;
use App\Service\SiteContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SitemapController extends AbstractController
{
    private const FALLBACK_LASTMOD = '2026-01-01';

    #[Route('/sitemap.xml', name: 'app_sitemap', methods: ['GET'])]
    public function index(
        ProjectRepository $projectRepository,
        JourneyEntryRepository $journeyEntryRepository,
        SiteContentRepository $siteContentRepository,
    ): Response {
        $contentDates = [];
        foreach ($siteContentRepository->findAll() as $content) {
            $contentDates[$content->getContentKey()] = $content->getUpdatedAt();
        }

        $publishedProjects = $projectRepository->findPublished();
        $projectDates = array_map(
            static fn ($project): ?\DateTimeImmutable => $project->getUpdatedAt(),
            $publishedProjects
        );

        $publishedJourney = $journeyEntryRepository->findAllPublishedOrdered();
        $journeyDates = array_map(
            static fn ($entry): ?\DateTimeImmutable => $entry->getUpdatedAt(),
            $publishedJourney
        );

        $appearanceDate = $contentDates[SiteContentProvider::KEY_APPEARANCE] ?? null;

        $homeLastmod = $this->resolveLastmod([
            $contentDates[SiteContentProvider::KEY_HOME_HERO] ?? null,
            $contentDates[SiteContentProvider::KEY_HOME_BIO] ?? null,
            $contentDates[SiteContentProvider::KEY_STATUS_ALTERNANCE] ?? null,
            $contentDates[SiteContentProvider::KEY_SKILLS_COLUMNS] ?? null,
            $contentDates[SiteContentProvider::KEY_HOME_BLOCKS] ?? null,
            $appearanceDate,
            ...$projectDates,
        ]);

        $aboutLastmod = $this->resolveLastmod([
            $contentDates[SiteContentProvider::KEY_ABOUT_PROFILE] ?? null,
            $contentDates[SiteContentProvider::KEY_ABOUT_BLOCKS] ?? null,
            $appearanceDate,
        ]);

        $projectsLastmod = $this->resolveLastmod([
            $appearanceDate,
            ...$projectDates,
        ]);

        $journeyLastmod = $this->resolveLastmod([
            $contentDates[SiteContentProvider::KEY_JOURNEY_HIGHLIGHT] ?? null,
            $contentDates[SiteContentProvider::KEY_JOURNEY_BLOCKS] ?? null,
            $appearanceDate,
            ...$journeyDates,
        ]);

        $contactLastmod = $this->resolveLastmod([
            $contentDates[SiteContentProvider::KEY_CONTACT_INFO] ?? null,
            $contentDates[SiteContentProvider::KEY_STATUS_ALTERNANCE] ?? null,
            $appearanceDate,
        ]);

        $legalLastmod = $this->resolveLastmod([
            $contentDates[SiteContentProvider::KEY_CONTACT_INFO] ?? null,
            $appearanceDate,
        ]);

        $urls = [
            ['loc' => $this->generateUrl('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '1.0', 'changefreq' => 'monthly', 'lastmod' => $homeLastmod],
            ['loc' => $this->generateUrl('app_about', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.8', 'changefreq' => 'monthly', 'lastmod' => $aboutLastmod],
            ['loc' => $this->generateUrl('app_projects', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.9', 'changefreq' => 'monthly', 'lastmod' => $projectsLastmod],
            ['loc' => $this->generateUrl('app_journey', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.8', 'changefreq' => 'monthly', 'lastmod' => $journeyLastmod],
            ['loc' => $this->generateUrl('app_contact', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.7', 'changefreq' => 'yearly', 'lastmod' => $contactLastmod],
            ['loc' => $this->generateUrl('app_legal', [], UrlGeneratorInterface::ABSOLUTE_URL), 'priority' => '0.3', 'changefreq' => 'yearly', 'lastmod' => $legalLastmod],
        ];

        foreach ($publishedProjects as $project) {
            $urls[] = [
                'loc' => $this->generateUrl('app_project_show', ['slug' => $project->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL),
                'priority' => '0.8',
                'changefreq' => 'monthly',
                'lastmod' => $this->resolveLastmod([$project->getUpdatedAt(), $appearanceDate]),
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

    /**
     * @param list<\DateTimeImmutable|null> $dates
     */
    private function resolveLastmod(array $dates): string
    {
        $latest = null;
        foreach ($dates as $date) {
            if (!$date instanceof \DateTimeImmutable) {
                continue;
            }
            if ($latest === null || $date > $latest) {
                $latest = $date;
            }
        }

        return $latest !== null ? $latest->format('Y-m-d') : self::FALLBACK_LASTMOD;
    }
}
