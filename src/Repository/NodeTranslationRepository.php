<?php

namespace Hgabka\NodeBundle\Repository;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\UtilsBundle\Helper\ClassLookup;
use InvalidArgumentException;
use SortDirection;
use Stringable;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * NodeRepository.
 *
 * @extends EntityRepository<NodeTranslation>
 */
class NodeTranslationRepository extends EntityRepository
{
    /** @var array<int, array<string, null|NodeTranslation>> */
    protected array $nodeTranslationsByNode = [];

    /** @var array<string, array<string, null|NodeTranslation>> */
    protected array $nodeTranslationsByLanguageAndInternalName = [];

    /** @var array<string, list<NodeTranslation>> */
    protected array $nodeTranslationsByRefEntityName = [];

    /**
     * Get the online translation of the node in the language (cached per node and language), null when there is none.
     *
     * @throws NonUniqueResultException
     */
    public function getNodeTranslationByNodeIdQueryBuilder(int $nodeId, string $lang): ?NodeTranslation
    {
        if (!array_key_exists($nodeId, $this->nodeTranslationsByNode) || !array_key_exists($lang, $this->nodeTranslationsByNode[$nodeId])) {
            $qb = $this->createQueryBuilder('nt')
                       ->select('nt')
                       ->innerJoin('nt.node', 'n', 'WITH', 'nt.node = n.id')
                       ->where('n.deleted != 1')
                       ->andWhere('nt.online = 1')
                       ->andWhere('nt.lang = :lang')
                       ->setParameter('lang', $lang)
                       ->andWhere('n.id = :node_id')
                       ->setParameter('node_id', $nodeId)
                       ->setFirstResult(0)
                       ->setMaxResults(1);

            $this->nodeTranslationsByNode[$nodeId][$lang] = $qb->getQuery()->getOneOrNullResult();
        }

        return $this->nodeTranslationsByNode[$nodeId][$lang];
    }

    /**
     * Get max children weight.
     *
     * @param string $lang (optional) Only return max weight for the
     *                     given language
     *
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getMaxChildrenWeight(?Node $parentNode = null, ?string $lang = null): int
    {
        $maxWeight = $this->getNodeTranslationsQueryBuilder($lang)
            ->select('max(nt.weight)')
            ->andWhere('n.parent = :parentNode')
            ->setParameter('parentNode', $parentNode)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $maxWeight;
    }

    /**
     * QueryBuilder to fetch node translations (ignoring nodes that have been
     * deleted).
     *
     * @param string $lang (optional) Only return NodeTranslations for the
     *                     given language
     */
    public function getNodeTranslationsQueryBuilder(?string $lang = null): \Doctrine\ORM\QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('nt')
            ->select('nt,n,v')
            ->innerJoin('nt.node', 'n')
            ->leftJoin(
                'nt.publicNodeVersion',
                'v',
                'WITH',
                'nt.publicNodeVersion = v.id'
            )
            ->where('n.deleted = false')
            ->orderBy('nt.weight')
            ->addOrderBy('nt.weight');

        if (!empty($lang)) {
            $queryBuilder
                ->andWhere('nt.lang = :lang')
                ->setParameter('lang', $lang);
        }

        return $queryBuilder;
    }

    /**
     * QueryBuilder to fetch node translations that are currently published
     * (ignoring nodes that have been deleted).
     *
     * @param string $lang (optional) Only return NodeTranslations for the
     *                     given language
     */
    public function getOnlineNodeTranslationsQueryBuilder(?string $lang = null): \Doctrine\ORM\QueryBuilder
    {
        return $this->getNodeTranslationsQueryBuilder($lang)
            ->andWhere('nt.online = true');
    }

    /**
     * QueryBuilder to fetch immediate child NodeTranslations for a specific
     * node and (optional) language.
     */
    public function getChildrenQueryBuilder(Node $parent, ?string $lang = null): \Doctrine\ORM\QueryBuilder
    {
        return $this->getNodeTranslationsQueryBuilder($lang)
            ->andWhere('n.parent = :parent')
            ->setParameter('parent', $parent);
    }

    /**
     * QueryBuilder to fetch immediate child NodeTranslations for a specific
     * node and (optional) language that are currently published.
     */
    public function getOnlineChildrenQueryBuilder(Node $parent, ?string $lang = null): \Doctrine\ORM\QueryBuilder
    {
        return $this->getChildrenQueryBuilder($parent, $lang)
            ->andWhere('nt.online = true');
    }

    /**
     * Get all online child node translations for a given node and (optional)
     * language.
     *
     * @param string $lang (optional, if not specified all languages will be
     *                     returned)
     *
     * @return list<NodeTranslation>
     */
    public function getOnlineChildren(Node $parent, ?string $lang = null): array
    {
        return $this->getOnlineChildrenQueryBuilder($parent, $lang)
            ->getQuery()->getResult();
    }

    /**
     * Get the node translation for a node.
     */
    public function getNodeTranslationFor(HasNodeInterface $hasNode): ?NodeTranslation
    {
        // @var NodeVersion $nodeVersion
        $nodeVersion = $this->getEntityManager()
            ->getRepository(NodeVersion::class)
            ->getNodeVersionFor($hasNode);

        if (null !== $nodeVersion) {
            return $nodeVersion->getNodeTranslation();
        }

        return null;
    }

    /**
     * Get the node translation for a given slug string.
     *
     * @throws NonUniqueResultException
     */
    public function getNodeTranslationForSlug(
        string $slug,
        ?NodeTranslation $parentNode = null,
    ): ?NodeTranslation {
        if (empty($slug)) {
            return $this->getNodeTranslationForSlugPart(null, $slug);
        }

        $slugParts = explode('/', $slug);
        $result = $parentNode;
        foreach ($slugParts as $slugPart) {
            $result = $this->getNodeTranslationForSlugPart($result, $slugPart);
        }

        return $result;
    }

    /**
     * Get the node translation for a given url.
     *
     * @param string          $urlSlug        The full url
     * @param bool            $includeDeleted Include deleted nodes
     * @param NodeTranslation $toExclude      Optional NodeTranslation instance
     *                                        you wish to exclude
     * @param Node            $rootNode       Optional Root node of the tree you
     *                                        wish to use
     *
     * @return list<NodeTranslation>
     */
    public function getAllNodeTranslationsForUrl(
        ?string $urlSlug,
        ?string $locale = '',
        bool $includeDeleted = false,
        ?NodeTranslation $toExclude = null,
        ?Node $rootNode = null,
    ): array {
        $qb = $this->createQueryBuilder('b')
            ->select('b', 'v')
            ->innerJoin('b.node', 'n', 'WITH', 'b.node = n.id')
            ->leftJoin(
                'b.publicNodeVersion',
                'v',
                'WITH',
                'b.publicNodeVersion = v.id'
            )
            ->addOrderBy('b.online', SortDirection::Descending)
            ->setFirstResult(0)
        //    ->setMaxResults(1)
        ;

        if (!$includeDeleted) {
            $qb->andWhere('n.deleted = 0');
        }

        if (!empty($locale)) {
            $qb->andWhere('b.lang = :lang')
                ->setParameter('lang', $locale);
        }

        if (empty($urlSlug)) {
            $qb->andWhere('b.url IS NULL');
        } else {
            $qb->andWhere('b.url = :url');
            $qb->setParameter('url', $urlSlug);
        }

        if (null !== $toExclude) {
            $qb->andWhere('NOT b.id = :exclude_id')
                ->setParameter('exclude_id', $toExclude->getId());
        }

        if ($rootNode) {
            $qb->andWhere('n.lft >= :left')
                ->andWhere('n.rgt <= :right')
                ->setParameter('left', $rootNode->getLeft())
                ->setParameter('right', $rootNode->getRight());
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Get the node translation for a given url.
     *
     * @param string          $urlSlug        The full url
     * @param bool            $includeDeleted Include deleted nodes
     * @param NodeTranslation $toExclude      Optional NodeTranslation instance
     *                                        you wish to exclude
     * @param Node            $rootNode       Optional Root node of the tree you
     *                                        wish to use
     */
    public function getNodeTranslationForUrl(
        string $urlSlug,
        string $locale = '',
        bool $includeDeleted = false,
        ?NodeTranslation $toExclude = null,
        ?Node $rootNode = null,
    ): ?NodeTranslation {
        $translations = $this->getAllNodeTranslationsForUrl($urlSlug, $locale, $includeDeleted, $toExclude, $rootNode);

        if (empty($translations)) {
            return null;
        }

        return $translations[0];
    }

    /**
     * Get all top node translations.
     *
     * @return NodeTranslation[]
     */
    public function getTopNodeTranslations(): mixed
    {
        $qb = $this->createQueryBuilder('b')
            ->select('b', 'v')
            ->innerJoin('b.node', 'n', 'WITH', 'b.node = n.id')
            ->leftJoin(
                'b.publicNodeVersion',
                'v',
                'WITH',
                'b.publicNodeVersion = v.id'
            )
            ->where('n.parent IS NULL')
            ->andWhere('n.deleted != 1');

        return $qb->getQuery()->getResult();
    }

    /**
     * Create a node translation for a given node.
     *
     * @param string                               $lang  The locale
     * @param null|string|Stringable|UserInterface $owner The user
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function createNodeTranslationFor(
        HasNodeInterface $hasNode,
        string $lang,
        Node $node,
        Stringable|string|UserInterface|null $owner,
    ): NodeTranslation {
        $em = $this->getEntityManager();
        $className = ClassLookup::getClass($hasNode);
        if (!$hasNode->getId() > 0) {
            throw new InvalidArgumentException('The entity of class ' . $className . ' has no id, maybe you forgot to flush first');
        }

        $nodeTranslation = new NodeTranslation();
        $nodeTranslation
            ->setNode($node)
            ->setLang($lang)
            ->setTitle($hasNode->getTitle())
            ->setOnline(false)
            ->setWeight(0);

        $em->persist($nodeTranslation);

        $nodeVersion = $em->getRepository(NodeVersion::class)
            ->createNodeVersionFor(
                $hasNode,
                $nodeTranslation,
                $owner,
                null
            );

        $nodeTranslation->setPublicNodeVersion($nodeVersion);
        $em->persist($nodeTranslation);
        $em->flush();
        $em->refresh($nodeTranslation);
        $em->refresh($node);

        return $nodeTranslation;
    }

    /**
     * Add a draft node version for a given node.
     *
     * @param string                               $lang  The locale
     * @param null|string|Stringable|UserInterface $owner The user
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     *
     * @return NodeTranslation
     */
    public function addDraftNodeVersionFor(
        HasNodeInterface $hasNode,
        string $lang,
        Node $node,
        Stringable|string|UserInterface|null $owner,
    ): ?object {
        $em = $this->getEntityManager();
        $className = ClassLookup::getClass($hasNode);
        if (!$hasNode->getId() > 0) {
            throw new InvalidArgumentException('The entity of class ' . $className . ' has no id, maybe you forgot to flush first');
        }

        $nodeTranslation = $em->getRepository(NodeTranslation::class)->findOneBy(['lang' => $lang, 'node' => $node]);

        $em->getRepository(NodeVersion::class)
            ->createNodeVersionFor(
                $hasNode,
                $nodeTranslation,
                $owner,
                null,
                NodeVersion::DRAFT_VERSION
            );

        $em->refresh($nodeTranslation);
        $em->refresh($node);

        return $nodeTranslation;
    }

    /**
     * Find best match for given URL and locale.
     *
     * @throws NonUniqueResultException
     */
    public function getBestMatchForUrl(string $urlSlug, string $locale): ?NodeTranslation
    {
        $em = $this->getEntityManager();

        $rsm = new ResultSetMappingBuilder($em);
        $rsm->addRootEntityFromClassMetadata(
            NodeTranslation::class,
            'nt'
        );

        $query = $em
            ->createNativeQuery(
                'select nt.*
                from hg_node_node_translations nt
                join hg_node_nodes n on n.id = nt.node_id
                where n.deleted = 0 and nt.lang = :lang and locate(nt.url, :url) = 1
                order by length(nt.url) desc limit 1',
                $rsm
            );
        $query->setParameter('lang', $locale);
        $query->setParameter('url', $urlSlug);
        $translation = $query->getOneOrNullResult();

        return $translation;
    }

    /**
     * Test if all parents of the specified NodeTranslation have a node
     * translation for the specified language.
     *
     * @param string $language The locale
     */
    public function hasParentNodeTranslationsForLanguage(
        NodeTranslation $nodeTranslation,
        string $language,
    ): bool {
        $parentNode = $nodeTranslation->getNode()->getParent();
        if (null !== $parentNode) {
            $parentNodeTranslation = $parentNode->getNodeTranslation(
                $language,
                true
            );
            if (null !== $parentNodeTranslation) {
                return $this->hasParentNodeTranslationsForLanguage(
                    $parentNodeTranslation,
                    $language
                );
            }

            return false;
        }

        return true;
    }

    /**
     * This will return 1 NodeTranslation by default (if one exists).
     * Just give it the internal name as defined on the Node in the database
     * and the language.
     *
     * It'll only return the latest version. It'll also hide deleted & offline
     * nodes.
     *
     * @throws NonUniqueResultException
     */
    public function getNodeTranslationByLanguageAndInternalName(
        string $language,
        string $internalName,
    ): ?NodeTranslation {
        if (!array_key_exists($internalName, $this->nodeTranslationsByLanguageAndInternalName)
            || !array_key_exists($language, $this->nodeTranslationsByLanguageAndInternalName[$internalName])
        ) {
            $qb = $this->createQueryBuilder('nt')
                       ->select('nt', 'v')
                       ->innerJoin('nt.node', 'n', 'WITH', 'nt.node = n.id')
                       ->leftJoin(
                           'nt.publicNodeVersion',
                           'v',
                           'WITH',
                           'nt.publicNodeVersion = v.id'
                       )
                       ->where('n.deleted != 1')
                       ->andWhere('nt.online = 1')
                       ->setFirstResult(0)
                       ->setMaxResults(1);

            $qb->andWhere('nt.lang = :lang')
               ->setParameter('lang', $language)
            ;

            $qb->andWhere('n.internalName = :internal_name')
               ->setParameter('internal_name', $internalName)
            ;

            $this->nodeTranslationsByLanguageAndInternalName[$internalName][$language] = $qb->getQuery()->getOneOrNullResult();
        }

        return $this->nodeTranslationsByLanguageAndInternalName[$internalName][$language];
    }

    /**
     * @return list<NodeTranslation>
     */
    public function getAllNodeTranslationsByRefEntityName(string $refEntityName): array
    {
        if (!array_key_exists($refEntityName, $this->nodeTranslationsByRefEntityName)) {
            $qb = $this->createQueryBuilder('nt')
                       ->select('nt,n')
                       ->innerJoin('nt.publicNodeVersion', 'nv')
                       ->innerJoin('nt.node', 'n')
                       ->where('nv.refEntityName = :refEntityName')
                       ->setParameter('refEntityName', $refEntityName);

            $this->nodeTranslationsByRefEntityName[$refEntityName] = $qb->getQuery()->getResult();
        }

        return $this->nodeTranslationsByRefEntityName[$refEntityName];
    }

    /**
     * @throws NonUniqueResultException
     */
    public function getParentNodeTranslation(NodeTranslation $nodeTranslation): ?NodeTranslation
    {
        $parent = $nodeTranslation->getNode()->getParent();
        if (null === $parent) {
            return null;
        }

        $qb = $this->createQueryBuilder('nt')
            ->select('nt,n')
            ->innerJoin('nt.publicNodeVersion', 'nv')
            ->innerJoin('nt.node', 'n')
            ->where('nt.node = :parent')
            ->andWhere('n.deleted = 0')
            ->andWhere('nt.lang = :lang')
            ->setParameter('parent', $parent)
            ->setParameter('lang', $nodeTranslation->getLang());

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Returns the node translation for a given slug.
     *
     * @throws NonUniqueResultException
     *
     * @return null|NodeTranslation
     */
    private function getNodeTranslationForSlugPart(
        ?NodeTranslation $parentNode = null,
        string $slugPart = '',
    ): mixed {
        $qb = $this->createQueryBuilder('t')
            ->select('t', 'v', 'n')
            ->innerJoin('t.node', 'n', 'WITH', 't.node = n.id')
            ->leftJoin(
                't.publicNodeVersion',
                'v',
                'WITH',
                't.publicNodeVersion = v.id'
            )
            ->where('n.deleted != 1')
            ->setFirstResult(0)
            ->setMaxResults(1);

        if (null !== $parentNode) {
            $qb->andWhere('t.slug = :slug')
                ->andWhere('n.parent = :parent')
                ->setParameter('slug', $slugPart)
                ->setParameter('parent', $parentNode->getNode()->getId());
        } else {
            // if parent is null we should look for slugs that have no parent
            $qb->andWhere('n.parent IS NULL');
            if (empty($slugPart)) {
                $qb->andWhere('t.slug is NULL');
            } else {
                $qb->andWhere('t.slug = :slug');
                $qb->setParameter('slug', $slugPart);
            }
        }

        return $qb->getQuery()->getOneOrNullResult();
    }
}
