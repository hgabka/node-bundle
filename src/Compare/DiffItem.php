<?php

namespace Hgabka\NodeBundle\Compare;

use Dom\Node;

/**
 * A child of a compared element: a block element, or a run of text and inline elements.
 *
 * @internal
 */
final readonly class DiffItem
{
    /**
     * @param list<Node>   $nodes     one element for a block
     * @param string       $signature items with the same signature look the same
     * @param list<string> $words
     */
    public function __construct(
        public bool $block,
        public array $nodes,
        public string $signature,
        public array $words,
    ) {
    }
}
