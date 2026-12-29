<?php

namespace Hgabka\NodeBundle\Tests\Validator;

use Hgabka\NodeBundle\Validator\Constraint\ValidExternalUrl;
use Hgabka\NodeBundle\Validator\Constraint\ValidExternalUrlValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Url;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @coversNothing
 */
class ValidExternalUrlValidatorTest extends ConstraintValidatorTestCase
{
    public static function validValues(): array
    {
        return [
            'https' => ['https://example.com'],
            'with path and query' => ['https://example.com/a/b?c=d#e'],
            'http' => ['http://www.example.org'],
            'in-page anchor' => ['#contact'],
            'phone number' => ['tel:+36702781506'],
            'phone number with separators' => ['tel:+36 (70) 278-1506'],
            'local phone number' => ['tel:0612345678'],
            'empty' => [''],
            'null' => [null],
            'not a string' => [42],
        ];
    }

    #[DataProvider('validValues')]
    public function testValidValuesPass(mixed $value): void
    {
        $this->validator->validate($value, new ValidExternalUrl());

        $this->assertNoViolation();
    }

    public static function invalidValues(): array
    {
        return [
            'no scheme' => ['example.com'],
            'plain text' => ['not a url'],
            'e-mail address' => ['someone@example.com'],
            'phone link without a number' => ['tel:abc'],
            'phone link with a letter' => ['tel:+3670abc'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValuesAreReported(string $value): void
    {
        $this->validator->validate($value, new ValidExternalUrl());

        $this->buildViolation('This value is not a valid URL.')
            ->setParameter('{{ value }}', '"' . $value . '"')
            ->setCode(Url::INVALID_URL_ERROR)
            ->assertRaised();
    }

    public function testAUrlWithoutATopLevelDomainIsReported(): void
    {
        $this->validator->validate('http://localhost', new ValidExternalUrl());

        $this->buildViolation('This URL is missing a top-level domain.')
            ->setParameter('{{ value }}', '"http://localhost"')
            ->setCode(Url::MISSING_TLD_ERROR)
            ->assertRaised();
    }

    public function testAForeignConstraintIsRejected(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate('https://example.com', new NotBlank());
    }

    protected function createValidator(): ValidExternalUrlValidator
    {
        return new ValidExternalUrlValidator();
    }
}
