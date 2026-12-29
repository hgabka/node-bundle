<?php

namespace Hgabka\NodeBundle\Tests\Twig;

use Hgabka\NodeBundle\Helper\CopyTranslation\CopyTranslationProviderInterface;
use Hgabka\NodeBundle\Twig\CopyTranslationExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Twig\Attribute\AsTwigFunction;

#[CoversClass(CopyTranslationExtension::class)]
class CopyTranslationExtensionTest extends TestCase
{
    public function testMergesTheOptionsOfEveryProvider(): void
    {
        $extension = new CopyTranslationExtension([
            $this->provider(['deepl' => 'DeepL', 'claude' => 'Claude']),
            $this->provider(['google' => 'Google', 'deepl' => 'Other DeepL']),
        ]);

        $this->assertSame(['deepl' => 'DeepL', 'claude' => 'Claude', 'google' => 'Google'], $extension->getOptions());
    }

    public function testNoProviderNoOptions(): void
    {
        $this->assertSame([], new CopyTranslationExtension([])->getOptions());
    }

    public function testItIsAvailableInTheTemplatesAsAFunction(): void
    {
        $method = new ReflectionMethod(CopyTranslationExtension::class, 'getOptions');
        $attributes = $method->getAttributes(AsTwigFunction::class);

        $this->assertCount(1, $attributes);
        $this->assertSame('node_copy_translation_options', $attributes[0]->newInstance()->name);
    }

    /**
     * @param array<string, string> $options
     */
    private function provider(array $options): CopyTranslationProviderInterface
    {
        $provider = $this->createStub(CopyTranslationProviderInterface::class);
        $provider->method('getOptions')->willReturn($options);

        return $provider;
    }
}
