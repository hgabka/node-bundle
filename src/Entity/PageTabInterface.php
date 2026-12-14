<?php

namespace Hgabka\NodeBundle\Entity;

use Hgabka\NodeBundle\ValueObject\PageTab;

/**
 * Implement this interface on a page to give it its own tabs on the node edit screen.
 */
interface PageTabInterface
{
    /**
     * @return iterable<PageTab>
     */
    public function getTabs(): iterable;
}
