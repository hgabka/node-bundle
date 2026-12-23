<?php

namespace Hgabka\NodeBundle\Compare;

use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;

/**
 * Which version is which in a comparison.
 */
final class VersionOrder
{
    /**
     * What was worked on last: the draft or the public version, whichever was changed later. A draft can be left
     * behind while the public version is edited further.
     */
    public static function current(NodeTranslation $translation): ?NodeVersion
    {
        $draft = $translation->getDraftNodeVersion();
        $public = $translation->getPublicNodeVersion();
        if (null === $draft || null === $public) {
            return $draft ?? $public;
        }

        return $public->getUpdated() > $draft->getUpdated() ? $public : $draft;
    }

    /**
     * The older one first, so that "removed" and "added" mean what happened in time.
     *
     * @return array{NodeVersion, NodeVersion}
     */
    public static function chronological(NodeVersion $first, NodeVersion $second): array
    {
        return $first->getUpdated() > $second->getUpdated() ? [$second, $first] : [$first, $second];
    }
}
