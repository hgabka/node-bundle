<?php

namespace Hgabka\NodeBundle\Demo;

/**
 * What a demo run (or a clean) did, in numbers.
 */
final class DemoReport
{
    /** @var array<string, int> label => number */
    private array $counts = [];

    public function add(string $label, int $number = 1): void
    {
        $this->counts[$label] = ($this->counts[$label] ?? 0) + $number;
    }

    public function get(string $label): int
    {
        return $this->counts[$label] ?? 0;
    }

    /**
     * @return array<string, int>
     */
    public function all(): array
    {
        return $this->counts;
    }
}
