<?php

namespace Hgabka\NodeBundle\Validator\Constraint;

use Symfony\Component\Validator\Constraint;

/**
 * An external URL of the improved URL chooser: a valid URL with a top level domain, or an in-page anchor (#...).
 */
final class ValidExternalUrl extends Constraint
{
}
