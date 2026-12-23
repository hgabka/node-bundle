<?php

namespace Hgabka\NodeBundle\Compare;

/**
 * A stored value which is different in the two versions. The empty string is a missing value.
 */
final readonly class FieldChange
{
    public function __construct(
        public string $group,
        public string $label,
        public string $old,
        public string $new,
    ) {
    }
}
