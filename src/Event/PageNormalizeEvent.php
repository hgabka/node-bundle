<?php

namespace Hgabka\NodeBundle\Event;

use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after the headless API response of a page was built; lets the project adjust it.
 */
class PageNormalizeEvent extends Event
{
    public const string NAME = 'hgabka_node.api.normalize_page';

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private readonly HasNodeInterface $page,
        private readonly NodeTranslation $nodeTranslation,
        private readonly string $locale,
        private array $data,
    ) {
    }

    public function getPage(): HasNodeInterface
    {
        return $this->page;
    }

    public function getNodeTranslation(): NodeTranslation
    {
        return $this->nodeTranslation;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function setData(array $data): self
    {
        $this->data = $data;

        return $this;
    }
}
