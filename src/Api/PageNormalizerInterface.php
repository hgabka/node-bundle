<?php

namespace Hgabka\NodeBundle\Api;

use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;

/**
 * Adds the page type specific fields to the "page" key of the headless API response.
 *
 * Implementations are picked up by autoconfiguration (tag "hgabka_node.page_normalizer").
 * The first normalizer that supports the page wins; without one the page-specific data is empty.
 */
interface PageNormalizerInterface
{
    public function supports(HasNodeInterface $page): bool;

    /**
     * @return array<string, mixed>
     */
    public function normalize(HasNodeInterface $page, NodeTranslation $nodeTranslation, string $locale): array;
}
