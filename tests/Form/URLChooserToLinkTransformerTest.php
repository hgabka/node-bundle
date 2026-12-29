<?php

namespace Hgabka\NodeBundle\Tests\Form;

use Hgabka\NodeBundle\Form\DataTransformer\URLChooserToLinkTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class URLChooserToLinkTransformerTest extends TestCase
{
    public static function values(): array
    {
        return [
            'internal page' => ['[NT12]', 'internal'],
            'internal page with locale' => ['[hu:NT12]', 'internal'],
            'internal media' => ['[M5]', 'internal'],
            'e-mail' => ['someone@example.com', 'email'],
            'external' => ['https://example.com', 'external'],
            'phone link stays external in the classic mode' => ['tel:+36702781506', 'external'],
        ];
    }

    #[DataProvider('values')]
    public function testClassicModeKeepsTheValueAndGuessesTheType(string $value, string $type): void
    {
        $this->assertSame(['link_type' => $type, 'link_url' => $value], new URLChooserToLinkTransformer()->transform($value));
    }

    public function testClassicModeTakesTheLinkUrlBack(): void
    {
        $transformer = new URLChooserToLinkTransformer();

        $this->assertSame('/x', $transformer->reverseTransform(['link_type' => 'external', 'link_url' => '/x']));
        $this->assertNull($transformer->reverseTransform(null));
        $this->assertNull($transformer->reverseTransform([]));
    }

    public function testImprovedModeStartsAsAnEmptyInternalLink(): void
    {
        $this->assertSame(
            ['link_type' => 'internal', 'link_url' => null],
            new URLChooserToLinkTransformer(true)->transform(null),
        );
    }

    public static function improvedValues(): array
    {
        return [
            'internal' => ['[NT12]', ['choice_internal' => ['input' => '[NT12]'], 'link_type' => 'internal', 'link_url' => '[NT12]']],
            'external' => ['https://example.com', ['choice_external' => 'https://example.com', 'link_type' => 'external', 'link_url' => 'https://example.com']],
            'e-mail' => ['a@b.hu', ['choice_email' => 'a@b.hu', 'link_type' => 'email', 'link_url' => 'a@b.hu']],
            'phone' => ['tel:+36702781506', ['choice_phone' => '+36702781506', 'link_type' => 'phone', 'link_url' => 'tel:+36702781506']],
        ];
    }

    #[DataProvider('improvedValues')]
    public function testImprovedModeFillsTheInputOfTheDetectedType(string $value, array $expected): void
    {
        $this->assertSame($expected, new URLChooserToLinkTransformer(true)->transform($value));
    }

    public function testImprovedModeTakesTheValueFromTheInputOfTheChosenType(): void
    {
        $transformer = new URLChooserToLinkTransformer(true);
        $all = ['link_url' => '[NT1]', 'choice_external' => 'https://example.com', 'choice_email' => 'a@b.hu'];

        $this->assertSame('[NT1]', $transformer->reverseTransform($all + ['link_type' => 'internal']));
        $this->assertSame('https://example.com', $transformer->reverseTransform($all + ['link_type' => 'external']));
        $this->assertSame('a@b.hu', $transformer->reverseTransform($all + ['link_type' => 'email']));
    }

    public function testImprovedModeFallsBackToTheLinkUrlForAnUnknownType(): void
    {
        $this->assertSame('[NT1]', new URLChooserToLinkTransformer(true)->reverseTransform(['link_type' => 'other', 'link_url' => '[NT1]']));
    }

    public function testImprovedModeToleratesMissingInputs(): void
    {
        $this->assertNull(new URLChooserToLinkTransformer(true)->reverseTransform(['link_type' => 'external']));
    }
}
