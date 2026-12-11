<?php

namespace Hgabka\NodeBundle\Entity;

use Doctrine\Common\Collections\Collection;
use RecursiveIterator;

/**
 * @implements RecursiveIterator<null|int|string, false|Node>
 */
class NodeIterator implements RecursiveIterator
{
    /**
     * @param Collection<int, Node> $_data
     */
    public function __construct(private readonly Collection $_data)
    {
    }

    public function hasChildren(): bool
    {
        $current = $this->_data->current();

        return $current instanceof Node && !$current->getChildren()->isEmpty();
    }

    /**
     * @return null|RecursiveIterator<null|int|string, false|Node>
     */
    public function getChildren(): ?RecursiveIterator
    {
        $current = $this->_data->current();

        return $current instanceof Node ? new self($current->getChildren()) : null;
    }

    public function current(): mixed
    {
        return $this->_data->current();
    }

    public function next(): void
    {
        $this->_data->next();
    }

    public function key(): mixed
    {
        return $this->_data->key();
    }

    public function valid(): bool
    {
        return $this->_data->current() instanceof Node;
    }

    public function rewind(): void
    {
        $this->_data->first();
    }
}
