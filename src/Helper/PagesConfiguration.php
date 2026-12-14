<?php

namespace Hgabka\NodeBundle\Helper;

use // @noinspection PhpDeprecationInspection
Hgabka\NodeBundle\Entity\HideFromNodeTreeInterface; // @noinspection PhpDeprecationInspection
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\HomePageInterface;
use Hgabka\NodeBundle\Entity\TreeIconInterface;
use Hgabka\SearchBundle\Helper\IndexableInterface;
use Hgabka\UtilsBundle\Helper\ClassLookup;

use function is_callable;
use function is_object;
use function is_string;

class PagesConfiguration
{
    /**
     * @param array<string, array<string, mixed>> $configuration The page configuration by the page class
     */
    public function __construct(private array $configuration)
    {
    }

    public function getName(object|string $refName): mixed
    {
        $class = is_object($refName) ? ClassLookup::getClass($refName) : $refName;
        $position = strrpos($class, '\\');

        return $this->getValue($refName, 'name', false === $position ? $class : substr($class, $position + 1));
    }

    public function getIcon(object|string $refName): mixed
    {
        // an empty string is cached, unlike null, so the page is only created once
        $icon = $this->getValue($refName, 'icon', static function ($page) {
            return $page instanceof TreeIconInterface ? $page->getIcon() : '';
        });

        return '' === $icon ? null : $icon;
    }

    public function isHiddenFromTree(object|string $refName): mixed
    {
        return $this->getValue($refName, 'hidden_from_tree', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return $page instanceof HideFromNodeTreeInterface;
        });
    }

    public function isIndexable(object|string $refName): mixed
    {
        return $this->getValue($refName, 'indexable', static function ($page) {
            // the search bundle is optional
            return false === $page instanceof IndexableInterface || $page->isIndexable(); // @phpstan-ignore class.notFound, class.notFound
        });
    }

    public function getSearchType(object|string $refName): mixed
    {
        return $this->getValue($refName, 'search_type', static function ($page) {
            return is_object($page) ? ClassLookup::getClass($page) : false;
        });
    }

    public function isStructureNode(object|string $refName): mixed
    {
        return $this->getValue($refName, 'structure_node', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return $page instanceof HasNodeInterface && $page->isStructureNode();
        });
    }

    /**
     * @return array<array<string, mixed>>
     */
    public function getPossibleChildTypes(object|string $refName): array
    {
        $types = $this->getValue($refName, 'allowed_children', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return ($page instanceof HasNodeInterface) ? $page->getPossibleChildTypes() : [];
        });

        return array_map(function (array $type) {
            return $type + ['name' => $this->getName($type['class'])]; // add if not set
        }, $types);
    }

    public function isHomePage(object|string $refName): mixed
    {
        return $this->getValue($refName, 'is_homepage', static function ($page) {
            // @noinspection PhpDeprecationInspection
            return $page instanceof HomePageInterface;
        });
    }

    /**
     * @return array<string, mixed>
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
