<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\SortableEntityInterface;
use App\Service\SortableOrderService;
use PHPUnit\Framework\TestCase;

final class SortableOrderServiceTest extends TestCase
{
    private function makeItem(int $id, int $position): SortableEntityInterface
    {
        return new class ($id, $position) implements SortableEntityInterface {
            public function __construct(
                private readonly int $id,
                private int $position,
            ) {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function getPosition(): int
            {
                return $this->position;
            }

            public function setPosition(int $position): object
            {
                $this->position = $position;

                return $this;
            }
        };
    }

    public function testMoveUpAndMoveDownAndBounds(): void
    {
        $service = new SortableOrderService();
        $a = $this->makeItem(1, 1);
        $b = $this->makeItem(2, 2);
        $c = $this->makeItem(3, 3);

        self::assertFalse($service->moveUp([$a, $b, $c], $a));
        self::assertFalse($service->moveDown([$a, $b, $c], $c));

        self::assertTrue($service->moveUp([$a, $b, $c], $b));
        self::assertSame(1, $b->getPosition());
        self::assertSame(2, $a->getPosition());
        self::assertSame(3, $c->getPosition());

        self::assertTrue($service->moveDown([$b, $a, $c], $a));
        self::assertSame(1, $b->getPosition());
        self::assertSame(2, $c->getPosition());
        self::assertSame(3, $a->getPosition());
    }

    public function testReorderReturnsChangedFlagAndKeepsContiguousPositions(): void
    {
        $service = new SortableOrderService();
        $a = $this->makeItem(10, 1);
        $b = $this->makeItem(20, 2);
        $c = $this->makeItem(30, 3);

        // Ordre identique et positions déjà contiguës -> false
        self::assertFalse($service->reorder([$a, $b, $c], [10, 20, 30]));

        // Réorganisation avec ID inconnu et élément omis replacé à la fin -> true
        self::assertTrue($service->reorder([$a, $b, $c], [30, 999, 10]));
        self::assertSame(1, $c->getPosition());
        self::assertSame(2, $a->getPosition());
        self::assertSame(3, $b->getPosition());
    }
}
