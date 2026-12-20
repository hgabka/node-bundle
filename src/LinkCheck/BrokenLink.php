<?php

namespace Hgabka\NodeBundle\LinkCheck;

use Hgabka\MediaBundle\Usage\MediaUsage;

final readonly class BrokenLink
{
    public function __construct(
        public MediaUsage $place,
        public string $link,
        public LinkProblem $problem,
    ) {
    }
}
