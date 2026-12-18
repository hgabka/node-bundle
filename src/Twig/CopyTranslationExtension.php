<?php

namespace Hgabka\NodeBundle\Twig;

use Hgabka\NodeBundle\Helper\CopyTranslation\CopyTranslationProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;

/**
 * The ways of translating a page while copying it from another language, for the admin templates.
 */
final readonly class CopyTranslationExtension
{
    /**
     * @param iterable<CopyTranslationProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator('hgabka_node.copy_translation_provider')]
        private iterable $providers,
    ) {
    }

    /**
     * @return array<string, string> the label of the option by its key
     */
    #[AsTwigFunction('node_copy_translation_options')]
    public function getOptions(): array
    {
        $options = [];
        foreach ($this->providers as $provider) {
            $options += $provider->getOptions();
        }

        return $options;
    }
}
