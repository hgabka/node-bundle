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
    /**
     * @throws UnexpectedTypeException
     */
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

        // a phone number link: tel:+36702781506 (digits with an optional leading +, spaces, dots, hyphens, brackets)
        if (1 === preg_match('/^tel:\+?[0-9][0-9\s().\-]{2,}$/', $value)) {
            return;
        }

        $urlValidator = new UrlValidator();
        $urlValidator->initialize($this->context);
        $urlValidator->validate($value, new Url(requireTld: true));
    }
}
