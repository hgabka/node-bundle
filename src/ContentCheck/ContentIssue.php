<?php

namespace Hgabka\NodeBundle\ContentCheck;

/**
 * Something missing from a page; the type is a translation key too.
 */
final readonly class ContentIssue
{
    public const string META_DESCRIPTION = 'meta_description';
    public const string IMAGE_ALT = 'image_alt';
    public const string TRANSLATION = 'translation';

    /**
     * @param string $detail the file or the language it is about
     */
    public function __construct(
        public string $type,
        public string $detail = '',
    ) {
    }
}
