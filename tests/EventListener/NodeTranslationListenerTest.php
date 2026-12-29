<?php

namespace Hgabka\NodeBundle\Tests\EventListener;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\EventListener\NodeTranslationListener;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Hgabka\UtilsBundle\Helper\SlugifierInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * @coversNothing
 */
class NodeTranslationListenerTest extends TestCase
{
    public function testThereIsNoSessionOutsideOfARequest(): void
    {
        // a console command: the request stack has no request, asking it for the session throws (Throwable is caught)
        $this->assertNull($this->session($this->listener(new RequestStack())));
    }

    public function testTheSessionOfTheRequestIsUsed(): void
    {
        $requests = new RequestStack();
        $request = new Request();
        $request->setSession($session = new Session(new MockArraySessionStorage()));
        $requests->push($request);

        $this->assertSame($session, $this->session($this->listener($requests)));
    }

    public function testAMovedNodeUpdatesEveryLanguage(): void
    {
        $hu = $this->createStub(NodeTranslation::class);
        $hu->method('getPublicNodeVersion')->willReturn($this->createStub(NodeVersion::class));
        $en = $this->createStub(NodeTranslation::class);
        $en->method('getPublicNodeVersion')->willReturn($this->createStub(NodeVersion::class));
        $node = $this->createStub(Node::class);
        $node->method('getNodeTranslations')->willReturn(new ArrayCollection([$hu, $en]));

        $uow = $this->createStub(UnitOfWork::class);
        $uow->method('getScheduledEntityUpdates')->willReturn([$node]);
        $uow->method('getEntityChangeSet')->willReturn(['parent' => [null, $this->createStub(Node::class)]]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);

        $listener = $this->listener(new RequestStack());
        $listener->onFlush(new OnFlushEventArgs($em));

        $this->assertSame([$hu, $en], new ReflectionProperty($listener, 'nodeTranslations')->getValue($listener));
    }

    public function testAUrlThatEndsWithANumberIsIncremented(): void
    {
        $increment = new ReflectionMethod(NodeTranslationListener::class, 'incrementString');

        $this->assertSame('page-v1', $increment->invoke(null, 'page'));
        $this->assertSame('page-v2', $increment->invoke(null, 'page-v1'));
        $this->assertSame('page-10', $increment->invoke(null, 'page-9'));
    }

    private function listener(RequestStack $requests): NodeTranslationListener
    {
        return new NodeTranslationListener(
            $requests,
            $this->createStub(LoggerInterface::class),
            $this->createStub(SlugifierInterface::class),
            $this->createStub(PagesConfiguration::class),
        );
    }

    private function session(NodeTranslationListener $listener): mixed
    {
        return new ReflectionMethod($listener, 'getSession')->invoke($listener);
    }
}
