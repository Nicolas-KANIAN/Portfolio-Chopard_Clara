<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Project;
use App\Enum\ProjectCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Project>
 */
final class ProjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    /**
     * @return list<Project>
     */
    public function findPublished(?ProjectCategory $category = null): array
    {
        $qb = $this->createQueryBuilder('p')
            ->where('p.published = :pub')
            ->setParameter('pub', true)
            ->orderBy('p.position', 'ASC');

        if ($category !== null) {
            $qb->andWhere('p.category = :cat')
               ->setParameter('cat', $category);
        }

        return $qb->getQuery()->getResult();
    }

    public function findOnePublishedBySlug(string $slug): ?Project
    {
        return $this->createQueryBuilder('p')
            ->where('p.slug = :slug')
            ->andWhere('p.published = :pub')
            ->setParameter('slug', $slug)
            ->setParameter('pub', true)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Project>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.position', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<array{id: int|null, title: string}>
     */
    public function findQuickList(): array
    {
        return $this->createQueryBuilder('p')
            ->select('p.id, p.title')
            ->orderBy('p.position', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }

    public function findNextPosition(): int
    {
        $max = $this->createQueryBuilder('p')
            ->select('MAX(p.position)')
            ->getQuery()
            ->getSingleScalarResult();

        return ((int) $max) + 1;
    }

    /**
     * Calcule en mémoire les filtres disponibles depuis une liste déjà chargée (zéro requête SQL supplémentaire).
     *
     * @param list<Project> $projects
     *
     * @return list<array{key: string, label: string}>
     */
    public function extractAvailableCategories(array $projects): array
    {
        $present = [];
        foreach ($projects as $project) {
            $present[$project->getCategory()->value] = true;
        }

        $available = [];
        foreach (ProjectCategory::cases() as $category) {
            if (isset($present[$category->value])) {
                $available[] = [
                    'key' => $category->value,
                    'label' => $category->filterLabel(),
                ];
            }
        }

        return $available;
    }
}
