<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\ProjectCategory;
use App\Enum\ProjectTemplate;
use PHPUnit\Framework\TestCase;

final class ProjectEnumsTest extends TestCase
{
    public function testProjectCategoryLabelsAndBadgeClasses(): void
    {
        self::assertSame('Projet universitaire', ProjectCategory::Universitaire->label());
        self::assertSame('Projets universitaires', ProjectCategory::Universitaire->filterLabel());
        self::assertSame('badge--universitaire', ProjectCategory::Universitaire->badgeClass());

        self::assertSame('Projet en entreprise', ProjectCategory::Entreprise->label());
        self::assertSame('Projets en entreprise', ProjectCategory::Entreprise->filterLabel());
        self::assertSame('badge--entreprise', ProjectCategory::Entreprise->badgeClass());

        self::assertSame('Projet personnel', ProjectCategory::Personnel->label());
        self::assertSame('Projets personnels', ProjectCategory::Personnel->filterLabel());
        self::assertSame('badge--personnel', ProjectCategory::Personnel->badgeClass());
    }

    public function testProjectTemplateTwigPaths(): void
    {
        self::assertSame('project/show_book.html.twig', ProjectTemplate::Book->twigTemplate());
        self::assertSame('project/show_editorial.html.twig', ProjectTemplate::Editorial->twigTemplate());
        self::assertSame('project/show_audiovisual.html.twig', ProjectTemplate::Audiovisual->twigTemplate());
        self::assertSame('project/show_web.html.twig', ProjectTemplate::Web->twigTemplate());
        self::assertSame('project/show_bento.html.twig', ProjectTemplate::Bento->twigTemplate());
        self::assertSame('project/show_social.html.twig', ProjectTemplate::Social->twigTemplate());
        self::assertSame('project/show_magazine.html.twig', ProjectTemplate::Magazine->twigTemplate());
        self::assertSame('project/show_custom.html.twig', ProjectTemplate::Custom->twigTemplate());
        self::assertCount(8, ProjectTemplate::cases());
        foreach (ProjectTemplate::cases() as $tpl) {
            self::assertNotEmpty($tpl->label());
            self::assertNotEmpty($tpl->description());
        }
    }
}
