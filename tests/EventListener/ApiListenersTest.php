<?php

namespace Hgabka\NodeBundle\Tests\EventListener;

use Hgabka\NodeBundle\EventListener\ApiExceptionListener;
use Hgabka\NodeBundle\EventListener\ApiResponseListener;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Throwable;

/**
 * @coversNothing
 */
class ApiListenersTest extends TestCase
{
    public function testApiExceptionsBecomeJson(): void
    {
        $event = $this->exceptionEvent($this->request('hgabka_node_api_page'), new NotFoundHttpException('No page found'));

        (new ApiExceptionListener())($event);

        $this->assertSame(404, $event->getResponse()->getStatusCode());
        $this->assertSame(['error' => 'No page found', 'status' => 404], json_decode($event->getResponse()->getContent(), true));
    }

    public function testServerErrorsDoNotLeakTheMessage(): void
    {
        $event = $this->exceptionEvent($this->request('hgabka_node_api_nodes'), new RuntimeException('SQL secret'));

        (new ApiExceptionListener())($event);

        $this->assertSame(500, $event->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('secret', $event->getResponse()->getContent());
    }

    public function testOtherRoutesKeepTheirErrorPages(): void
    {
        $event = $this->exceptionEvent($this->request('some_page'), new NotFoundHttpException());

        (new ApiExceptionListener())($event);

        $this->assertNull($event->getResponse());
    }

    public function testCookiesAreStrippedFromApiResponsesOnly(): void
    {
        $kernel = $this->createStub(HttpKernelInterface::class);

        $api = new Response();
        $api->headers->setCookie(new Cookie('PHPSESSID', 'x'));
        (new ApiResponseListener())(new ResponseEvent($kernel, $this->request('hgabka_node_api_page'), HttpKernelInterface::MAIN_REQUEST, $api));
        $this->assertCount(0, $api->headers->getCookies());

        $page = new Response();
        $page->headers->setCookie(new Cookie('PHPSESSID', 'x'));
        (new ApiResponseListener())(new ResponseEvent($kernel, $this->request('_slug'), HttpKernelInterface::MAIN_REQUEST, $page));
        $this->assertCount(1, $page->headers->getCookies());
    }

    private function request(string $route): Request
    {
        return new Request(attributes: ['_route' => $route]);
    }

    private function exceptionEvent(Request $request, Throwable $e): ExceptionEvent
    {
        return new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $e);
    }
}
