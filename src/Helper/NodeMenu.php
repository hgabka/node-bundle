<?php

namespace Hgabka\NodeBundle\Helper;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Repository\NodeRepository;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function array_key_exists;
use function count;
use function is_array;

class NodeMenu
{
    private ?string $locale = null;

    private ?Node $currentNode = null;

    private ?string $permission = PermissionMap::PERMISSION_VIEW;

    private ?bool $includeOffline = false;

    private ?bool $includeHiddenFromNav = false;

    /**
     * @var NodeMenuItem[]
     */
    private ?array $topNodeMenuItems = null;

    /**
     * @var NodeMenuItem[]
     */
    private ?array $breadCrumb = null;

    /**
     * @var Node[]
     */
    private array $allNodes = [];

    /** @var array<int, list<Node>> */
    private array $childNodes = [];

    /** @var array<string, list<Node>> */
    private array $nodesByInternalName = [];

    private bool $initialized = false;

    private ?NodeMenuItem $rootNodeMenuItem = null;

    /**
     * @param EntityManagerInterface $em           The entity manager
     * @param TokenStorageInterface  $tokenStorage The security token storage
     * @param AclHelper              $aclHelper    The ACL helper pages
     */
    public function __construct(
        private EntityManagerInterface $em,
        private TokenStorageInterface $tokenStorage,
        private AclHelper $aclHelper,
    ) {
    }

    public function setLocale(?string $locale): void
    {
        $this->locale = $locale;
    }

    public function setCurrentNode(?Node $currentNode = null): void
    {
        $this->currentNode = $currentNode;
    }

    public function setPermission(?string $permission): void
    {
        if ($this->permission !== $permission) {
            // For now reset initialized flag when cached data has to be reset ...
            $this->initialized = false;
        }
        $this->permission = $permission;
    }

    public function setIncludeOffline(?bool $includeOffline): void
    {
        $this->includeOffline = $includeOffline;
    }

    public function setIncludeHiddenFromNav(?bool $includeHiddenFromNav): void
    {
        if ($this->includeHiddenFromNav !== $includeHiddenFromNav) {
            // For now reset initialized flag when cached data has to be reset ...
            $this->initialized = false;
        }
        $this->includeHiddenFromNav = $includeHiddenFromNav;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return null|NodeMenuItem[]
     */
    public function getTopNodes(): ?array
    {
        $this->init();
        if (!is_array($this->topNodeMenuItems)) {
            $this->topNodeMenuItems = [];

            // To be backwards compatible we need to create the top node MenuItems
            if (array_key_exists(0, $this->childNodes)) {
                $topNodeMenuItems = $this->getTopNodeMenuItems();

                $includeHiddenFromNav = $this->includeHiddenFromNav;
                $this->topNodeMenuItems = array_filter(
                    $topNodeMenuItems,
                    static function (NodeMenuItem $entry) use ($includeHiddenFromNav) {
                        if ($entry->getNode()->isHiddenFromNav(
                        ) && !$includeHiddenFromNav
                        ) {
                            return false;
                        }

                        return true;
                    },
                );
            }
        }

        return $this->topNodeMenuItems;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return null|NodeMenuItem[]
     */
    public function getBreadCrumb(): ?array
    {
        $this->init();
        if (!is_array($this->breadCrumb)) {
            $this->breadCrumb = [];

            // @var NodeRepository $repo
            $repo = $this->em->getRepository(Node::class);

            // Generate breadcrumb MenuItems - fetch *all* languages so you can link translations if needed
            $parentNodes = $repo->getAllParents($this->currentNode);
            $parentNodeMenuItem = null;
            // @var Node $parentNode
            foreach ($parentNodes as $parentNode) {
                $nodeTranslation = $parentNode->getNodeTranslation(
                    $this->locale,
                    $this->includeOffline,
                );
                if (null !== $nodeTranslation) {
                    $nodeMenuItem = new NodeMenuItem(
                        $parentNode,
                        $nodeTranslation,
                        $parentNodeMenuItem,
                        $this,
                    );
                    $this->breadCrumb[] = $nodeMenuItem;
                    $parentNodeMenuItem = $nodeMenuItem;
                }
            }
        }

        return $this->breadCrumb;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getCurrent(): ?NodeMenuItem
    {
        $this->init();
        $breadCrumb = $this->getBreadCrumb();
        if (count($breadCrumb) > 0) {
            return $breadCrumb[count($breadCrumb) - 1];
        }

        return null;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getActiveForDepth(int $depth): ?NodeMenuItem
    {
        $breadCrumb = $this->getBreadCrumb();
        if (count($breadCrumb) >= $depth) {
            return $breadCrumb[$depth - 1];
        }

        return null;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return NodeMenuItem[]
     */
    public function getChildren(Node $node, bool $includeHiddenFromNav = true): array
    {
        $this->init();
        $children = [];

        if (array_key_exists($node->getId(), $this->childNodes)) {
            $nodes = $this->childNodes[$node->getId()];
            // @var Node $childNode
            foreach ($nodes as $childNode) {
                $nodeTranslation = $childNode->getNodeTranslation(
                    $this->locale,
                    $this->includeOffline,
                );
                if (null !== $nodeTranslation) {
                    $children[] = new NodeMenuItem(
                        $childNode,
                        $nodeTranslation,
                        false,
                        $this,
                    );
                }
            }

            $children = array_filter(
                $children,
                static function (NodeMenuItem $entry) use ($includeHiddenFromNav) {
                    if ($entry->getNode()->isHiddenFromNav(
                    ) && !$includeHiddenFromNav
                    ) {
                        return false;
                    }

                    return true;
                },
            );
        }

        return $children;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return array|NodeMenuItem[]
     */
    public function getSiblings(Node $node, bool $includeHiddenFromNav = true): array
    {
        $this->init();
        $siblings = [];

        if (null !== $parent = $this->getParent($node)) {
            $siblings = $this->getChildren($parent->getNode(), $includeHiddenFromNav);

            foreach ($siblings as $index => $child) {
                if ($child->getNode() === $node) {
                    unset($siblings[$index]);
                }
            }
        }

        return array_values($siblings);
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getPreviousSibling(Node $node, bool $includeHiddenFromNav = true): NodeMenuItem|false
    {
        $this->init();

        if (null !== $parent = $this->getParent($node)) {
            $siblings = $this->getChildren($parent->getNode(), $includeHiddenFromNav);

            foreach ($siblings as $index => $child) {
                if ($child->getNode() === $node && ($index - 1 >= 0)) {
                    return $siblings[$index - 1];
                }
            }
        }

        return false;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return bool|NodeMenuItem
     */
    public function getNextSibling(Node $node, bool $includeHiddenFromNav = true)
    {
        $this->init();

        if (null !== $parent = $this->getParent($node)) {
            $siblings = $this->getChildren($parent->getNode(), $includeHiddenFromNav);

            foreach ($siblings as $index => $child) {
                if ($child->getNode() === $node && (($index + 1) < count(
                    $siblings,
                ))
                ) {
                    return $siblings[$index + 1];
                }
            }
        }

        return false;
    }

    /**
     * The menu item of the parent of the given node, null when the node is a top one (or the parent has no
     * translation in the current locale).
     *
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getParent(Node $node): ?NodeMenuItem
    {
        $this->init();
        $parentNode = $node->getParent();
        if (null === $parentNode || !array_key_exists($parentNode->getId(), $this->allNodes)) {
            return null;
        }

        $nodeTranslation = $parentNode->getNodeTranslation($this->locale, $this->includeOffline);

        return null === $nodeTranslation ? null : new NodeMenuItem($parentNode, $nodeTranslation, false, $this);
    }

    /**
     * @throws NonUniqueResultException
     */
    public function getNodeBySlug(NodeTranslation $parentNode, string $slug): ?NodeTranslation
    {
        return $this->em->getRepository(NodeTranslation::class)
            ->getNodeTranslationForSlug($slug, $parentNode);
    }

    /**
     *                                                                    internal
     *                                                                    name
     *                                                                    parent
     *
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getNodeByInternalName(
        string $internalName,
        HasNodeInterface|NodeMenuItem|NodeTranslation|null $parent = null,
        ?bool $includeOffline = null,
    ): ?NodeMenuItem {
        $this->init();
        $resultNode = null;

        if (null === $includeOffline) {
            $includeOffline = $this->includeOffline;
        }

        if (array_key_exists($internalName, $this->nodesByInternalName)) {
            $nodes = $this->nodesByInternalName[$internalName];
            $nodes = array_filter(
                $nodes,
                static function (Node $entry) use ($includeOffline) {
                    if ($entry->isDeleted() && !$includeOffline) {
                        return false;
                    }

                    return true;
                },
            );

            if (null !== $parent) {
                if ($parent instanceof NodeTranslation) {
                    $parentNode = $parent->getNode();
                } elseif ($parent instanceof NodeMenuItem) {
                    $parentNode = $parent->getNode();
                } elseif ($parent instanceof HasNodeInterface) {
                    $repo = $this->em->getRepository(
                        Node::class,
                    );
                    $parentNode = $repo->getNodeFor($parent);
                }

                // Look for a node with the same parent id
                /** @var Node $node */
                foreach ($nodes as $node) {
                    if ($node->getParent()->getId() === $parentNode->getId()) {
                        $resultNode = $node;

                        break;
                    }
                }

                // Look for a node that has an ancestor with the same parent id
                if (null === $resultNode) {
                    // @var Node $n
                    foreach ($nodes as $node) {
                        $tempNode = $node;
                        while (null === $resultNode && null !== $tempNode->getParent()) {
                            $tempParent = $tempNode->getParent();
                            if ($tempParent->getId() === $parentNode->getId()) {
                                $resultNode = $node;

                                break;
                            }
                            $tempNode = $tempParent;
                        }
                    }
                }
            } else {
                if (count($nodes) > 0) {
                    $resultNode = $nodes[0];
                }
            }
        }

        if ($resultNode) {
            $nodeTranslation = $resultNode->getNodeTranslation(
                $this->locale,
                $includeOffline,
            );
            if (null !== $nodeTranslation) {
                return new NodeMenuItem(
                    $resultNode,
                    $nodeTranslation,
                    false,
                    $this,
                );
            }
        }

        return null;
    }

    /**
     * Returns the current root node menu item.
     */
    public function getRootNodeMenuItem(): ?NodeMenuItem
    {
        if (null === $this->rootNodeMenuItem) {
            $this->rootNodeMenuItem = $this->breadCrumb[0] ?? null;
        }

        return $this->rootNodeMenuItem;
    }

    public function isIncludeOffline(): bool
    {
        return $this->includeOffline;
    }

    public function getPermission(): string
    {
        return $this->permission;
    }

    public function getUser(): ?UserInterface
    {
        return $this->tokenStorage->getToken()->getUser();
    }

    public function getEntityManager(): EntityManagerInterface
    {
        return $this->em;
    }

    public function getTokenStorage(): TokenStorageInterface
    {
        return $this->tokenStorage;
    }

    public function getAclHelper(): AclHelper
    {
        return $this->aclHelper;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function isIncludeHiddenFromNav(): bool
    {
        return $this->includeHiddenFromNav;
    }

    /**
     * Check if provided slug is in active path.
     *
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function getActive(?string $slug): bool
    {
        return array_any($this->getBreadCrumb() ?? [], static fn (NodeMenuItem $bcItem): bool => $bcItem->getSlug() === $slug);
    }

    public function isInitialized(): bool
    {
        return $this->initialized;
    }

    /**
     * This method initializes the nodemenu only once, the method may be
     * executed multiple times.
     *
     * @throws InvalidArgumentException
     * @throws Exception
     */
    private function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->allNodes = [];
        $this->breadCrumb = null;
        $this->childNodes = [];
        $this->topNodeMenuItems = null;
        $this->nodesByInternalName = [];

        // @var NodeRepository $repo
        $repo = $this->em->getRepository(Node::class);

        // Get all possible menu items in one query (also fetch offline nodes)
        $nodes = $repo->getChildNodes(
            false,
            $this->locale,
            $this->permission,
            $this->aclHelper,
            $this->includeHiddenFromNav,
            true,
            null,
        );
        foreach ($nodes as $node) {
            $this->allNodes[$node->getId()] = $node;

            $this->childNodes[$node->getParent()?->getId() ?? 0][] = $node;
            $internalName = $node->getInternalName();
            if ($internalName) {
                $this->nodesByInternalName[$internalName][] = $node;
            }
        }
        $this->initialized = true;
    }

    /**
     * @return list<NodeMenuItem>
     */
    private function getTopNodeMenuItems(): array
    {
        $topNodeMenuItems = [];
        $topNodes = $this->childNodes[0];
        // @var Node $topNode
        foreach ($topNodes as $topNode) {
            $nodeTranslation = $topNode->getNodeTranslation(
                $this->locale,
                $this->includeOffline,
            );
            if (null !== $nodeTranslation) {
                $topNodeMenuItems[] = new NodeMenuItem(
                    $topNode,
                    $nodeTranslation,
                    null,
                    $this,
                );
            }
        }

        return $topNodeMenuItems;
    }
}
