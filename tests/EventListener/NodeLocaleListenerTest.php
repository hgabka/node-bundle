<?php

namespace Hgabka\NodeBundle\Tests\EventListener;

use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\EventListener\NodeLocaleListener;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * @coversNothing
 */
class NodeLocaleListenerTest extends TestCase
{
    public function testAdminRequestRemembersTheChosenLocale(): void
    {
        $request = $this->request(['nodeLocale' => 'en']);
        $this->handle($request);

        $this->assertSame('en', $request->attributes->get('nodeLocale'));
        $this->assertSame('en', $request->getSession()->get('nodeLocale'));
    }

    public function testAdminRequestUsesTheRememberedLocale(): void
    {
        $request = $this->request();
        $request->getSession()->set('nodeLocale', 'en');
        $this->handle($request);

        $this->assertSame('en', $request->attributes->get('nodeLocale'));
    }

    public function testUnknownLocaleFallsBackToTheRequestLocale(): void
    {
        $request = $this->request(['nodeLocale' => 'xx']);
        $this->handle($request);

        $this->assertSame('hu', $request->attributes->get('nodeLocale'));
    }

    public function testPublicPageDoesNotTouchTheSession(): void
    {
        $request = $this->request(['nodeLocale' => 'en'], ['_nodeTranslation' => new NodeTranslation(), 'preview' => false]);
        $this->handle($request);

        $this->assertSame('en', $request->attributes->get('nodeLocale'));
        $this->assertFalse($request->getSession()->isStarted());
    }

    public function testPreviewStillUsesTheSession(): void
    {
        $request = $this->request([], ['_nodeTranslation' => new NodeTranslation(), 'preview' => true]);
        $request->getSession()->set('nodeLocale', 'en');
        $this->handle($request);

        $this->assertSame('en', $request->attributes->get('nodeLocale'));
    }

    private function handle(Request $request): void
    {
        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);

        (new NodeLocaleListener($utils))->onKernelRequest(
            new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST),
        );
    }

    private function request(array $query = [], array $attributes = []): Request
    {
        $request = new Request($query, attributes: $attributes);
        $request->setLocale('hu');
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }
}
