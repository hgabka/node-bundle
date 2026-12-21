<?php

namespace Hgabka\NodeBundle\Demo;

use Hgabka\NodeBundle\Entity\HasNodeInterface;

/**
 * A page the demo run is going to make.
 */
final readonly class PlannedPage
{
    /**
     * @param class-string<HasNodeInterface> $class
     * @param array<string,string>           $titles locale => title
     */
    public function __construct(
        public string $class,
        public string $internalName,
        public array $titles,
    ) {
    }
}
