<?php

namespace Hgabka\NodeBundle\EventListener;

use Hgabka\LoggerBundle\Event\LogActionEvent;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\NodeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Writes what was done with the pages into the action log of hgabka/logger-bundle (hgabka_node.audit_log).
 *
 * The automatically made versions are not logged, only what a user (or the scheduled publishing) did.
 */
class AuditLogSubscriber implements EventSubscriberInterface
{
    private const string REORDER_ROUTE = 'HgabkaNodeBundle_nodes_reorder';

    private const string REORDER_LOGGED = '_hgabka_node_reorder_logged';

    public function __construct(private readonly EventDispatcherInterface $dispatcher, private readonly RequestStack $requestStack)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Events::ADD_NODE => 'onAdd',
            Events::ADD_EMPTY_PAGE_TRANSLATION => 'onAddTranslation',
            Events::COPY_PAGE_TRANSLATION => 'onCopyTranslation',
            Events::RECOPY_PAGE_TRANSLATION => 'onRecopyTranslation',
            Events::POST_PERSIST => 'onUpdate',
            Events::REVERT => 'onRevert',
            Events::POST_PUBLISH => 'onPublish',
            Events::POST_UNPUBLISH => 'onUnpublish',
            Events::POST_DELETE => 'onDelete',
        ];
    }

    public function onAdd(NodeEvent $event): void
    {
        $this->log('add', $event);
    }

    public function onAddTranslation(NodeEvent $event): void
    {
        $this->log('add_translation', $event);
    }

    public function onCopyTranslation(NodeEvent $event): void
    {
        $this->log('copy_translation', $event);
    }

    public function onRecopyTranslation(NodeEvent $event): void
    {
        $this->log('recopy_translation', $event);
    }

    public function onUpdate(NodeEvent $event): void
    {
        $request = $this->requestStack->getCurrentRequest();

        // reordering saves every sibling: one row says it
        if (self::REORDER_ROUTE === $request?->attributes->get('_route')) {
            if (!$request->attributes->has(self::REORDER_LOGGED)) {
                $request->attributes->set(self::REORDER_LOGGED, true);
                $this->log('reorder', $event);
            }

            return;
        }

        $this->log('update', $event);
    }

    public function onRevert(NodeEvent $event): void
    {
        $this->log('revert', $event);
    }

    public function onPublish(NodeEvent $event): void
    {
        $this->log('publish', $event);
    }

    public function onUnpublish(NodeEvent $event): void
    {
        $this->log('unpublish', $event);
    }

    public function onDelete(NodeEvent $event): void
    {
        $this->log('delete', $event);
    }

    private function log(string $action, NodeEvent $event): void
    {
        $logEvent = new LogActionEvent();
        $logEvent
            ->setType('hg_node.audit.' . $action)
            ->setParameters([
                '%title%' => (string) $event->getNodeTranslation()->getTitle(),
                '%id%' => $event->getNode()->getId(),
                '%lang%' => $event->getNodeTranslation()->getLang(),
            ])
            // the node is the same for every language and version of the page
            ->setObject($event->getNode())
            // the POST of a page is its whole content, and the node versions keep that anyway
            ->setLogRequestData(false)
        ;

        $this->dispatcher->dispatch($logEvent, LogActionEvent::EVENT_LOG);
    }
}
