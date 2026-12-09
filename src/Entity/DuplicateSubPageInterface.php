<?php

namespace Hgabka\NodeBundle\Entity;

/**
 * A page implementing this interface can opt out of being cloned when its parent is duplicated with its children.
 */
interface DuplicateSubPageInterface
{
    public function skipClone(): bool;
}
