<?php

namespace Hgabka\NodeBundle\Admin;

use Doctrine\DBAL\Exception;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Search\NodeSearcher;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionDefinition;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\DoctrineORMAdminBundle\Datagrid\ProxyQuery;
use SortDirection;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;

/**
 * @extends AbstractAdmin<Node>
 */
class NodeAdmin extends AbstractAdmin
{
    protected ?NodeSearcher $nodeSearcher = null;

    protected ?ManagerRegistry $doctrine = null;

    protected ?AclHelper $aclHelper = null;

    protected ?HgabkaUtils $hgabkaUtils = null;

    /** @var array<string, string> */
    protected array $accessMapping = [
        'copy' => 'COPY',
        'duplicate' => 'DUPLICATE',
        'publish' => 'PUBLISH',
        'unpublish' => 'UNPUBLISH',
        'revert' => 'REVERT',
        'reorder' => 'REORDER',
    ];

    public function getNodeSearcher(): ?NodeSearcher
    {
        return $this->nodeSearcher;
    }

    public function setNodeSearcher(NodeSearcher $nodeSearcher): self
    {
        $this->nodeSearcher = $nodeSearcher;

        return $this;
    }

    public function setDoctrine(ManagerRegistry $doctrine): self
    {
        $this->doctrine = $doctrine;

        return $this;
    }

    public function setAclHelper(AclHelper $aclHelper): self
    {
        $this->aclHelper = $aclHelper;

        return $this;
    }

    public function setHgabkaUtils(HgabkaUtils $hgabkaUtils): self
    {
        $this->hgabkaUtils = $hgabkaUtils;

        return $this;
    }

    public function generateBaseRoutePattern(bool $isChildAdmin = false): string
    {
        return 'cms';
    }

    public function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->add('edit_custom', $this->getRouterIdParameter() . '/editCustom');
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws ServiceCircularReferenceException
     * @throws SessionNotFoundException
     */
    protected function configureQuery(ProxyQueryInterface $query): ProxyQueryInterface
    {
        $queryBuilder = $this->doctrine->getRepository(NodeTranslation::class)->createQueryBuilder('b');
        $queryBuilder
            ->select('b,n')
            ->innerJoin('b.node', 'n', 'WITH', 'b.node = n.id')
            ->andWhere('b.lang = :lang')
            ->andWhere('n.deleted = 0')
            ->addOrderBy('b.updated', SortDirection::Descending)
            ->setParameter('lang', $this->hgabkaUtils->getAdminLocale())
        ;

        $permissionDef = new PermissionDefinition([PermissionMap::PERMISSION_VIEW], Node::class, 'n');

        // The class of the admin is the one of the list: the constructor of the proxy query cannot tell it
        /** @var ProxyQuery<Node> $proxyQuery */
        $proxyQuery = new ProxyQuery($queryBuilder);

        // Apply ACL restrictions
        return $this->aclHelper->applyToProxyQuery($proxyQuery, $permissionDef);
    }

    protected function getAccessMapping(): array
    {
        return $this->accessMapping;
    }

    /**
     * Get the list of actions that can be accessed directly from the dashboard.
     */
    protected function configureDashboardActions(array $actions): array
    {
        $actions = [];

        if ($this->hasAccess('list')) {
            $actions['list'] = [
                'label' => 'hg_node.admin.node.list',
                'translation_domain' => 'messages',
                'url' => $this->generateUrl('list'),
                'icon' => 'fas fa-list',
            ];
        }

        return $actions;
    }
}
