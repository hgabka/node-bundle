<?php

namespace Hgabka\NodeBundle\Helper\Services;

use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\MaskBuilder;
use LogicException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\Security\Acl\Domain\RoleSecurityIdentity;
use Symfony\Component\Security\Acl\Exception\AclAlreadyExistsException;
use Symfony\Component\Security\Acl\Exception\AclNotFoundException;
use Symfony\Component\Security\Acl\Model\MutableAclProviderInterface;
use Symfony\Component\Security\Acl\Model\ObjectIdentityRetrievalStrategyInterface;

/**
 * Service to add the correct permissions to new HasNodeInterface objects.
 */
class ACLPermissionCreatorService
{
    protected ?MutableAclProviderInterface $aclProvider = null;

    protected ?ObjectIdentityRetrievalStrategyInterface $oidStrategy = null;

    protected ?string $publicAccessRole = null;

    public function setAclProvider(MutableAclProviderInterface $aclProvider): void
    {
        $this->aclProvider = $aclProvider;
    }

    public function setObjectIdentityRetrievalStrategy(ObjectIdentityRetrievalStrategyInterface $oidStrategy): void
    {
        $this->oidStrategy = $oidStrategy;
    }

    public function setPublicAccessRole(string $publicAccessRole): self
    {
        $this->publicAccessRole = $publicAccessRole;

        return $this;
    }

    /**
     * Sets the Container. This is still here for backwards compatibility.
     * The ContainerAwareInterface has been removed so the container won't be injected automatically.
     * This function is just there for code that calls it manually.
     *
     * @param ContainerInterface $container a ContainerInterface instance
     *
     * @api
     *
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function setContainer(?ContainerInterface $container = null): void
    {
        $aclProvider = $container?->get('security.acl.provider');
        if ($aclProvider instanceof MutableAclProviderInterface) {
            $this->setAclProvider($aclProvider);
        }
        $oidStrategy = $container?->get('security.acl.object_identity_retrieval_strategy');
        if ($oidStrategy instanceof ObjectIdentityRetrievalStrategyInterface) {
            $this->setObjectIdentityRetrievalStrategy($oidStrategy);
        }
    }

    /**
     * Create ACL permissions for an object.
     *
     * @throws LogicException            when the ACL provider or the object identity retrieval strategy was not set
     * @throws AclAlreadyExistsException
     */
    public function createPermission(object $object): void
    {
        $aclProvider = $this->aclProvider;

        $oidStrategy = $this->oidStrategy;
        if (null === $aclProvider || null === $oidStrategy) {
            throw new LogicException('The ACL provider and the object identity retrieval strategy are needed to create permissions');
        }

        $objectIdentity = $oidStrategy->getObjectIdentity($object);

        try {
            $aclProvider->deleteAcl($objectIdentity);
        } catch (AclNotFoundException) {
            // Don't fail when the ACL didn't exist yet.
        }
        $acl = $aclProvider->createAcl($objectIdentity);

        $securityIdentity = new RoleSecurityIdentity((string) $this->publicAccessRole);
        $acl->insertObjectAce($securityIdentity, MaskBuilder::MASK_VIEW);

        $securityIdentity = new RoleSecurityIdentity('ROLE_ADMIN');
        $acl->insertObjectAce(
            $securityIdentity,
            MaskBuilder::MASK_VIEW | MaskBuilder::MASK_EDIT | MaskBuilder::MASK_DELETE | MaskBuilder::MASK_PUBLISH | MaskBuilder::MASK_UNPUBLISH
        );

        $securityIdentity = new RoleSecurityIdentity('ROLE_SUPER_ADMIN');
        $acl->insertObjectAce($securityIdentity, MaskBuilder::MASK_IDDQD);
        $aclProvider->updateAcl($acl);
    }
}
