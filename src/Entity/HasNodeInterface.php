<?php

namespace Hgabka\NodeBundle\Entity;

use Hgabka\UtilsBundle\Entity\EntityInterface;

/**
 * HasNodeInterface Interface.
 */
interface HasNodeInterface extends EntityInterface
{
    public function getTitle(): ?string;

    public function setTitle(?string $title): self;

    public function getParent(): ?self;

    public function setParent(?self $hasNode): self;

    public function getDefaultAdminType(): ?string;

    public function getPossibleChildTypes(): array;

    /**
     * When this is true there won't be any save, publish, copy, menu, meta, preview, etc.
     * It's basically not a page. Just a node where other pages can hang under.
     */
    public function isStructureNode(): bool;
}
