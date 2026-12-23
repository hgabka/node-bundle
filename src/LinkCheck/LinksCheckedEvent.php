<?php

namespace Hgabka\NodeBundle\LinkCheck;

/**
 * The hgabka:links:check command looked at the content.
 */
final readonly class LinksCheckedEvent
{
    /**
     * @param list<BrokenLink> $broken   all of them; empty: there is none
     * @param bool             $external whether the other sites were requested in this run too
     */
    public function __construct(public array $broken, public bool $external)
    {
    }
}
