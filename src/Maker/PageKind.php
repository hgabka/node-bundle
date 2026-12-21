<?php

namespace Hgabka\NodeBundle\Maker;

/**
 * The kinds of page the maker can make.
 */
enum PageKind: string
{
    /** a page with pageparts (editable regions) and, if you like, fields of its own */
    case Content = 'content';

    /** a page with fields of its own and a template that shows them, no pageparts */
    case Simple = 'simple';

    /** a page that only holds others in the tree (no content, no URL of its own to show) */
    case Folder = 'folder';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $kind): string => $kind->value, self::cases());
    }

    public function hasPageParts(): bool
    {
        return self::Content === $this;
    }

    public function hasFields(): bool
    {
        return self::Folder !== $this;
    }

    public function hasView(): bool
    {
        return self::Folder !== $this;
    }

    public function parentClass(): string
    {
        return self::Folder === $this ? 'Hgabka\NodeBundle\Entity\AbstractFolderPage' : 'Hgabka\NodeBundle\Entity\AbstractPage';
    }
}
