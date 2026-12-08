<?php

namespace Hgabka\NodeBundle\Helper;

use // @noinspection PhpDeprecationInspection
Hgabka\NodeBundle\Entity\HideFromNodeTreeInterface; // @noinspection PhpDeprecationInspection
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\HomePageInterface;
use Hgabka\SearchBundle\Helper\IndexableInterface;
use Hgabka\UtilsBundle\Helper\ClassLookup;

use function is_callable;
use function is_object;
use function is_string;

class PagesConfiguration
{
    private $configuration;

    public function __construct($configuration)
    {
        $this->configuration = $configuration;
    }

    public function getName($refName): mixed
    {
        return $this->getValue($refName, 'name', substr($refName, strrpos($refName, '\\') + 1));
    }

    public function getIcon($refName): mixed
    {
        return $this->getValue($refName, 'icon');
    }

    public function isHiddenFromTree($refName): mixed
    {
        return $this->getValue($refName, 'hidden_from_tree', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return $page instanceof HideFromNodeTreeInterface;
        });
    }

    public function isIndexable($refName): mixed
    {
        return $this->getValue($refName, 'indexable', static function ($page) {
            // @var IndexableInterface $page
            return false === $page instanceof IndexableInterface || $page->isIndexable();
        });
    }

    public function getSearchType($refName): mixed
    {
        return $this->getValue($refName, 'search_type', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return $page instanceof SearchTypeInterface ? $page->getSearchType() : (is_object($page) ? ClassLookup::getClass($page) : false);
        });
    }

    public function isStructureNode($refName): mixed
    {
        return $this->getValue($refName, 'structure_node', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return $page instanceof HasNodeInterface && $page->isStructureNode();
        });
    }

    public function getPossibleChildTypes($refName): array
    {
        $types = $this->getValue($refName, 'allowed_children', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return ($page instanceof HasNodeInterface) ? $page->getPossibleChildTypes() : [];
        });

        return array_map(function (array $type) {
            return $type + ['name' => $this->getName($type['class'])]; // add if not set
        }, $types);
    }

    public function isHomePage($refName): mixed
    {
        return $this->getValue($refName, 'is_homepage', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return $page instanceof HomePageInterface;
        });
    }

    /**
     * @return mixed[]
     */
    public function getHomepageTypes(): array
    {
        $pageTypes = array_keys($this->configuration);
        $homePageTypes = [];
        foreach ($pageTypes as $pageType) {
            if ($this->isHomePage($pageType)) {
                $homePageTypes[$pageType] = $this->getName($pageType);
            }
        }

        return $homePageTypes;
    }

    private function getValue(mixed $ref, ?string $name, mixed $default = null): mixed
    {
        $refName = is_object($ref) ? ClassLookup::getClass($ref) : $ref;

        if (isset($this->configuration[$refName][$name])) {
            return $this->configuration[$refName][$name];
        }

        if (false === is_callable($default)) {
            return $default;
        }

        $page = is_string($ref) && class_exists($refName) ? new $refName() : $ref;

        $result = $default($page);
        unset($page);
        $this->configuration[$refName][$name] = $result;

        return $result;
    }
}
