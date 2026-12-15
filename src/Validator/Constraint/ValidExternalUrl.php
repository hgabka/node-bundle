<?php

namespace Hgabka\NodeBundle\Validator\Constraint;

use Symfony\Component\Validator\Constraint;

/**
 * An external URL of the improved URL chooser: a valid URL with a top level domain, an in-page anchor (#...) or a phone number link (tel:+36...).
 */
final class ValidExternalUrl extends Constraint
{
}
