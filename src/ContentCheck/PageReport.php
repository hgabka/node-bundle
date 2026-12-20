<?php

namespace Hgabka\NodeBundle\ContentCheck;

final readonly class PageReport
{
    /**
     * @param list<ContentIssue> $issues
     */
    public function __construct(
        public string $title,
        public string $locale,
        public string $url,
        public array $issues,
    ) {
    }
}
