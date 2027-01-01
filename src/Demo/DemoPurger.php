<?php

namespace Hgabka\NodeBundle\Demo;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Trash\NodeRemover;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\UtilsBundle\Helper\ClassLookup;
use InvalidArgumentException;
use Symfony\Component\Security\Acl\Model\MutableAclProviderInterface;

use function count;

/**
 * Removes the demo content of DemoGenerator: the pages with the internal name "demo-..." and everything that belongs
 * to them. It really removes (not "deleted" as the admin does), so the database is as it was before the demo.
 *
 * The tables of the CMS are not tied together by cascades (a page or a pagepart is pointed at by its class and id),
 * so the order is: the pageparts and their references, the page templates, the SEO, the versions, the translations
 * and the pages, the nodes from the leaves up.
 */
readonly class DemoPurger
{
    public function __construct(
        private EntityManagerInterface $em,
        private ?MutableAclProviderInterface $aclProvider = null,
        private ?DemoMedia $demoMedia = null,
    ) {
    }

    /**
     * @param null|string $runId  the run to remove; null: every demo page
     * @param bool        $dryRun only count what would be removed
     * @param bool        $media  with a clean of everything, the demo images too
     *
     * @throws ORMException
     * @throws InvalidArgumentException
     */
    public function purge(?string $runId = null, bool $dryRun = false, bool $media = true): DemoReport
    {
        $report = new DemoReport();
        $nodes = $this->nodes($runId);

        $report->add('nodes', count($nodes));
        if ([] !== $nodes) {
            $dryRun ? $this->count($nodes, $report) : $this->em->wrapInTransaction(function () use ($nodes, $report): void {
                $this->remove($nodes, $report);
            });
        }

        if ($media && null === $runId && null !== $this->demoMedia) {
            $report->add('images', $dryRun ? $this->demoMedia->count() : $this->demoMedia->remove());
        }

        return $report;
    }

    /**
     * The demo nodes and the nodes under them, the deepest first.
     *
     * @return list<Node>
     */
    private function nodes(?string $runId): array
    {
        /** @var list<Node> $roots */
        $roots = $this->em->getRepository(Node::class)->createQueryBuilder('n')
            ->where('n.internalName LIKE :prefix')
            ->setParameter('prefix', DemoOptions::prefixOf($runId) . '%')
            ->getQuery()->getResult();

        $all = [];
        $collect = static function (Node $node, int $depth) use (&$all, &$collect): void {
            $all[$node->getId()] = [$node, $depth];
            foreach ($node->getChildren() as $child) {
                $collect($child, $depth + 1);
            }
        };
        foreach ($roots as $root) {
            $collect($root, 0);
        }

        // the deepest first: a node is removed after the ones under it
        uasort($all, static fn (array $a, array $b): int => $b[1] <=> $a[1]);

        return array_values(array_map(static fn (array $entry): Node => $entry[0], $all));
    }

    /**
     * @param list<Node> $nodes
     */
    private function count(array $nodes, DemoReport $report): void
    {
        foreach ($nodes as $node) {
            foreach ($node->getNodeTranslations(true) as $translation) {
                $report->add('translations');
                foreach ($translation->getNodeVersions() as $version) {
                    $report->add('versions');
                    $page = $version->getRef($this->em);
                    if ($page instanceof HasNodeInterface) {
                        $report->add('pages');
                        $report->add('pageparts', count($this->pagePartRefs($page)));
                    }
                }
            }
        }
    }

    /**
     * @param list<Node> $nodes
     *
     * @throws ORMException
     * @throws InvalidArgumentException
     */
    private function remove(array $nodes, DemoReport $report): void
    {
        foreach (new NodeRemover($this->em, $this->aclProvider)->remove($nodes) as $what => $count) {
            $report->add($what, $count);
        }
    }

    /**
     * @return list<PagePartRef>
     */
    private function pagePartRefs(HasNodeInterface $page): array
    {
        return $this->em->getRepository(PagePartRef::class)->findBy(['pageId' => $page->getId(), 'pageEntityname' => ClassLookup::getClass($page)]);
    }
}
