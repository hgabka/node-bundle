<?php

namespace Hgabka\NodeBundle\Tests\EventListener;

use Hgabka\NodeBundle\EventListener\NodeTranslationListener;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\SlugifierInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class NodeTranslationListenerTest extends TestCase
{
    private function listener(RequestStack $requests): NodeTranslationListener
    {
        return new NodeTranslationListener(
            $requests,
            $this->createStub(LoggerInterface::class),
            $this->createStub(SlugifierInterface::class),
            $this->createStub(HgabkaUtils::class),
            $this->createStub(PagesConfiguration::class),
        );
    }

    private function session(NodeTranslationListener $listener): mixed
    {
        return (new \ReflectionMethod($listener, 'getSession'))->invoke($listener);
    }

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

    public function testAUrlThatEndsWithANumberIsIncremented(): void
    {
        $increment = new \ReflectionMethod(NodeTranslationListener::class, 'incrementString');

        $this->assertSame('page-v1', $increment->invoke(null, 'page'));
        $this->assertSame('page-v2', $increment->invoke(null, 'page-v1'));
        $this->assertSame('page-10', $increment->invoke(null, 'page-9'));
    }
}
