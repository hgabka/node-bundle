<?php

namespace Hgabka\NodeBundle\Helper\NodeAdmin;

use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersionLock;
use Hgabka\NodeBundle\Repository\NodeVersionLockRepository;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function count;

readonly class NodeVersionLockHelper
{
    public function __construct(private ParameterBagInterface $params, private EntityManagerInterface $objectManager)
    {
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws DateMalformedStringException
     */
    public function isNodeVersionLocked(UserInterface $user, NodeTranslation $nodeTranslation, bool $isPublicNodeVersion): bool
    {
        if ($this->params->get('hg_node.lock_enabled')) {
            $this->removeExpiredLocks($nodeTranslation);
            $this->createNodeVersionLock($user, $nodeTranslation, $isPublicNodeVersion); // refresh lock
            $locks = $this->getNodeVersionLocksByNodeTranslation($nodeTranslation, $isPublicNodeVersion, $user);

            return count($locks) ? true : false;
        }

        return false;
    }

    /**
     * @throws DateMalformedStringException
     * @throws ParameterNotFoundException
     *
     * @return null|list<null|string>
     */
    public function getUsersWithNodeVersionLock(NodeTranslation $nodeTranslation, bool $isPublicNodeVersion, ?UserInterface $userToExclude = null): ?array
    {
        return array_reduce(
            $this->getNodeVersionLocksByNodeTranslation($nodeTranslation, $isPublicNodeVersion, $userToExclude),
            static function ($return, NodeVersionLock $item) {
                $return[] = $item->getOwner();

                return $return;
            },
            []
        );
    }

    /**
     * @throws DateMalformedStringException
     * @throws ParameterNotFoundException
     */
    protected function removeExpiredLocks(NodeTranslation $nodeTranslation): void
    {
        $locks = $this->objectManager->getRepository(NodeVersionLock::class)->getExpiredLocks($nodeTranslation, $this->getLockThreshold());
        foreach ($locks as $lock) {
            $this->objectManager->remove($lock);
        }
    }

    /**
     * When editing the node, create a new node translation lock.
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    protected function createNodeVersionLock(UserInterface $user, NodeTranslation $nodeTranslation, bool $isPublicVersion): void
    {
        $lock = $this->objectManager->getRepository(NodeVersionLock::class)->findOneBy([
            'owner' => $user->getUserIdentifier(),
            'nodeTranslation' => $nodeTranslation,
            'publicVersion' => $isPublicVersion,
        ]);
        if (!$lock) {
            $lock = new NodeVersionLock();
        }
        $lock->setOwner($user->getUserIdentifier());
        $lock->setNodeTranslation($nodeTranslation);
        $lock->setPublicVersion($isPublicVersion);
        $lock->setCreatedAt(new DateTimeImmutable());

        $this->objectManager->persist($lock);
        $this->objectManager->flush();
    }

    /**
     * When editing a node, check if there is a lock for this node translation.
     *
     * @throws DateMalformedStringException
     * @throws ParameterNotFoundException
     *
     * @return NodeVersionLock[]
     */
    protected function getNodeVersionLocksByNodeTranslation(NodeTranslation $nodeTranslation, ?bool $isPublicVersion, ?UserInterface $userToExclude = null): array
    {
        /** @var NodeVersionLockRepository $objectRepository */
        $objectRepository = $this->objectManager->getRepository(NodeVersionLock::class);

        return $objectRepository->getLocksForNodeTranslation($nodeTranslation, $isPublicVersion, $this->getLockThreshold(), $userToExclude);
    }

    /**
     * @throws ParameterNotFoundException
     */
    private function getLockThreshold(): ?int
    {
        $threshold = $this->params->get('hg_node.lock_threshold');

        return is_numeric($threshold) ? (int) $threshold : null;
    }
}
