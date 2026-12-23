<?php

namespace Hgabka\NodeBundle\Compare;

final readonly class DiffResult
{
    /**
     * @param string $html    the new HTML with the differences marked
     * @param int    $changes the number of the marked places; 0: there is no visible difference
     */
    public function __construct(public string $html, public int $changes)
    {
    }

    public function hasChanges(): bool
    {
        return $this->changes > 0;
    }
}
