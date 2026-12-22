<?php

namespace Hgabka\NodeBundle\Helper\FormWidgets;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\UtilsBundle\Helper\FormWidgets\FormWidget;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionAdmin;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMapInterface;
use InvalidArgumentException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Acl\Exception\AclAlreadyExistsException;

/**
 * A tab to show permissions.
 */
class PermissionsFormWidget extends FormWidget
{
    /**
     * @var null|string
     */
    protected mixed $identifier = null;

    protected ?PermissionAdmin $permissionAdmin = null;

    protected ?PermissionMapInterface $permissionMap = null;

    protected ?HasNodeInterface $page = null;

    protected ?Node $node = null;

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

    /**
     * @throws AclAlreadyExistsException
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function bindRequest(Request $request): void
    {
        $this->permissionAdmin->bindRequest($request);
    }

    public function persist(EntityManager $em): void
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function getFormErrors(FormView $formView): array
    {
        return [];
    }

    public function getTemplate(): string
    {
        return '@HgabkaNode/FormWidgets/PermissionsFormWidget/widget.html.twig';
    }

    public function setIdentifier(string $identifier): static
    {
        $this->identifier = $identifier;

        return $this;
    }

    public function getIdentifier(): ?string
    {
        return $this->identifier;
    }

    public function setPage(?HasNodeInterface $page): static
    {
        $this->page = $page;

        return $this;
    }

    public function getPage(): HasNodeInterface
    {
        return $this->page;
    }

    public function setPermissionAdmin(?PermissionAdmin $permissionAdmin): static
    {
        $this->permissionAdmin = $permissionAdmin;

        return $this;
    }

    public function getPermissionAdmin(): PermissionAdmin
    {
        return $this->permissionAdmin;
    }

    public function setPermissionMap(?PermissionMapInterface $permissionMap): static
    {
        $this->permissionMap = $permissionMap;

        return $this;
    }

    public function getPermissionMap(): PermissionMapInterface
    {
        return $this->permissionMap;
    }

    public function setNode(?Node $node): static
    {
        $this->node = $node;

        return $this;
    }

    public function getNode(): Node
    {
        return $this->node;
    }

    /**
     * @return array<string, mixed>
     */
    public function getExtraParams(Request $request): array
    {
        return [];
    }
}
