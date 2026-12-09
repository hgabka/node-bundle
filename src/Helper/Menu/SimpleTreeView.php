<?php

namespace Hgabka\NodeBundle\Helper\Menu;

use function array_key_exists;

/**
 * Class SimpleTreeView.
 */
class SimpleTreeView
{
    private array $items = [];

    /**
     * Add an item to the tree array; an item without a parent (null or 0) is a root item.
     */
    public function addItem(?int $parentId, array|object $data): void
    {
        if (empty($parentId)) {
            $this->items[0][] = $data;
        } else {
            $this->items[$parentId][] = $data;
        }
    }

    /**
     * Get the top tree items.
     */
    public function getRootItems(): array
    {
        return $this->getChildren(0);
    }

    /**
     * Get the child items for a tree item.
     */
    public function getChildren(int $parentId): array
    {
        if (array_key_exists($parentId, $this->items)) {
            return $this->items[$parentId];
        }

        return [];
    }
}
