<?php

namespace Hgabka\NodeBundle\Twig;

use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class PagesConfigurationTwigExtension extends AbstractExtension
{
    public function __construct(private PagesConfiguration $pagesConfiguration)
    {
    }

    /**
     * Returns a list of functions to add to the existing list.
     *
     * @return array<string, TwigFunction> An array of functions
     */
    public function getFunctions(): array
    {
        return [
            'get_possible_child_types' => new TwigFunction(
                'get_possible_child_types',
                $this->getPossibleChildTypes(...),
            ),
            'get_homepage_types' => new TwigFunction(
                'get_homepage_types',
                $this->getHomepageTypes(...),
            ),
        ];
    }

    /**
     * @return array<array<string, mixed>>
     */
    public function getPossibleChildTypes(HasNodeInterface|string $reference): array
    {
        return $this->pagesConfiguration->getPossibleChildTypes($reference);
    }

    /**
     * @return array<string, mixed>
     */
    public function getHomepageTypes(): array
    {
        return $this->pagesConfiguration->getHomepageTypes();
    }
}
