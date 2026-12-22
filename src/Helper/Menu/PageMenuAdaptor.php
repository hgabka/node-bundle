<?php

namespace Hgabka\NodeBundle\Helper\Menu;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\MappingException;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Hgabka\UtilsBundle\Helper\Menu\MenuAdaptorInterface;
use Hgabka\UtilsBundle\Helper\Menu\MenuBuilder;
use Hgabka\UtilsBundle\Helper\Menu\MenuItem;
use Hgabka\UtilsBundle\Helper\Menu\TopMenuItem;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclNativeHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Request;

use function array_key_exists;
use function in_array;

/**
 * The Page Menu Adaptor.
 */
class PageMenuAdaptor implements MenuAdaptorInterface
{
    /** @var null|array<int|string, list<array<string, mixed>>> */
    private ?array $treeNodes = null;

    /** @var null|list<string> */
    private ?array $activeNodeIds = null;

    /**
     * @param EntityManagerInterface $em The entity manager
     */
    public function __construct(
        private EntityManagerInterface $em,
        private AclNativeHelper $aclNativeHelper,
        private PagesConfiguration $pagesConfiguration,
    ) {
    }

    /**
     * In this method you can add children for a specific parent, but also
     * remove and change the already created children.
     *
     * @param MenuBuilder $menu      The menu builder
     * @param MenuItem[]  &$children The children array that may be adapted
     * @param MenuItem    $parent    The parent menu item
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws MappingException
     */
    public function adaptChildren(
        MenuBuilder $menu,
        array &$children,
        ?MenuItem $parent = null,
        ?Request $request = null,
    ): void {
        if (null === $parent) {
            $menuItem = new TopMenuItem($menu);
            $menuItem
                ->setRoute('admin_hgabka_node_node_list')
                ->setUniqueId('pages')
                ->setLabel('pages.title')
                ->setParent($parent);
            if (0 === stripos($request->attributes->get('_route'), 'HgabkaNodeBundle_nodes') || 'admin_hgabka_node_node_list' === $request->attributes->get('_route')) {
                $menuItem->setActive(true);
            }
            $children[] = $menuItem;
        } elseif (0 === stripos($request->attributes->get('_route'), 'HgabkaNodeBundle_nodes') || 'admin_hgabka_node_node_list' === $request->attributes->get('_route')) {
            $treeNodes = $this->getTreeNodes(
                $request->attributes->get('nodeLocale'),
                PermissionMap::PERMISSION_VIEW,
                $this->aclNativeHelper,
                true,
            );
            $activeNodeIds = $this->getActiveNodeIds($request);

            if (('HgabkaNodeBundle_nodes' === $parent->getRoute() || 'admin_hgabka_node_node_list' === $parent->getRoute()) && isset($treeNodes[0])) {
                $this->processNodes(
                    $menu,
                    $children,
                    $treeNodes[0],
                    $parent,
                    $activeNodeIds,
                );
            } elseif ('HgabkaNodeBundle_nodes_edit' === $parent->getRoute()) {
                $parentRouteParams = $parent->getRouteparams();
                $parent_id = $parentRouteParams['id'];
                if (array_key_exists($parent_id, $treeNodes)) {
                    $this->processNodes(
                        $menu,
                        $children,
                        $treeNodes[$parent_id],
                        $parent,
                        $activeNodeIds,
                    );
                }
            }
        }
    }

    /**
     * Get the list of nodes that is used in the admin menu.
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws MappingException
     *
     * @return array<int|string, list<array<string, mixed>>>
     */
    private function getTreeNodes(
        string $lang,
        string $permission,
        AclNativeHelper $aclNativeHelper,
        bool $includeHiddenFromNav,
    ): array {
        if (null === $this->treeNodes) {
            $repo = $this->em->getRepository(Node::class);
            $this->treeNodes = [];

            $rootNode = null;

            // Get all nodes that should be shown in the menu
            $allNodes = $repo->getAllMenuNodes(
                $lang,
                $permission,
                $aclNativeHelper,
                $includeHiddenFromNav,
                $rootNode,
            );

            /** @var array<string, mixed> $nodeInfo */
            foreach ($allNodes as $nodeInfo) {
                $refEntityName = $nodeInfo['ref_entity_name'];
                if ($this->pagesConfiguration->isHiddenFromTree($refEntityName)) {
                    continue;
                }
                $parent_id = null === $nodeInfo['parent'] ? 0 : $nodeInfo['parent'];
                unset($nodeInfo['parent']);
                $this->treeNodes[$parent_id][] = $nodeInfo;
            }
            unset($allNodes);
        }

        return $this->treeNodes;
    }

    /**
     * Get an array with the id's off all nodes in the tree that should be
     * expanded.
     *
     * @return list<string>
     */
    private function getActiveNodeIds(?Request $request): array
    {
        if (null === $this->activeNodeIds) {
            if (0 === stripos($request->attributes->get('_route'), 'HgabkaNodeBundle_nodes_edit') || 'admin_hgabka_node_node_list' === $request->attributes->get('_route')) {
                $repo = $this->em->getRepository(Node::class);

                // the list route has no id: there is no current node then
                $currentId = $request->attributes->get('id');
                $currentNode = null === $currentId ? null : $repo->find($currentId);
                $parentNodes = $repo->getAllParents($currentNode);
                $this->activeNodeIds = [];
                foreach ($parentNodes as $parentNode) {
                    $this->activeNodeIds[] = (string) $parentNode->getId();
                }
            }
        }

        return null === $this->activeNodeIds ? [] : $this->activeNodeIds;
    }

    /**
     * @param MenuBuilder                $menu          The menu builder
     * @param MenuItem[]                 &$children     The children array that may be
     *                                                  adapted
     * @param list<array<string, mixed>> $nodes         The nodes
     * @param MenuItem                   $parent        The parent menu item
     * @param list<string>               $activeNodeIds List with id's of all nodes that
     *                                                  should be expanded in the tree
     */
    private function processNodes(
        MenuBuilder $menu,
        array &$children,
        array $nodes,
        ?MenuItem $parent = null,
        array $activeNodeIds = [],
    ): void {
        foreach ($nodes as $child) {
            $menuItem = new MenuItem($menu);
            $refName = $child['ref_entity_name'];

            $menuItem
                ->setRoute('HgabkaNodeBundle_nodes_edit')
                ->setRouteparams(['id' => $child['id']])
                ->setUniqueId('node-' . $child['id'])
                ->setLabel($child['title'])
                ->setParent($parent)
                ->setOffline(!$child['online'] && !$this->pagesConfiguration->isStructureNode($refName))
                ->setFolder($this->pagesConfiguration->isStructureNode($refName))
                ->setRole('page')
                ->setWeight($child['weight'])
                ->addAttributes(
                    [
                        'page' => [
                            'class' => $refName,
                            'children' => $this->pagesConfiguration->getPossibleChildTypes($refName),
                            'icon' => $this->pagesConfiguration->getIcon($refName),
                        ],
                    ],
                );

            if (in_array((string) $child['id'], $activeNodeIds, true)) {
                $menuItem->setActive(true);
            }
            $children[] = $menuItem;
        }
    }
}
