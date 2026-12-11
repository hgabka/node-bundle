<?php

namespace Hgabka\NodeBundle\Repository;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\QueryBuilder;
use Gedmo\Tree\Entity\Repository\NestedTreeRepository;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\HiddenFromNavInterface;
use Hgabka\UtilsBundle\Helper\ClassLookup;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclNativeHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionDefinition;
use InvalidArgumentException;
use SortDirection;
use Stringable;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * NodeRepository.
 *
 * @extends NestedTreeRepository<Node>
 */
class NodeRepository extends NestedTreeRepository
{
    /**
     * @param string $lang                 The locale
     * @param string $permission           The permission (read, write, ...)
     * @param bool   $includeHiddenFromNav include the hiddenfromnav nodes
     *                                     or not
     *
     * @return Node[]
     */
    public function getTopNodes(
        string $lang,
        string $permission,
        AclHelper $aclHelper,
        bool $includeHiddenFromNav = false,
    ): array {
        $result = $this->getChildNodes(
            null,
            $lang,
            $permission,
            $aclHelper,
            $includeHiddenFromNav
        );

        return $result;
    }

    /**
     * @param null|false|int           $parentId             The parent node id (false: no parent filter)
     * @param string                   $lang                 The locale
     * @param bool                     $includeHiddenFromNav Include nodes hidden from navigation or not
     * @param null|Node                $rootNode             Root node of the current tree
     * @param mixed                    $includeOffline
     * @param null|list<string>|string $refEntityName
     */
    public function getChildNodesQueryBuilder(
        false|int|null $parentId,
        string $lang,
        bool $includeHiddenFromNav = false,
        bool $includeHiddenWithInternalName = false,
        ?Node $rootNode = null,
        string|array|null $refEntityName = null,
        $includeOffline = true,
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('b')
                   ->select('b', 't', 'v')
                   ->leftJoin('b.nodeTranslations', 't', 'WITH', 't.lang = :lang')
                   ->leftJoin(
                       't.publicNodeVersion',
                       'v',
                       'WITH',
                       't.publicNodeVersion = v.id'
                   )
                   ->where('b.deleted = 0')
                   ->setParameter('lang', $lang)
        ;
        if (!$includeHiddenFromNav) {
            if ($includeHiddenWithInternalName) {
                $qb->andWhere(
                    '(b.hiddenFromNav != true OR b.internalName IS NOT NULL)'
                );
            } else {
                $qb->andWhere('b.hiddenFromNav != true');
            }
        }

        if (null === $parentId) {
            $qb->andWhere('b.parent is NULL');
        } elseif (false !== $parentId) {
            $qb->andWhere('b.parent = :parent')
               ->setParameter('parent', $parentId);
        }
        if ($rootNode) {
            $qb->andWhere('b.lft >= :left')
               ->andWhere('b.rgt <= :right')
               ->setParameter('left', $rootNode->getLeft())
               ->setParameter('right', $rootNode->getRight());
        }

        if (null !== $refEntityName) {
            if (is_array($refEntityName)) {
                $qb
                    ->andWhere('v.refEntityName IN (:refEntityNames)')
                    ->setParameter('refEntityNames', $refEntityName);
            } else {
                $qb
                    ->andWhere('v.refEntityName = :refEntityName')
                    ->setParameter('refEntityName', $refEntityName);
            }
        }

        if (!$includeOffline) {
            $qb->andWhere('t.online = 1');
        }

        return $qb;
    }

    /**
     * @param null|false|int           $parentId             The parent node id (false: no parent filter)
     * @param string                   $lang                 The locale
     * @param string                   $permission           The permission (read, write, ...)
     * @param bool                     $includeHiddenFromNav Include nodes hidden from navigation or not
     * @param null|Node                $rootNode             Root node of the current tree
     * @param mixed                    $includeOffline
     * @param null|list<string>|string $refEntityName
     *
     * @return Node[]
     */
    public function getChildNodes(
        false|int|null $parentId,
        string $lang,
        string $permission,
        AclHelper $aclHelper,
        bool $includeHiddenFromNav = false,
        bool $includeHiddenWithInternalName = false,
        ?Node $rootNode = null,
        string|array|null $refEntityName = null,
        $includeOffline = true,
    ): mixed {
        $qb = $this->getChildNodesQueryBuilder($parentId, $lang, $includeHiddenFromNav, $includeHiddenWithInternalName, $rootNode, $refEntityName, $includeOffline);
        $qb
            ->addOrderBy('t.weight', SortDirection::Ascending)
            ->addOrderBy('t.title', SortDirection::Ascending);

        $query = $aclHelper->apply(
            $qb,
            new PermissionDefinition([$permission])
        );

        return $query->getResult();
    }

    public function getNodeFor(HasNodeInterface $hasNode): ?Node
    {
        // @var NodeVersion $nodeVersion
        $nodeVersion = $this->getEntityManager()->getRepository(
            NodeVersion::class
        )->getNodeVersionFor(
            $hasNode
        );
        if (null !== $nodeVersion) {
            // @var NodeTranslation $nodeTranslation
            $nodeTranslation = $nodeVersion->getNodeTranslation();
            if (null !== $nodeTranslation) {
                return $nodeTranslation->getNode();
            }
        }

        return null;
    }

    /**
     * @param string $entityName The class name
     */
    public function getNodeForIdAndEntityname(int $id, string $entityName): ?Node
    {
        // @var NodeVersion $nodeVersion
        $nodeVersion = $this->getEntityManager()->getRepository(
            NodeVersion::class
        )->findOneBy(
            ['refId' => $id, 'refEntityName' => $entityName]
        );
        if ($nodeVersion) {
            return $nodeVersion->getNodeTranslation()->getNode();
        }

        return null;
    }

    /**
     * @param Node $parentNode The parent node (may be null)
     *
     * @return null|Node
     */
    public function getNodeForSlug(?Node $parentNode, string $slug): ?object
    {
        $slugParts = explode('/', $slug);
        $result = null;
        foreach ($slugParts as $slugPart) {
            if ($parentNode) {
                if ($r = $this->findOneBy(
                    [
                        'slug' => $slugPart,
                        'parent.parent' => $parentNode->getId(),
                    ]
                )
                ) {
                    $result = $r;
                }
            } else {
                if ($r = $this->findOneBy(['slug' => $slugPart])) {
                    $result = $r;
                }
            }
        }

        return $result;
    }

    /**
     * @param HasNodeInterface                     $hasNode      The object to link to
     * @param string                               $lang         The locale
     * @param null|string|Stringable|UserInterface $owner        The user
     * @param string                               $internalName The internal name (may be null)
     *
     * @throws InvalidArgumentException
     */
    public function createNodeFor(
        HasNodeInterface $hasNode,
        string $lang,
        Stringable|string|UserInterface|null $owner,
        ?string $internalName = null,
    ): Node {
        $em = $this->getEntityManager();
        $node = new Node();
        $node->setRef($hasNode);
        if (!$hasNode->getId() > 0) {
            throw new InvalidArgumentException('the entity of class ' . $node->getRefEntityName() . ' has no id, maybe you forgot to flush first');
        }
        $node->setDeleted(false);
        $node->setInternalName($internalName);
        $parent = $hasNode->getParent();
        if ($parent) {
            // @var NodeVersion $parentNodeVersion
            $parentNodeVersion = $em->getRepository(
                NodeVersion::class
            )->findOneBy(
                [
                    'refId' => $parent->getId(),
                    'refEntityName' => ClassLookup::getClass($parent),
                ]
            );
            if ($parentNodeVersion) {
                $node->setParent(
                    $parentNodeVersion->getNodeTranslation()->getNode()
                );
            }
        }
        if ($hasNode instanceof HiddenFromNavInterface) {
            $node->setHiddenFromNav($hasNode->isHiddenFromNav());
        }
        $em->persist($node);
        $em->flush();
        $em->refresh($node);
        $em->getRepository(NodeTranslation::class)
            ->createNodeTranslationFor(
                $hasNode,
                $lang,
                $node,
                $owner
            );

        return $node;
    }

    /**
     * Get all the information needed to build a menu tree with one query.
     * We only fetch the fields we need, instead of fetching full objects to
     * limit the memory usage.
     *
     * @param string $lang                 The locale
     * @param string $permission           The permission (read,
     *                                     write, ...)
     * @param bool   $includeHiddenFromNav Include nodes hidden from
     *                                     navigation or not
     *                                     current site
     *
     * @return list<array<string, mixed>>
     */
    public function getAllMenuNodes(
        string $lang,
        string $permission,
        AclNativeHelper $aclNativeHelper,
        bool $includeHiddenFromNav = false,
        ?Node $rootNode = null,
    ): array {
        $connection = $this->getEntityManager()->getConnection();
        $qb = $connection->createQueryBuilder();
        $databasePlatform = $connection->getDatabasePlatform();
        $createIfStatement = static function (
            $expression,
            $trueValue,
            $falseValue,
        ) use ($databasePlatform) {
            $statement = match (true) {
                $databasePlatform instanceof SQLitePlatform => 'CASE WHEN %s THEN %s ELSE %s END',
                default => 'IF(%s, %s, %s)',
            };

            return sprintf($statement, $expression, $trueValue, $falseValue);
        };

        $sql = <<<SQL
            n.id, n.parent_id AS parent, t.url, t.id AS nt_id,
            {$createIfStatement('t.weight IS NULL', 'v.weight', 't.weight')} AS weight,
            {$createIfStatement('t.title IS NULL', 'v.title', 't.title')} AS title,
            {$createIfStatement('t.online IS NULL', '0', 't.online')} AS online,
            n.hidden_from_nav AS hidden,
            n.ref_entity_name AS ref_entity_name
            SQL;

        $qb->select($sql)
            ->from('hg_node_nodes', 'n')
            ->leftJoin(
                'n',
                'hg_node_node_translations',
                't',
                '(t.node_id = n.id AND t.lang = :lang)'
            )
            ->leftJoin(
                'n',
                'hg_node_node_translations',
                'v',
                '(v.node_id = n.id AND v.lang <> :lang)'
            )
            ->where('n.deleted = 0')
            ->addGroupBy('n.id')
            ->addOrderBy('t.weight', 'ASC') // a DBAL query builder: the order is a string
            ->addOrderBy('t.title', 'ASC');

        if (!$includeHiddenFromNav) {
            $qb->andWhere('n.hidden_from_nav <> 0');
        }

        if (null !== $rootNode) {
            $qb->andWhere('n.lft >= :left')
                ->andWhere('n.rgt <= :right');
        }

        $permissionDef = new PermissionDefinition([$permission]);
        $permissionDef->setEntity(Node::class);
        $permissionDef->setAlias('n');
        $qb = $aclNativeHelper->apply($qb, $permissionDef);

        $stmt = $this->getEntityManager()->getConnection()->prepare($qb->getSQL());
        $stmt->bindValue(':lang', $lang);
        if (null !== $rootNode) {
            $stmt->bindValue(':left', $rootNode->getLeft());
            $stmt->bindValue(':right', $rootNode->getRight());
        }
        $result = $stmt->executeQuery();

        return $result->fetchAllAssociative();
    }

    /**
     * Get all parents of a given node. We can go multiple levels up.
     *
     * @return Node[]
     */
    public function getAllParents(?Node $node = null, ?string $lang = null): array
    {
        if (null === $node) {
            return [];
        }

        $qb = $this->createQueryBuilder('node');

        // Directly hydrate the nodeTranslation and nodeVersion
        $qb->select('node', 't', 'v')
            ->innerJoin('node.nodeTranslations', 't')
            ->leftJoin(
                't.publicNodeVersion',
                'v',
                'WITH',
                't.publicNodeVersion = v.id'
            )
            ->where('node.deleted = 0');

        if ($lang) {
            $qb->andWhere('t.lang = :lang')
                ->setParameter('lang', $lang);
        }

        $qb->andWhere(
            $qb->expr()->andX(
                $qb->expr()->lte('node.lft', $node->getLeft()),
                $qb->expr()->gte('node.rgt', $node->getRight())
            )
        );

        $qb->addOrderBy('node.lft', SortDirection::Ascending);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get the root node of a given node.
     */
    public function getRootNodeFor(?Node $node = null, ?string $lang = null): ?Node
    {
        if (null === $node) {
            return null;
        }

        $qb = $this->createQueryBuilder('node');

        // Directly hydrate the nodeTranslation and nodeVersion
        $qb->select('node', 't', 'v')
            ->innerJoin('node.nodeTranslations', 't')
            ->leftJoin(
                't.publicNodeVersion',
                'v',
                'WITH',
                't.publicNodeVersion = v.id'
            )
            ->where('node.deleted = 0')
            ->andWhere('node.parent IS NULL');

        if ($lang) {
            $qb->andWhere('t.lang = :lang')
                ->setParameter('lang', $lang);
        }

        $qb->andWhere(
            $qb->expr()->andX(
                $qb->expr()->lte('node.lft', $node->getLeft()),
                $qb->expr()->gte('node.rgt', $node->getRight())
            )
        );

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * @return Node[]
     */
    public function getAllTopNodes(): array
    {
        $qb = $this->createQueryBuilder('b')
            ->select('b', 't', 'v')
            ->leftJoin('b.nodeTranslations', 't')
            ->leftJoin(
                't.publicNodeVersion',
                'v',
                'WITH',
                't.publicNodeVersion = v.id'
            )
            ->where('b.deleted = 0')
            ->andWhere('b.parent IS NULL');

        $result = $qb->getQuery()->getResult();

        return $result;
    }

    /**
     * Get an array of Nodes based on the internal name.
     *
     * @param string $internalName   The internal name of the node
     * @param string $lang           The locale
     * @param bool   $includeOffline Include offline nodes
     *
     * @return Node[]
     */
    public function getNodesByInternalName(
        string $internalName,
        ?string $lang,
        bool|int|null $parentId = false,
        bool $includeOffline = false,
    ): mixed {
        $qb = $this->createQueryBuilder('n')
            ->select('n', 't', 'v')
            ->innerJoin('n.nodeTranslations', 't')
            ->leftJoin(
                't.publicNodeVersion',
                'v',
                'WITH',
                't.publicNodeVersion = v.id'
            )
            ->where('n.deleted = 0')
            ->andWhere('n.internalName = :internalName')
            ->setParameter('internalName', $internalName)
            ->andWhere('t.lang = :lang')
            ->setParameter('lang', $lang)
            ->addOrderBy('t.weight', SortDirection::Ascending)
            ->addOrderBy('t.title', SortDirection::Ascending);

        if (!$includeOffline) {
            $qb->andWhere('t.online = true');
        }

        if (null === $parentId) {
            $qb->andWhere('n.parent is NULL');
        } elseif (false === $parentId) {
            // Do nothing
        } else {
            $qb->andWhere('n.parent = :parent')
                ->setParameter('parent', $parentId);
        }

        $query = $qb->getQuery();

        return $query->getResult();
    }

    /**
     * Get a single node by internal name.
     *
     * @param string $internalName The internal name of the node
     *
     * @return Node
     */
    public function getNodeByInternalName(string $internalName): mixed
    {
        $qb = $this->createQueryBuilder('n')
            ->select('n')
            ->where('n.deleted = 0')
            ->andWhere('n.internalName = :internalName')
            ->setParameter('internalName', $internalName);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Finds all different page classes currently registered as nodes.
     *
     * @return string[]
     */
    public function findAllDistinctPageClasses(): array
    {
        $qb = $this->createQueryBuilder('n')
            ->select('n.refEntityName')
            ->distinct(true);

        return $qb->getQuery()->getArrayResult();
    }
}
