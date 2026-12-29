<?php

namespace Hgabka\NodeBundle\Tests\EventListener;

use Hgabka\LoggerBundle\Event\LogActionEvent;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\NodeEvent;
use Hgabka\NodeBundle\EventListener\AuditLogSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @coversNothing
 */
class AuditLogSubscriberTest extends TestCase
{
    /** @var list<LogActionEvent> */
    private array $logged = [];

    public function testUserActionIsLoggedOnTheNodeWithoutRequestData(): void
    {
        $event = $this->event();
        $this->dispatcher()->dispatch($event, Events::POST_PUBLISH);

        $this->assertCount(1, $this->logged);
        $this->assertSame('hg_node.audit.publish', $this->logged[0]->getType());
        $this->assertSame(['%title%' => 'Kapcsolat', '%id%' => 7, '%lang%' => 'hu'], $this->logged[0]->getParameters());
        $this->assertSame($event->getNode(), $this->logged[0]->getObject());
        $this->assertFalse($this->logged[0]->getLogRequestData());
    }

    public function testAutomaticVersionsAreNotLogged(): void
    {
        $dispatcher = $this->dispatcher();
        $dispatcher->dispatch($this->event(), Events::CREATE_DRAFT_VERSION);
        $dispatcher->dispatch($this->event(), Events::CREATE_PUBLIC_VERSION);

        $this->assertSame([], $this->logged);
    }

    public function testReorderingIsLoggedOnce(): void
    {
        $dispatcher = $this->dispatcher(new Request(attributes: ['_route' => 'HgabkaNodeBundle_nodes_reorder']));
        $dispatcher->dispatch($this->event(), Events::POST_PERSIST);
        $dispatcher->dispatch($this->event(), Events::POST_PERSIST);

        $this->assertCount(1, $this->logged);
        $this->assertSame('hg_node.audit.reorder', $this->logged[0]->getType());
    }

    private function dispatcher(?Request $request = null): EventDispatcher
    {
        $requestStack = new RequestStack();
        if ($request) {
            $requestStack->push($request);
        }

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(LogActionEvent::EVENT_LOG, function (LogActionEvent $event): void {
            $this->logged[] = $event;
        });
        $dispatcher->addSubscriber(new AuditLogSubscriber($dispatcher, $requestStack));

        return $dispatcher;
    }

    private function event(): NodeEvent
    {
        $node = $this->createStub(Node::class);
        $node->method('getId')->willReturn(7);
        $translation = $this->createStub(NodeTranslation::class);
        $translation->method('getTitle')->willReturn('Kapcsolat');
        $translation->method('getLang')->willReturn('hu');

        return new NodeEvent($node, $translation, $this->createStub(NodeVersion::class), $this->createStub(HasNodeInterface::class));
    }
}
