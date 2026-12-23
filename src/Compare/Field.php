<?php

namespace Hgabka\NodeBundle\Compare;

/**
 * One stored value of a page version.
 */
final readonly class Field
{
    public function __construct(
        public string $group,
        public string $label,
        /** what decides whether two values are the same */
        public string $value,
        /** what the editor reads */
        public string $display,
    ) {
    }
}
