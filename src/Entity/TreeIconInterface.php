<?php

namespace Hgabka\NodeBundle\Entity;

/**
 * Implement this interface on a page to choose its icon in the page tree of the admin.
 */
interface TreeIconInterface
{
    /**
     * The css classes of the icon, e.g. "fa fa-home".
     */
    public function getIcon(): string;
}
