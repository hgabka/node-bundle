<?php

namespace Hgabka\NodeBundle\Trash;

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
use Hgabka\UtilsBundle\Entity\AclChangeset;
use Hgabka\UtilsBundle\Helper\ClassLookup;
use InvalidArgumentException;
use Symfony\Component\Security\Acl\Domain\ObjectIdentity;
use Symfony\Component\Security\Acl\Exception\AclNotFoundException;
use Symfony\Component\Security\Acl\Model\MutableAclProviderInterface;

/**
 * Really removes nodes with everything that belongs to them: there is no way back.
 *
 * The tables of the CMS are not tied together by cascades (a page or a pagepart is pointed at by its class and id),
 * so the order is: the pageparts and their references, the page templates, the SEO, the versions, the translations
 * and the pages, the nodes from the leaves up. To be called in a transaction.
 */
class NodeRemover
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ?MutableAclProviderInterface $aclProvider = null,
    ) {
    }

    /**
     * @param list<Node> $nodes the deepest first; every node under them has to be among them
     *
     * @throws ORMException
     * @throws InvalidArgumentException
     *
     * @return array{translations: int, versions: int, pages: int, pageparts: int, seo: int}
     */
    public function remove(array $nodes): array
    {
        $counts = ['translations' => 0, 'versions' => 0, 'pages' => 0, 'pageparts' => 0, 'seo' => 0];
        $translations = [];
        $versions = [];
        foreach ($nodes as $node) {
            // from the database: the collection of a node may be stale
            foreach ($this->em->getRepository(NodeTranslation::class)->findBy(['node' => $node]) as $translation) {
                $translations[] = $translation;
                foreach ($this->em->getRepository(NodeVersion::class)->findBy(['nodeTranslation' => $translation]) as $version) {
                    $versions[] = $version;
                }
            }
        }
        $versionIds = array_map(static fn (NodeVersion $version): ?int => $version->getId(), $versions);

        $pages = [];
        foreach ($versions as $version) {
            $page = $version->getRef($this->em);
            // a page a version of another node shows too has to stay
            if ($page instanceof HasNodeInterface && !$this->isShared($version, $versionIds)) {
                $pages[ClassLookup::getClass($page) . '#' . $page->getId()] = $page;
            }
        }

        foreach ($pages as $page) {
            $this->removePageContent($page, $counts);
        }
        $this->em->flush();

        // The translations and the versions point at each other: free them first. A bulk update (DQL) does it: these
        // entities are tracked explicitly (a plain change is not saved without a persist()), and a normal update of a
        // translation sets the listeners of the node bundle off, which expect a public version.
        if ([] !== $translations) {
            $this->em->createQuery('UPDATE ' . NodeTranslation::class . ' t SET t.publicNodeVersion = NULL WHERE t.id IN (:ids)')
                ->setParameter('ids', array_map(static fn (NodeTranslation $translation): ?int => $translation->getId(), $translations))
                ->execute();
        }
        if ([] !== $versionIds) {
            // the versions of other pages may have been copied from these
            $this->em->createQuery('UPDATE ' . NodeVersion::class . ' v SET v.origin = NULL WHERE v.id IN (:ids) OR v.origin IN (:ids)')
                ->setParameter('ids', $versionIds)
                ->execute();
        }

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

        foreach ($translations as $translation) {
            $this->em->remove($translation);
        }
        foreach ($pages as $page) {
            $this->em->remove($page);
        }
        $this->em->flush();

        // the nodes from the leaves up, one at a time (a node is held by the one above it)
        foreach ($nodes as $node) {
            $this->removeAcl($node);
            // the removals before have moved the places in the tree
            $this->em->refresh($node);
            $this->em->remove($node);
            $this->em->flush();
        }

        $counts['versions'] = count($versions);
        $counts['translations'] = count($translations);
        $counts['pages'] = count($pages);

        return $counts;
    }

    /**
     * @param list<?int> $versionIds the versions being removed
     */
    private function isShared(NodeVersion $version, array $versionIds): bool
    {
        $users = $this->em->getRepository(NodeVersion::class)->findBy(['refId' => $version->getRefId(), 'refEntityName' => $version->getRefEntityName()]);

        return array_any($users, static fn (NodeVersion $user): bool => !in_array($user->getId(), $versionIds, true));
    }

    /**
     * @param array{translations: int, versions: int, pages: int, pageparts: int, seo: int} $counts
     */
    private function removePageContent(HasNodeInterface $page, array &$counts): void
    {
        $criteria = ['pageId' => $page->getId(), 'pageEntityname' => ClassLookup::getClass($page)];
        foreach ($this->em->getRepository(PagePartRef::class)->findBy($criteria) as $ref) {
            $class = $ref->getPagePartEntityname();
            $pagePart = null !== $class && class_exists($class) ? $this->em->find($class, $ref->getPagePartId()) : null;
            if (null !== $pagePart) {
                $this->em->remove($pagePart);
            }
            $this->em->remove($ref);
            ++$counts['pageparts'];
        }

        $template = $this->em->getRepository(PageTemplateConfiguration::class)->findOneBy(['pageId' => $page->getId(), 'pageEntityName' => ClassLookup::getClass($page)]);
        if (null !== $template) {
            $this->em->remove($template);
        }

        $seo = $this->em->getRepository(Seo::class)->findOneBy(['refId' => $page->getId(), 'refEntityName' => ClassLookup::getClass($page)]);
        if (null !== $seo) {
            $this->em->remove($seo);
            ++$counts['seo'];
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function removeAcl(Node $node): void
    {
        $this->em->createQuery('DELETE FROM ' . AclChangeset::class . ' c WHERE c.refId = :id AND c.refEntityName = :class')
            ->setParameter('id', $node->getId())
            ->setParameter('class', ClassLookup::getClass($node))
            ->execute();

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
