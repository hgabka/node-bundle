<?php

namespace Hgabka\NodeBundle\AdminList;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\QueryBuilder;
use Hgabka\NodeBundle\Admin\NodeAdmin;
use Hgabka\NodeBundle\AdminList\FilterType\NodeSearchFilterType;
use Hgabka\NodeBundle\Controller\NodeAdminController;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\UtilsBundle\AdminList\Configurator\AbstractDoctrineORMAdminListConfigurator;
use Hgabka\UtilsBundle\AdminList\FilterType\ORM\BooleanFilterType;
use Hgabka\UtilsBundle\AdminList\FilterType\ORM\DateFilterType;
use Hgabka\UtilsBundle\AdminList\FilterType\ORM\StringFilterType;
use Hgabka\UtilsBundle\AdminList\ListAction\SimpleListAction;
use Hgabka\UtilsBundle\Helper\DomainConfigurationInterface;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionDefinition;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use SortDirection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * NodeAdminListConfigurator.
 */
class NodeAdminListConfigurator extends AbstractDoctrineORMAdminListConfigurator
{
    protected ?string $locale = null;

    protected ?string $permission = null;

    protected ?DomainConfigurationInterface $domainConfiguration = null;

    protected ?bool $showAddHomepage = null;

    protected ?NodeAdmin $nodeAdmin = null;

    /**
     * @param EntityManager $em         The entity
     *                                  manager
     * @param string        $locale     The current
     *                                  locale
     * @param string        $permission The permission
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        EntityManager $em,
        AclHelper $aclHelper,
        string $locale,
        string $permission,
        protected Security $security,
        NodeAdmin $admin,
    ) {
        parent::__construct($em, $aclHelper);
        $this->nodeAdmin = $admin;
        $this->locale = $locale;

        $this->setPermissionDefinition(
            new PermissionDefinition(
                [$permission],
                Node::class,
                'n',
            ),
        );
    }

    public function setDomainConfiguration(DomainConfigurationInterface $domainConfiguration): void
    {
        $this->domainConfiguration = $domainConfiguration;
    }

    public function setShowAddHomepage(?bool $showAddHomepage): void
    {
        $this->showAddHomepage = $showAddHomepage;
    }

    /**
     * Build list actions ...
     */
    public function buildListActions(): void
    {
        if (!$this->showAddHomepage) {
            return;
        }

        $addHomepageRoute = [
            'path' => '',
            'attributes' => [
                'class' => 'btn btn-default btn--raise-on-hover',
                'data-target' => '#add-homepage-modal',
                'data-keyboard' => 'true',
                'data-toggle' => 'modal',
                'type' => 'button',
            ],
        ];

        $this->addListAction(
            new SimpleListAction(
                $addHomepageRoute,
                'hg_node.modal.add_homepage.h',
                null,
                '@HgabkaNode/Admin/list_action_button.html.twig',
            ),
        );
    }

    /**
     * Configure filters.
     */
    public function buildFilters(): void
    {
        $this
            ->addFilter('title', new StringFilterType('title'), 'hg_node.admin.list.filter.title')
            ->addFilter('search', new NodeSearchFilterType($this->nodeAdmin->getNodeSearcher()), 'hg_node.admin.list.filter.search')
            ->addFilter('created', new DateFilterType('created'), 'hg_node.admin.list.filter.created_at')
            ->addFilter('updated', new DateFilterType('updated'), 'hg_node.admin.list.filter.updated_at')
            ->addFilter('online', new BooleanFilterType('online'), 'hg_node.admin.list.filter.online');
    }

    /**
     * Configure the visible columns.
     */
    public function buildFields(): void
    {
        $this
            ->addField('title', 'hg_node.admin.list.header.title', true, '@HgabkaNode/Admin/title.html.twig')
            ->addField('created', 'hg_node.admin.list.header.created_at', true)
            ->addField('updated', 'hg_node.admin.list.header.updated_at', true)
            ->addField('online', 'hg_node.admin.list.header.online', true, '@HgabkaNode/Admin/online.html.twig');
    }

    /**
     * @param array<string, mixed>|object $item
     *
     * @throws InvalidArgumentException
     *
     * @return array<string, mixed>
     */
    public function getEditUrlFor($item): array
    {
        if (!$item instanceof NodeTranslation) {
            throw new InvalidArgumentException('The items of the node list are node translations');
        }
        $node = $item->getNode();

        return [
            'path' => 'HgabkaNodeBundle_nodes_edit',
            'params' => ['id' => $node->getId()],
        ];
    }

    public function canAdd(): bool
    {
        return false;
    }

    /**
     * @param array<string, mixed>|object $item
     */
    public function canEdit(array|object $item): bool
    {
        return $item instanceof NodeTranslation && $this->security->isGranted(PermissionMap::PERMISSION_EDIT, $item->getNode());
    }

    /**
     * Return if current user can delete the specified item.
     *
     * @param array<string, mixed>|object $item
     */
    public function canDelete(array|object $item): bool
    {
        return false;
    }

    /**
     * @param object $item
     *
     * @return array<string, mixed>
     */
    public function getDeleteUrlFor($item): array
    {
        return [];
    }

    public function getBundleName(): string
    {
        return 'HgabkaNodeBundle';
    }

    public function getEntityName(): string
    {
        return 'NodeTranslation';
    }

    public function getEntityClass(): string
    {
        return NodeTranslation::class;
    }

    /**
     * Override path convention (because settings is a virtual admin subtree).
     */
    public function getPathByConvention(?string $suffix = null): string
    {
        if (empty($suffix)) {
            return sprintf('%s_nodes', $this->getBundleName());
        }

        return sprintf('%s_nodes_%s', $this->getBundleName(), $suffix);
    }

    /**
     * Override controller path (because actions for different entities are
     * defined in a single Settings controller).
     */
    public function getControllerPath(): string
    {
        return NodeAdminController::class;
    }

    public function adaptQueryBuilder(QueryBuilder $queryBuilder): void
    {
        parent::adaptQueryBuilder($queryBuilder);

        $queryBuilder
            ->select('b,n')
            ->innerJoin('b.node', 'n', 'WITH', 'b.node = n.id')
            ->andWhere('b.lang = :lang')
            ->andWhere('n.deleted = 0')
            ->addOrderBy('b.updated', SortDirection::Descending)
            ->setParameter('lang', $this->locale);

        if (!$this->domainConfiguration) {
            return;
        }

        /** @var mixed $rootNode the interface still documents the Kunstmaan node */
        $rootNode = $this->domainConfiguration->getRootNode();
        if ($rootNode instanceof Node) {
            $queryBuilder->andWhere('n.lft >= :left')
                         ->andWhere('n.rgt <= :right')
                         ->setParameter('left', $rootNode->getLeft())
                         ->setParameter('right', $rootNode->getRight());
        }
    }

    public function getListTitle(): ?string
    {
        return null;
    }

    /**
     * Return the url to list all the items.
     *
     * @return array<string, mixed>
     */
    public function getIndexUrl(): array
    {
        $params = $this->getExtraParameters();

        return [
            'path' => $this->nodeAdmin->generateMenuUrl('list')['route'],
            'params' => $params,
        ];
    }
}
