<?php

namespace Hgabka\NodeBundle\Demo;

use Hgabka\NodeBundle\Entity\Node;

/**
 * What a demo run is going to make: the pages with their names, under the parent. The random numbers are the
 * ones of the run (the same seed gives the same plan and the same content).
 */
final readonly class DemoPlan
{
    /**
     * @param list<PlannedPage> $pages
     */
    public function __construct(
        public DemoOptions $options,
        public Node $parent,
        public array $pages,
        public Lorem $lorem,
    ) {
    }
}
