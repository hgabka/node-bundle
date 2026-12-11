<?php

namespace Hgabka\NodeBundle\Validator\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Url;
use Symfony\Component\Validator\Constraints\UrlValidator;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

use function is_string;

final class ValidExternalUrlValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidExternalUrl) {
            throw new UnexpectedTypeException($constraint, ValidExternalUrl::class);
        }

        if (!is_string($value) || '' === $value) {
            return;
        }

        // in-page anchors are fine
        if (str_starts_with($value, '#')) {
            return;
        }

        $urlValidator = new UrlValidator();
        $urlValidator->initialize($this->context);
        $urlValidator->validate($value, new Url(requireTld: true));
    }
}
