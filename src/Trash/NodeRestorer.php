<?php

namespace Hgabka\NodeBundle\Trash;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\QueuedNodeTranslationAction;
use Hgabka\NodeBundle\Helper\PagesConfiguration;

/**
 * Brings pages back from the trash. They come back offline: publishing them is a decision of its own.
 */
readonly class NodeRestorer
{
    public function __construct(
        private EntityManagerInterface $em,
        private NodeTrash $trash,
        private PagesConfiguration $pagesConfiguration,
    ) {
    }

    /**
     * The page, what was deleted together with it, and the deleted pages above it (without their other content).
     *
     * @param bool $withChildren for a page deleted before the time was stored: everything under it too
     *
     * @return array{nodes: list<Node>, renamed: list<NodeTranslation>} renamed: those whose address has become taken
     */
    public function restore(Node $node, bool $withChildren = false): array
    {
        $nodes = [];
        for ($parent = $node->getParent(); null !== $parent && $parent->isDeleted(); $parent = $parent->getParent()) {
            array_unshift($nodes, $parent);
        }
        $branch = null === $node->getDeletedAt() && $withChildren
            ? array_filter($this->trash->getSubtree($node), static fn (Node $member): bool => $member->isDeleted())
            : $this->trash->getBranch($node);
        array_push($nodes, ...array_values($branch));

        $translations = [];
        foreach ($nodes as $member) {
            $member->setDeleted(false);
            $this->em->persist($member);
            foreach ($this->em->getRepository(NodeTranslation::class)->findBy(['node' => $member]) as $translation) {
                $translation->setOnline(false);
                $this->em->persist($translation);
                $translations[] = $translation;
                // a publishing scheduled before the deletion must not bring it online
                foreach ($this->em->getRepository(QueuedNodeTranslationAction::class)->findBy(['nodeTranslation' => $translation]) as $action) {
                    $this->em->remove($action);
                }
            }
        }
        $this->em->flush();

        return ['nodes' => $nodes, 'renamed' => $this->makeAddressesUnique($translations)];
    }

    /**
     * Another page may have taken the address in the meantime.
     *
     * @param list<NodeTranslation> $translations from the top of the tree
     *
     * @return list<NodeTranslation>
     */
    private function makeAddressesUnique(array $translations): array
    {
        $repository = $this->em->getRepository(NodeTranslation::class);
        $renamed = [];
        foreach ($translations as $translation) {
            $slug = (string) $translation->getSlug();
            if ('' === $slug || $this->isStructureNode($translation)) {
                continue;
            }

            for ($number = 2;; ++$number) {
                $others = $repository->getAllNodeTranslationsForUrl($translation->getFullSlug(), $translation->getLang(), false, $translation);
                if (!array_any($others, fn (NodeTranslation $other): bool => !$this->isStructureNode($other))) {
                    break;
                }
                $translation->setSlug($slug . '-' . $number);
            }
            if ($translation->getSlug() !== $slug) {
                $renamed[] = $translation;
            }

            $translation->setUrl($translation->getFullSlug());
            $this->em->persist($translation);
            $this->em->flush();
        }

        return $renamed;
    }

    private function isStructureNode(NodeTranslation $translation): bool
    {
        $class = $translation->getPublicNodeVersion()?->getRefEntityName();

        return null !== $class && $this->pagesConfiguration->isStructureNode($class);
    }
}
