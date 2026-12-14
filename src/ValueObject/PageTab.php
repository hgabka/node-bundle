<?php

namespace Hgabka\NodeBundle\ValueObject;

/**
 * An extra tab of the node edit screen, see PageTabInterface.
 */
final readonly class PageTab
{
    /**
     * @param string       $internalName  the name of the sub form, unique on the edit screen
     * @param string       $title         the title of the tab, a translation key or a text
     * @param class-string $formTypeClass the form type, its data is the page
     * @param null|int     $position      the index of the tab (0 is the first one), null puts it at the end
     */
    public function __construct(
        public string $internalName,
        public string $title,
        public string $formTypeClass,
        public ?int $position = null,
    ) {
    }
}
