<?php

namespace Hgabka\NodeBundle\Helper;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Hgabka\NodeBundle\Entity\DuplicateSubPageInterface;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\PostNodeDuplicateEvent;
use Hgabka\NodeBundle\Event\PreNodeDuplicateEvent;
use Hgabka\UtilsBundle\Helper\CloneHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use Symfony\Component\Security\Acl\Exception\AclAlreadyExistsException;
use Symfony\Component\Security\Acl\Exception\AclNotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Duplicates a page together with its whole subtree (ported from KunstmaanNodeBundle's PageCloningHelper).
 */
readonly class PageCloningHelper
{
    public function __construct(
        private EntityManagerInterface $em,
        private CloneHelper $cloneHelper,
        private AclHelper $aclHelper,
        private AuthorizationCheckerInterface $authorizationChecker,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException           when the node does not exist
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws AclAlreadyExistsException
     * @throws AclNotFoundException
     */
    public function duplicateWithChildren(int $id, string $locale, UserInterface $user, ?string $title = null): Node
    {
        $originalNode = $this->em->getRepository(Node::class)->find($id);
        if (!$originalNode instanceof Node) {
            throw new InvalidArgumentException(sprintf('Node %d does not exist', $id));
        }

        if (!$this->authorizationChecker->isGranted(PermissionMap::PERMISSION_EDIT, $originalNode)) {
            throw new AccessDeniedException();
        }

        $this->eventDispatcher->dispatch(new PreNodeDuplicateEvent($originalNode), Events::PRE_DUPLICATE_WITH_CHILDREN);

        $newPage = $this->clonePage($originalNode, $locale, $title);
        $nodeNewPage = $this->createNodeStructureForNewPage($originalNode, $newPage, $user, $locale);

        $this->eventDispatcher->dispatch(new PostNodeDuplicateEvent($originalNode, $nodeNewPage, $newPage), Events::POST_DUPLICATE_WITH_CHILDREN);

        $this->cloneChildren($originalNode, $newPage, $user, $locale);

        return $nodeNewPage;
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ORMInvalidArgumentException
     */
    public function clonePage(Node $originalNode, string $locale, ?string $title = null): HasNodeInterface
    {
        $originalRef = $originalNode->getNodeTranslation($locale, true)->getPublicNodeVersion()->getRef($this->em);

        /** @var HasNodeInterface $newPage */
        $newPage = $this->cloneHelper->deepCloneAndSave($originalRef);

        if (null !== $title && '' !== $title) {
            $newPage->setTitle($title);
        }

        // the copy lives next to the original
        $parentRef = $originalNode->getParent()->getNodeTranslation($locale, true)->getPublicNodeVersion()->getRef($this->em);
        $newPage->setParent($parentRef);

        $this->em->persist($newPage);
        $this->em->flush();

        return $newPage;
    }

    /**
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws AclAlreadyExistsException
     * @throws AclNotFoundException
     */
    private function createNodeStructureForNewPage(Node $originalNode, HasNodeInterface $newPage, UserInterface $user, string $locale): Node
    {
        $nodeNewPage = $this->em->getRepository(Node::class)->createNodeFor($newPage, $locale, $user);

        if ($newPage->isStructureNode()) {
            $nodeTranslation = $nodeNewPage->getNodeTranslation($locale, true);
            $nodeTranslation->setSlug('');
            $this->em->persist($nodeTranslation);
        }
        $this->em->flush();

        $this->aclHelper->updateAcl($originalNode, $nodeNewPage);

        return $nodeNewPage;
    }

    /**
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws AclAlreadyExistsException
     * @throws AclNotFoundException
     */
    private function cloneChildren(Node $originalNode, HasNodeInterface $newPage, UserInterface $user, string $locale): void
    {
        foreach ($originalNode->getChildren() as $originalNodeChild) {
            $originalRef = $originalNodeChild->getNodeTranslation($locale, true)?->getPublicNodeVersion()?->getRef($this->em);

            // a child without a public version in this language has nothing to copy
            if (null === $originalRef) {
                continue;
            }

            if ($originalRef instanceof DuplicateSubPageInterface && $originalRef->skipClone()) {
                continue;
            }

            $this->eventDispatcher->dispatch(new PreNodeDuplicateEvent($originalNodeChild), Events::PRE_DUPLICATE_WITH_CHILDREN);

            $newChildPage = $this->clonePage($originalNodeChild, $locale);
            $newChildPage->setParent($newPage);

            $newChildNode = $this->createNodeStructureForNewPage($originalNodeChild, $newChildPage, $user, $locale);

            $this->eventDispatcher->dispatch(new PostNodeDuplicateEvent($originalNodeChild, $newChildNode, $newChildPage), Events::POST_DUPLICATE_WITH_CHILDREN);

            $this->cloneChildren($originalNodeChild, $newChildPage, $user, $locale);
        }
    }
}
