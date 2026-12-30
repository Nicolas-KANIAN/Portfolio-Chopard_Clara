<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Project;
use App\Repository\ContactMessageRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Calcule le bilan de santé (8 contrôles) et les métriques ressources du Studio Admin
 * en un seul scan disque de la médiathèque.
 */
final class DashboardHealthService
{
    public function __construct(
        private readonly ContactMessageRepository $messageRepository,
        private readonly MediaLibraryService $mediaLibrary,
        private readonly ThemePaletteService $paletteService,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @param list<Project> $publishedProjects
     * @param array<string, mixed> $appearance
     *
     * @return array{
     *     cvExists: bool,
     *     cvSizeKb: float,
     *     cvUpdatedAt: ?\DateTimeImmutable,
     *     mediaTotal: int,
     *     mediaUsed: int,
     *     healthChecks: list<array{label: string, status: string, detail: string, href: string}>,
     *     healthWarnings: list<array{label: string, status: string, detail: string, href: string}>,
     *     healthScore: int,
     *     healthTotal: int
     * }
     */
    public function build(
        array $publishedProjects,
        int $projectsDraft,
        int $journeyHidden,
        int $unreadCount,
        int $staleUnreadCount,
        array $appearance,
    ): array {
        $projectsPublished = count($publishedProjects);
        $themeKey = (string) ($appearance['theme'] ?? 'bordeaux');

        // 1. CV PDF (alerte si manquant ou > 180 jours)
        $cvPath = $this->projectDir . '/public/documents/CV-Clara-Chopard.pdf';
        $cvExists = is_file($cvPath);
        $cvSizeKb = $cvExists ? round((int) filesize($cvPath) / 1024, 1) : 0.0;
        $cvUpdatedAt = $cvExists ? (new \DateTimeImmutable())->setTimestamp((int) filemtime($cvPath)) : null;
        $cvStale = $cvUpdatedAt !== null && $cvUpdatedAt < new \DateTimeImmutable('-180 days');
        $cvCheck = [
            'label' => 'CV PDF en ligne',
            'status' => ($cvExists && !$cvStale) ? 'ok' : 'warn',
            'detail' => !$cvExists
                ? 'Manquant'
                : ($cvStale ? sprintf('Ancien (%s)', $cvUpdatedAt->format('d/m/Y')) : sprintf('%s Ko · %s', $cvSizeKb, $cvUpdatedAt->format('d/m/Y'))),
            'href' => $this->urlGenerator->generate('app_admin_cv'),
        ];

        // 2. Projets publiés & médias (couverture, alt, contenu non vide)
        $incompleteProjects = 0;
        foreach ($publishedProjects as $project) {
            $hasCover = trim($project->getCover()) !== '';
            $hasAlt = trim($project->getCoverAlt()) !== '';
            $hasBody = $project->getDescription() !== [] || $project->getContentBlocks() !== [];
            if (!$hasCover || !$hasAlt || !$hasBody) {
                $incompleteProjects++;
            }
        }
        $projectsCheck = [
            'label' => 'Projets publiés & médias',
            'status' => ($projectsPublished > 0 && $incompleteProjects === 0) ? 'ok' : 'warn',
            'detail' => $projectsPublished === 0
                ? 'Aucun projet publié'
                : ($incompleteProjects > 0 ? sprintf('%d fiche(s) à compléter', $incompleteProjects) : 'Complets'),
            'href' => $this->urlGenerator->generate('app_admin_editor', ['page' => 'a-la-carte']),
        ];

        // 3. Brouillons en attente
        $hiddenTotal = $projectsDraft + $journeyHidden;
        $draftsCheck = [
            'label' => 'Brouillons en attente',
            'status' => $hiddenTotal === 0 ? 'ok' : 'warn',
            'detail' => $hiddenTotal === 0
                ? 'Aucun brouillon'
                : sprintf('%d élément(s) masqué(s)', $hiddenTotal),
            'href' => $this->urlGenerator->generate('app_admin_editor', ['page' => $projectsDraft > 0 ? 'a-la-carte' : 'le-parcours']),
        ];

        // 4. SEO Google (vérifie longueurs custom > 65 / > 160 car.)
        $seoIssues = 0;
        foreach (($appearance['seo'] ?? []) as $pageSeo) {
            if (!is_array($pageSeo)) {
                continue;
            }
            $t = trim((string) ($pageSeo['title'] ?? ''));
            $d = trim((string) ($pageSeo['description'] ?? ''));
            if (($t !== '' && mb_strlen($t) > 65) || ($d !== '' && mb_strlen($d) > 160)) {
                $seoIssues++;
            }
        }
        $seoCheck = [
            'label' => 'SEO Google (titres & descriptions)',
            'status' => $seoIssues === 0 ? 'ok' : 'warn',
            'detail' => $seoIssues === 0 ? 'Longueurs optimales' : sprintf('%d page(s) trop longue(s)', $seoIssues),
            'href' => $this->urlGenerator->generate('app_admin_appearance') . '#apparence-seo',
        ];

        // 5. Contraste palette
        $contrastOk = true;
        $contrastDetail = 'Preset certifié AA';
        if ($themeKey === 'custom') {
            $pal = is_array($appearance['customPalette'] ?? null) ? $appearance['customPalette'] : [];
            $bg = (string) ($pal['bg'] ?? ThemePaletteService::DEFAULT_CUSTOM_PALETTE['bg']);
            $text = (string) ($pal['text'] ?? ThemePaletteService::DEFAULT_CUSTOM_PALETTE['text']);
            $surface = trim((string) ($pal['surface'] ?? ''));
            $effSurface = ThemePaletteService::isValidHex($surface) ? $surface : '#FFFFFF';
            $ratioBg = $this->paletteService->contrastRatio($text, $bg);
            $ratioSurf = $this->paletteService->contrastRatio($text, $effSurface);
            $minRatio = min($ratioBg, $ratioSurf);
            $contrastOk = $minRatio >= 4.5;
            $contrastDetail = $contrastOk
                ? sprintf('Lisible (%.1f:1)', $minRatio)
                : sprintf('Faible (%.1f:1)', $minRatio);
        }
        $contrastCheck = [
            'label' => 'Contraste palette',
            'status' => $contrastOk ? 'ok' : 'warn',
            'detail' => $contrastDetail,
            'href' => $this->urlGenerator->generate('app_admin_appearance'),
        ];

        // 6. Messages en attente (> 48h)
        $messagesCheck = [
            'label' => 'Messages en attente',
            'status' => $staleUnreadCount === 0 ? 'ok' : 'warn',
            'detail' => $staleUnreadCount > 0
                ? sprintf('%d non lu(s) > 48 h', $staleUnreadCount)
                : ($unreadCount > 0 ? sprintf('%d récent(s)', $unreadCount) : 'À jour'),
            'href' => $this->urlGenerator->generate('app_admin_messages'),
        ];

        // 7. Scan unique de la médiathèque pour total, utilisés et orphelins (imports)
        $allMedia = $this->mediaLibrary->listAll();
        $mediaTotal = count($allMedia);
        $mediaUsed = 0;
        $orphanCount = 0;
        foreach ($allMedia as $item) {
            if ($item['usages'] !== []) {
                $mediaUsed++;
            } elseif ($item['scope'] === 'uploads') {
                $orphanCount++;
            }
        }
        $orphansCheck = [
            'label' => 'Médias orphelins (imports)',
            'status' => $orphanCount === 0 ? 'ok' : 'warn',
            'detail' => $orphanCount === 0 ? 'Aucun fichier inutile' : sprintf('%d fichier(s) non utilisé(s)', $orphanCount),
            'href' => $this->urlGenerator->generate('app_admin_medias', ['filtre' => 'unused']),
        ];

        // 8. Conformité RGPD (conservation max 12 mois)
        $expiredRgpdCount = $this->messageRepository->countOlderThan(new \DateTimeImmutable('-12 months'));
        $rgpdCheck = [
            'label' => 'Conformité RGPD (messages > 12 mois)',
            'status' => $expiredRgpdCount === 0 ? 'ok' : 'warn',
            'detail' => $expiredRgpdCount === 0
                ? 'Aucun message > 12 mois'
                : sprintf('%d message(s) > 12 mois à purger', $expiredRgpdCount),
            'href' => $this->urlGenerator->generate('app_admin_messages'),
        ];

        $healthChecks = [
            $cvCheck,
            $projectsCheck,
            $draftsCheck,
            $seoCheck,
            $contrastCheck,
            $messagesCheck,
            $orphansCheck,
            $rgpdCheck,
        ];
        $healthScore = count(array_filter($healthChecks, static fn (array $c): bool => $c['status'] === 'ok'));
        $healthWarnings = array_values(array_filter($healthChecks, static fn (array $c): bool => $c['status'] !== 'ok'));

        return [
            'cvExists' => $cvExists,
            'cvSizeKb' => $cvSizeKb,
            'cvUpdatedAt' => $cvUpdatedAt,
            'mediaTotal' => $mediaTotal,
            'mediaUsed' => $mediaUsed,
            'healthChecks' => $healthChecks,
            'healthWarnings' => $healthWarnings,
            'healthScore' => $healthScore,
            'healthTotal' => count($healthChecks),
        ];
    }
}
