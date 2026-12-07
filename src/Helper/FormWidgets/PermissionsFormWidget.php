<?php

namespace Hgabka\NodeBundle\Helper\FormWidgets;

use Doctrine\ORM\EntityManager;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\UtilsBundle\Helper\FormWidgets\FormWidget;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionAdmin;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMapInterface;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;

/**
 * A tab to show permissions.
 */
class PermissionsFormWidget extends FormWidget
{
    /**
     * @var string
     */
    protected $identifier;

    /**
     * @var PermissionAdmin
     */
    protected $permissionAdmin;

    /**
     * @var PermissionMapInterface
     */
    protected $permissionMap;

    /**
     * @var HasNodeInterface
     */
    protected $page;

    /**
     * @var Node
     */
    protected $node;

    /**
     * @param HasNodeInterface       $page            The page
     * @param Node                   $node            The node
     * @param PermissionAdmin        $permissionAdmin The permission admin
     * @param PermissionMapInterface $permissionMap   The permission map
     */
    public function __construct(HasNodeInterface $page, Node $node, PermissionAdmin $permissionAdmin, PermissionMapInterface $permissionMap)
    {
        $this->page = $page;
        $this->node = $node;
        $this->permissionAdmin = $permissionAdmin;
        $this->permissionMap = $permissionMap;
    }

    /**
     * @param FormBuilderInterface $builder The form builder
     */
    public function buildForm(FormBuilderInterface $builder): void
    {
        $this->permissionAdmin->initialize($this->node, $this->permissionMap);
    }

    public function bindRequest(Request $request): void
    {
        $this->permissionAdmin->bindRequest($request);
    }

    public function persist(EntityManager $em): void
    {
    }

    /**
     * @return array
     */
    public function getFormErrors(FormView $formView): array
    {
        return [];
    }

    /**
     * @return string
     */
    public function getTemplate(): string
    {
        return '@HgabkaNode/FormWidgets/PermissionsFormWidget/widget.html.twig';
    }

    /**
     * @param string $identifier
     *
     * @return TabInterface
     */
    public function setIdentifier($identifier): static
    {
        $this->identifier = $identifier;

        return $this;
    }

    /**
     * @return string|null
     */
    public function getIdentifier(): ?string
    {
        return $this->identifier;
    }

    /**
     * @param HasNodeInterface $page
     *
     * @return PermissionTab
     */
    public function setPage(?HasNodeInterface $page): static
    {
        $this->page = $page;

        return $this;
    }

    /**
     * @return HasNodeInterface
     */
    public function getPage(): HasNodeInterface
    {
        return $this->page;
    }

    /**
     * @param PermissionAdmin $permissionAdmin
     *
     * @return PermissionTab
     */
    public function setPermissionAdmin(?PermissionAdmin $permissionAdmin): static
    {
        $this->permissionAdmin = $permissionAdmin;

        return $this;
    }

    /**
     * @return PermissionAdmin
     */
    public function getPermissionAdmin(): PermissionAdmin
    {
        return $this->permissionAdmin;
    }

    /**
     * @param PermissionMapInterface $permissionMap
     *
     * @return PermissionTab
     */
    public function setPermissionMap(?PermissionMapInterface $permissionMap): static
    {
        $this->permissionMap = $permissionMap;

        return $this;
    }

    /**
     * @return PermissionMapInterface
     */
    public function getPermissionMap(): PermissionMapInterface
    {
        return $this->permissionMap;
    }

    /**
     * @param Node $node
     *
     * @return PermissionsFormWidget
     */
    public function setNode(?Node $node): static
    {
        $this->node = $node;

        return $this;
    }

    /**
     * @return Node
     */
    public function getNode(): Node
    {
        return $this->node;
    }

    /**
     * @return array
     */
    public function getExtraParams(Request $request): array
    {
        return [];
    }
}
