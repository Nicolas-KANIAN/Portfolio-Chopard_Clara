<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\JourneyEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<JourneyEntry>
 */
final class JourneyEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JourneyEntry::class);
    }

    /**
     * @return list<JourneyEntry>
     */
    public function findPublishedBySection(string $section): array
    {
        return $this->createQueryBuilder('j')
            ->where('j.section = :section')
            ->andWhere('j.isPublished = :pub')
            ->setParameter('section', $section)
            ->setParameter('pub', true)
            ->orderBy('j.position', 'ASC')
            ->addOrderBy('j.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<JourneyEntry>
     */
    public function findAllBySection(string $section): array
    {
        return $this->createQueryBuilder('j')
            ->where('j.section = :section')
            ->setParameter('section', $section)
            ->orderBy('j.position', 'ASC')
            ->addOrderBy('j.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<JourneyEntry>
     */
    public function findAllPublishedOrdered(): array
    {
        return $this->createQueryBuilder('j')
            ->where('j.isPublished = :pub')
            ->setParameter('pub', true)
            ->orderBy('j.position', 'ASC')
            ->addOrderBy('j.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<array{id: int|null, title: string}>
     */
    public function findQuickList(): array
    {
        return $this->createQueryBuilder('j')
            ->select('j.id, j.title')
            ->orderBy('j.position', 'ASC')
            ->addOrderBy('j.id', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }

    public function findNextPosition(string $section): int
    {
        $max = $this->createQueryBuilder('j')
            ->select('MAX(j.position)')
            ->where('j.section = :section')
            ->setParameter('section', $section)
            ->getQuery()
            ->getSingleScalarResult();

        return ((int) $max) + 1;
    }

    public function countPublished(): int
    {
        return (int) $this->createQueryBuilder('j')
            ->select('COUNT(j.id)')
            ->where('j.isPublished = :pub')
            ->setParameter('pub', true)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('j')
            ->select('COUNT(j.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
