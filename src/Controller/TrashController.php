<?php

namespace Hgabka\NodeBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\LoggerBundle\Event\LogActionEvent;
use Hgabka\MediaBundle\Usage\MediaUsage;
use Hgabka\NodeBundle\Admin\NodeAdmin;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\LinkCheck\BrokenLink;
use Hgabka\NodeBundle\LinkCheck\BrokenLinkFinder;
use Hgabka\NodeBundle\Trash\NodeRestorer;
use Hgabka\NodeBundle\Trash\NodeTrash;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * The trash of the pages. Restoring needs the right to delete, the permanent deletion the configured role.
 */
class TrashController extends AbstractController
{
    private const int PER_PAGE = 30;

    public function __construct(
        private readonly NodeAdmin $nodeAdmin,
        private readonly EntityManagerInterface $em,
        private readonly NodeTrash $trash,
        private readonly NodeRestorer $restorer,
        private readonly BrokenLinkFinder $linkFinder,
        private readonly TranslatorInterface $translator,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly string $purgeRole,
        private readonly bool $auditLog,
    ) {
    }

    #[Route('/trash', name: 'HgabkaNodeBundle_trash', methods: ['GET'])]
    public function indexAction(Request $request): Response
    {
        $this->nodeAdmin->checkAccess('delete');

        $entries = $this->trash->getEntries();
        $pages = max(1, (int) ceil(count($entries) / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));
        $broken = [] === $entries ? [] : $this->linkFinder->find();

        $rows = [];
        foreach (array_slice($entries, ($page - 1) * self::PER_PAGE, self::PER_PAGE) as $node) {
            $branch = $this->trash->getBranch($node);
            $path = [];
            for ($parent = $node->getParent(); null !== $parent; $parent = $parent->getParent()) {
                array_unshift($path, $this->getTitle($parent, $request->getLocale()));
            }
            $rows[] = [
                'node' => $node,
                'title' => $this->getTitle($node, $request->getLocale()),
                'type' => $this->getTypeName($node),
                'path' => implode(' / ', $path),
                'children' => count($branch) - 1,
                'links' => $this->findLinks($branch, $broken),
            ];
        }

        return $this->render('@HgabkaNode/Trash/list.html.twig', [
            'admin' => $this->nodeAdmin,
            'rows' => $rows,
            'page' => $page,
            'pages' => $pages,
            'total' => count($entries),
            'canPurge' => $this->isGranted($this->purgeRole),
            'hasUndated' => array_any($entries, static fn (Node $node): bool => null === $node->getDeletedAt()),
        ]);
    }

    #[Route('/trash', name: 'HgabkaNodeBundle_trash_action', methods: ['POST'])]
    public function actionAction(Request $request): RedirectResponse
    {
        $this->nodeAdmin->checkAccess('delete');
        if (!$this->isCsrfTokenValid('hg_node_trash', $request->request->getString('_token'))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }

        $action = $request->request->getString('action');
        $items = $request->request->all('items');
        $all = $request->request->has('all_elements');
        if ($request->request->has('empty_trash')) {
            [$action, $all] = ['purge', true];
        }
        // the button of a row acts on that row, whatever is ticked
        foreach (['restore', 'purge'] as $rowAction) {
            if ($request->request->has($rowAction . '_item')) {
                $action = $rowAction;
                $all = false;
                $items = [$request->request->getString($rowAction . '_item')];
            }
        }
        if ('restore' !== $action) {
            $this->denyAccessUnlessGranted($this->purgeRole);
        }

        $ids = $all
            ? array_map(static fn (Node $node): ?int => $node->getId(), $this->trash->getEntries())
            : array_values(array_map(intval(...), $items));
        if ([] === $ids) {
            $this->addFlash('sonata_flash_info', $this->translator->trans('flash_batch_empty', [], 'SonataAdminBundle'));
        }

        $done = 'restore' === $action
            ? $this->restore($ids, $request->request->has('with_children'), $request->getLocale())
            : $this->purge($ids, $request->getLocale());

        if ($done > 0) {
            $key = 'restore' === $action ? 'hg_node.trash.restored' : 'hg_node.trash.purged';
            $this->addFlash('sonata_flash_success', $this->translator->trans($key, ['%count%' => $done]));
        }

        return $this->redirectToRoute('HgabkaNodeBundle_trash');
    }

    /**
     * @param list<?int> $ids
     *
     * @return int the number of the restored pages
     */
    private function restore(array $ids, bool $withChildren, string $locale): int
    {
        $nodes = array_filter(array_map(fn (?int $id) => $this->em->find(Node::class, (int) $id), $ids));
        // from the top: restoring a page first would bring back the one above it without what was deleted with it
        usort($nodes, static fn (Node $a, Node $b): int => $a->getLevel() <=> $b->getLevel());

        $done = 0;
        foreach ($nodes as $node) {
            // an earlier one of the selection may have restored it already
            if (!$node->isDeleted()) {
                continue;
            }
            if (!$this->isGranted(PermissionMap::PERMISSION_DELETE, $node)) {
                $this->addFlash('sonata_flash_error', sprintf('%s: %s', $this->getTitle($node, $locale), $this->translator->trans('hg_node.trash.forbidden')));

                continue;
            }

            $result = $this->restorer->restore($node, $withChildren);
            $done += count($result['nodes']);
            $this->log('restore', (int) $node->getId(), $this->getTitle($node, $locale), $node);
            foreach ($result['renamed'] as $translation) {
                $this->addFlash('sonata_flash_info', $this->translator->trans('hg_node.trash.renamed', [
                    '%title%' => (string) $translation->getTitle(),
                    '%lang%' => (string) $translation->getLang(),
                    '%url%' => (string) $translation->getUrl(),
                ]));
            }
        }

        return $done;
    }

    /**
     * @param list<?int> $ids
     *
     * @return int the number of the removed pages
     */
    private function purge(array $ids, string $locale): int
    {
        $done = 0;
        foreach ($ids as $id) {
            $node = $this->em->find(Node::class, (int) $id);
            // an earlier one of the selection may have removed it already
            if (null === $node || !$node->isDeleted()) {
                continue;
            }

            $title = $this->getTitle($node, $locale);

            try {
                $done += $this->trash->purge($node);
                $this->log('purge', (int) $id, $title, null);
            } catch (RuntimeException $e) {
                $this->addFlash('sonata_flash_error', sprintf('%s: %s', $title, $this->translator->trans($e->getMessage())));
            } catch (Throwable $e) {
                // the transaction is rolled back and the entity manager is closed: nothing more can be done now
                $this->addFlash('sonata_flash_error', sprintf('%s: %s', $title, $e->getMessage()));

                break;
            }
        }

        return $done;
    }

    private function getTitle(Node $node, string $locale): string
    {
        $translation = $node->getNodeTranslation($locale, true) ?? ($node->getNodeTranslations(true)->first() ?: null);

        return (string) ($translation?->getTitle() ?: '#' . $node->getId());
    }

    private function getTypeName(Node $node): string
    {
        $class = (string) $node->getRefEntityName();
        $position = strrpos($class, '\\');

        return false === $position ? $class : substr($class, $position + 1);
    }

    /**
     * @param list<Node>       $branch
     * @param list<BrokenLink> $broken
     *
     * @return list<MediaUsage> the places with a link to a page of the branch
     */
    private function findLinks(array $branch, array $broken): array
    {
        $tokens = [];
        $urls = [];
        foreach ($branch as $node) {
            foreach ($node->getNodeTranslations(true) as $translation) {
                $tokens[] = 'NT' . $translation->getId() . ']';
                if ('' !== (string) $translation->getUrl()) {
                    $urls[] = '/' . $translation->getUrl();
                }
            }
        }

        $places = [];
        foreach ($broken as $link) {
            $path = (string) preg_replace('/[?#].*$/', '', $link->link);
            $found = array_any($tokens, static fn (string $token): bool => str_ends_with($link->link, $token) || str_contains($link->link, '[' . $token) || str_contains($link->link, ':' . $token))
                || array_any($urls, static fn (string $url): bool => str_ends_with($path, $url));
            if ($found) {
                $places[$link->place->type . '|' . $link->place->label . '|' . $link->place->url] = $link->place;
            }
        }

        return array_values($places);
    }

    /**
     * Into the audit log of the logger bundle, if the pages are logged there.
     */
    private function log(string $action, int $id, string $title, ?Node $node): void
    {
        if (!$this->auditLog || !class_exists(LogActionEvent::class)) {
            return;
        }

        $event = new LogActionEvent();
        $event
            ->setType('hg_node.audit.' . $action)
            ->setParameters(['%title%' => $title, '%id%' => $id])
            ->setLogRequestData(false)
        ;
        if (null !== $node) {
            $event->setObject($node);
        }
        $this->dispatcher->dispatch($event, LogActionEvent::EVENT_LOG);
    }
}
