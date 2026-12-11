<?php

namespace Hgabka\NodeBundle\Validation;

use function count;

use const FILTER_VALIDATE_EMAIL;
use const PREG_SET_ORDER;

trait URLValidator
{
    /**
     * Check if given text is e-mail address.
     *
     * @param mixed $link
     */
    public function isEmailAddress($link): bool
    {
        return false !== filter_var($link, FILTER_VALIDATE_EMAIL);
    }

    /**
     * Check if given text is an internal link.
     */
    public function isInternalLink(?string $link): bool
    {
        preg_match_all("/\[(([a-z_A-Z]+):)?NT([0-9]+)\]/", (string) $link, $matches, PREG_SET_ORDER);

        return count($matches) > 0;
    }

    /**
     * Check if given text is an internal media link.
     */
    public function isInternalMediaLink(?string $link): bool
    {
        preg_match_all("/\[(([a-z_A-Z]+):)?M([0-9]+)\]/", (string) $link, $matches, PREG_SET_ORDER);

        return count($matches) > 0;
    }
}
