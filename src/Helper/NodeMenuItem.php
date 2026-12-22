<?php

namespace Hgabka\NodeBundle\Helper;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use InvalidArgumentException;

/**
 * NodeMenuItem.
 */
class NodeMenuItem
{
    private ?EntityManagerInterface $em = null;

    /**
     * @var NodeMenuItem[]
     */
    private ?array $children = null;

    private NodeMenuItem|false|null $parent = null;

    /**
     * @param null|false|NodeMenuItem $parent The parent nodemenuitem
     */
    public function __construct(
        private Node $node,
        private NodeTranslation $nodeTranslation,
        false|self|null $parent,
        private NodeMenu $menu,
    ) {
        // false = look up parent later if required (default); null = top menu item; NodeMenuItem = parent item already fetched
        $this->parent = $parent;

        $this->em = $menu->getEntityManager();
    }

    public function getId(): ?int
    {
        return $this->node->getId();
    }

    public function getNode(): Node
    {
        return $this->node;
    }

    public function getNodeTranslation(): NodeTranslation
    {
        return $this->nodeTranslation;
    }

    public function getTitle(): ?string
    {
        return $this->getNodeTranslation()->getTitle();
    }

    public function getOnline(): bool
    {
        return $this->getNodeTranslation()->isOnline();
    }

    public function getSlugPart(): ?string
    {
        return $this->getNodeTranslation()->getFullSlug();
    }

    public function getSlug(): ?string
    {
        return $this->getUrl();
    }

    public function getUrl(): ?string
    {
        return $this->getNodeTranslation()->getUrl();
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getParent(): ?self
    {
        if (false === $this->parent) {
            // We need to calculate the parent
            $this->parent = $this->menu->getParent($this->node);
        }

        return $this->parent;
    }

    public function setParent(false|self|null $parent = false): void
    {
        $this->parent = $parent;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getParentOfClass(string $class): ?self
    {
        $class = $this->resolveClass($class);
        $parent = $this->getParent();
        if (null === $parent) {
            return null;
        }
        if ($parent->getPage() instanceof $class) {
            return $parent;
        }

        return $parent->getParentOfClass($class);
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return NodeMenuItem[]
     */
    public function getParents(): array
    {
        $parent = $this->getParent();
        $parents = [];
        while (null !== $parent) {
            $parents[] = $parent;
            $parent = $parent->getParent();
        }

        return array_reverse($parents);
    }

    /**
     * @param bool $includeHiddenFromNav Include hiddenFromNav nodes
     *
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return NodeMenuItem[]
     */
    public function getChildren(bool $includeHiddenFromNav = true): array
    {
        if (null === $this->children) {
            $children = $this->menu->getChildren($this->node, true);
            // @var NodeMenuItem $child
            foreach ($children as $child) {
                $child->setParent($this);
            }
            $this->children = $children;
        }

        $children = array_filter($this->children, static function (self $entry) use ($includeHiddenFromNav) {
            if ($entry->getNode()->isHiddenFromNav() && !$includeHiddenFromNav) {
                return false;
            }

            return true;
        });

        return $children;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return NodeMenuItem[]
     */
    public function getChildrenOfClass(string $class): array
    {
        $class = $this->resolveClass($class);
        $result = [];
        $children = $this->getChildren();
        foreach ($children as $child) {
            if ($child->getPage() instanceof $class) {
                $result[] = $child;
            }
        }

        return $result;
    }

    /**
     * Get the first child of class, this is not using the getChildrenOfClass method for performance reasons.
     *
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getChildOfClass(string $class): ?self
    {
        $class = $this->resolveClass($class);
        foreach ($this->getChildren() as $child) {
            if ($child->getPage() instanceof $class) {
                return $child;
            }
        }

        return null;
    }

    public function getPage(): ?HasNodeInterface
    {
        return $this->getNodeTranslation()->getPublicNodeVersion()->getRef($this->em);
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getActive(): bool
    {
        return $this->menu->getActive($this->getSlug());
    }

    /**
     * The entity namespace aliases ("App:Page") are gone from the ORM 3: the class name must be a full one.
     *
     * @throws InvalidArgumentException
     */
    private function resolveClass(string $class): string
    {
        if (str_contains($class, ':')) {
            throw new InvalidArgumentException(sprintf('Entity namespace aliases are not supported any more, use the full class name instead of "%s"', $class));
        }

        return $class;
    }
}
