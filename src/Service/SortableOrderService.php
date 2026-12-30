<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SortableEntityInterface;

/**
 * Centralise le déplacement (haut/bas) et la réorganisation contiguë (1..N)
 * des entités triables (Projets, Le parcours).
 */
final class SortableOrderService
{
    /**
     * @param list<SortableEntityInterface> $entities
     */
    public function moveUp(array $entities, SortableEntityInterface $target): bool
    {
        return $this->move($entities, $target, 'up');
    }

    /**
     * @param list<SortableEntityInterface> $entities
     */
    public function moveDown(array $entities, SortableEntityInterface $target): bool
    {
        return $this->move($entities, $target, 'down');
    }

    /**
     * @param list<SortableEntityInterface> $entities
     */
    public function move(array $entities, SortableEntityInterface $target, string $direction): bool
    {
        $items = array_values($entities);
        $targetId = $target->getId();
        $index = null;

        foreach ($items as $i => $item) {
            if ($item === $target || ($targetId !== null && $item->getId() === $targetId)) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            return false;
        }

        $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if (!isset($items[$swapIndex])) {
            return false;
        }

        $tmp = $items[$index];
        $items[$index] = $items[$swapIndex];
        $items[$swapIndex] = $tmp;

        foreach ($items as $pos => $item) {
            $item->setPosition($pos + 1);
        }

        return true;
    }

    /**
     * @param list<SortableEntityInterface> $entities
     * @param list<mixed>                   $orderedIds
     */
    public function reorder(array $entities, array $orderedIds): bool
    {
        $originalIds = [];
        $byId = [];
        foreach ($entities as $item) {
            $id = $item->getId();
            if ($id === null) {
                continue;
            }
            $originalIds[] = $id;
            $byId[$id] = $item;
        }

        if ($byId === []) {
            return false;
        }

        $ordered = [];
        foreach ($orderedIds as $rawId) {
            $id = (int) $rawId;
            if (isset($byId[$id])) {
                $ordered[$id] = $byId[$id];
                unset($byId[$id]);
            }
        }
        foreach ($byId as $id => $remaining) {
            $ordered[$id] = $remaining;
        }

        $newIds = array_keys($ordered);
        $changed = $newIds !== $originalIds;

        $pos = 1;
        foreach ($ordered as $item) {
            if ($item->getPosition() !== $pos) {
                $changed = true;
            }
            $item->setPosition($pos++);
        }

        return $changed;
    }
}
