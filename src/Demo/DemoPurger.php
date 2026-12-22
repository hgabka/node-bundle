<?php

namespace Hgabka\NodeBundle\Demo;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Entity\NodeVersionLock;
use Hgabka\NodeBundle\Entity\QueuedNodeTranslationAction;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\PagePartBundle\Entity\PageTemplateConfiguration;
use Hgabka\SeoBundle\Entity\Seo;
use Hgabka\UtilsBundle\Helper\ClassLookup;
use InvalidArgumentException;
use Symfony\Component\Security\Acl\Domain\ObjectIdentity;
use Symfony\Component\Security\Acl\Exception\AclNotFoundException;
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
     * @throws UniqueConstraintViolationException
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
     * @throws UniqueConstraintViolationException
     * @throws InvalidArgumentException
     */
    private function remove(array $nodes, DemoReport $report): void
    {
        $translations = [];
        $versions = [];
        $pages = [];
        foreach ($nodes as $node) {
            foreach ($node->getNodeTranslations(true) as $translation) {
                $translations[] = $translation;
                foreach ($translation->getNodeVersions() as $version) {
                    $versions[] = $version;
                    $page = $version->getRef($this->em);
                    if ($page instanceof HasNodeInterface) {
                        $pages[ClassLookup::getClass($page) . '#' . $page->getId()] = $page;
                    }
                }
            }
        }

        foreach ($pages as $page) {
            $this->removePageContent($page, $report);
        }
        $this->em->flush();

        // The translations and the versions point at each other: free them first. A bulk update (DQL) does it: these
        // entities are tracked explicitly (a plain change is not saved without a persist()), and a normal update of a
        // translation sets the listeners of the node bundle off, which expect a public version.
        $this->em->createQuery('UPDATE ' . NodeTranslation::class . ' t SET t.publicNodeVersion = NULL WHERE t.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (NodeTranslation $translation): ?int => $translation->getId(), $translations))
            ->execute();
        $this->em->createQuery('UPDATE ' . NodeVersion::class . ' v SET v.origin = NULL WHERE v.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (NodeVersion $version): ?int => $version->getId(), $versions))
            ->execute();

        foreach ($translations as $translation) {
            foreach ($this->em->getRepository(NodeVersionLock::class)->findBy(['nodeTranslation' => $translation]) as $lock) {
                $this->em->remove($lock);
            }
            foreach ($this->em->getRepository(QueuedNodeTranslationAction::class)->findBy(['nodeTranslation' => $translation]) as $action) {
                $this->em->remove($action);
            }
        }
        foreach ($versions as $version) {
            $this->em->remove($version);
        }
        $this->em->flush();
        $report->add('versions', count($versions));

        foreach ($translations as $translation) {
            $this->em->remove($translation);
        }
        foreach ($pages as $page) {
            $this->em->remove($page);
        }
        $this->em->flush();
        $report->add('translations', count($translations));
        $report->add('pages', count($pages));

        // the nodes from the leaves up, a level at a time (a node is held by the one above it)
        foreach ($nodes as $node) {
            $this->removeAcl($node);
            $this->em->remove($node);
            $this->em->flush();
        }
    }

    private function removePageContent(HasNodeInterface $page, DemoReport $report): void
    {
        foreach ($this->pagePartRefs($page) as $ref) {
            $class = $ref->getPagePartEntityname();
            $pagePart = null !== $class && class_exists($class) ? $this->em->find($class, $ref->getPagePartId()) : null;
            if (null !== $pagePart) {
                $this->em->remove($pagePart);
            }
            $this->em->remove($ref);
            $report->add('pageparts');
        }

        $template = $this->em->getRepository(PageTemplateConfiguration::class)->findOneBy(['pageId' => $page->getId(), 'pageEntityName' => ClassLookup::getClass($page)]);
        if (null !== $template) {
            $this->em->remove($template);
        }

        $seo = $this->em->getRepository(Seo::class)->findOneBy(['refId' => $page->getId(), 'refEntityName' => ClassLookup::getClass($page)]);
        if (null !== $seo) {
            $this->em->remove($seo);
            $report->add('seo');
        }
    }

    /**
     * @return list<PagePartRef>
     */
    private function pagePartRefs(HasNodeInterface $page): array
    {
        return $this->em->getRepository(PagePartRef::class)->findBy(['pageId' => $page->getId(), 'pageEntityname' => ClassLookup::getClass($page)]);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function removeAcl(Node $node): void
    {
        if (null === $this->aclProvider) {
            return;
        }

        try {
            $this->aclProvider->deleteAcl(new ObjectIdentity((string) $node->getId(), ClassLookup::getClass($node)));
        } catch (AclNotFoundException) {
            // there was none
        }
    }
}
