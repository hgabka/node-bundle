<?php

namespace Hgabka\NodeBundle\Trash;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\NodeBundle\Entity\Node;
use InvalidArgumentException;
use RuntimeException;

/**
 * The deleted pages. An entry is the top of what was deleted together.
 */
readonly class NodeTrash
{
    public function __construct(
        private EntityManagerInterface $em,
        private NodeRemover $remover,
    ) {
    }

    /**
     * @return list<Node> the latest deleted first
     */
    public function getEntries(): array
    {
        $deleted = $this->em->getRepository(Node::class)->findBy(['deleted' => true], ['deletedAt' => 'DESC', 'lft' => 'ASC']);

        return array_values(array_filter($deleted, fn (Node $node): bool => !$this->isPartOfItsParent($node)));
    }

    /**
     * @return list<Node> the node and what was deleted together with it, from the top
     */
    public function getBranch(Node $node): array
    {
        $branch = [$node];
        foreach ($this->getChildren($node) as $child) {
            if ($child->isDeleted() && $this->isPartOfItsParent($child)) {
                array_push($branch, ...$this->getBranch($child));
            }
        }

        return $branch;
    }

    /**
     * @return list<Node> the node and everything under it, from the top, whenever it was deleted
     */
    public function getSubtree(Node $node): array
    {
        $subtree = [$node];
        foreach ($this->getChildren($node) as $child) {
            array_push($subtree, ...$this->getSubtree($child));
        }

        return $subtree;
    }

    /**
     * Deletes the page and everything under it for good.
     *
     * @throws ORMException
     * @throws InvalidArgumentException
     * @throws RuntimeException         when a page under it is not deleted, or the code refers to one by its name
     *
     * @return int the number of the removed pages
     */
    public function purge(Node $node): int
    {
        $subtree = $this->getSubtree($node);
        foreach ($subtree as $member) {
            if (!$member->isDeleted()) {
                throw new RuntimeException('hg_node.trash.not_deleted');
            }
            if (!empty($member->getInternalName())) {
                throw new RuntimeException('hg_node.trash.internal_name');
            }
        }

        $this->em->wrapInTransaction(fn () => $this->remover->remove(array_reverse($subtree)));

        return count($subtree);
    }

    /**
     * Whether it went to the trash with its parent. The ones deleted before the time was stored stand alone.
     */
    private function isPartOfItsParent(Node $node): bool
    {
        $parent = $node->getParent();

        return null !== $parent && $parent->isDeleted() && null !== $node->getDeletedAt()
            && $node->getDeletedAt()->getTimestamp() === $parent->getDeletedAt()?->getTimestamp();
    }

    /**
     * @return list<Node> the deleted ones too, which Node::getChildren() leaves out
     */
    private function getChildren(Node $node): array
    {
        return $this->em->getRepository(Node::class)->findBy(['parent' => $node], ['lft' => 'ASC']);
    }
}
