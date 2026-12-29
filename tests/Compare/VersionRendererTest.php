<?php

namespace Hgabka\NodeBundle\Tests\Compare;

use Hgabka\NodeBundle\Compare\VersionRenderer;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\PreviewLink;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * @coversNothing
 */
class VersionRendererTest extends TestCase
{
    public function testTheVersionIsRenderedAndTheUserStays(): void
    {
        $token = new UsernamePasswordToken(new InMemoryUser('editor', null), 'main');
        $tokens = new TokenStorage();
        $tokens->setToken($token);

        $this->assertSame('<p>page</p>', $this->render(new Response('<p>page</p>'), $tokens, $sent));
        $this->assertSame($token, $tokens->getToken());
        $this->assertSame('5', $sent->query->get('version'));
        $this->assertSame('abc', $sent->cookies->get('SESSION'));
    }

    public function testAPageWhichCanNotBeShownIsAnError(): void
    {
        $this->expectException(RuntimeException::class);

        $this->render(new Response('no', Response::HTTP_NOT_FOUND), new TokenStorage());
    }

    private function render(Response $response, TokenStorage $tokens, ?Request &$sent = null): string
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $kernel->method('handle')->willReturnCallback(static function (Request $request) use ($response, $tokens, &$sent): Response {
            $sent = $request;
            $tokens->setToken(null);

            return $response;
        });
        $link = $this->createStub(PreviewLink::class);
        $link->method('generate')->willReturn('https://example.com/preview/page?version=5&_hash=x');

        return new VersionRenderer($kernel, $link, $tokens)->render(
            new Request(cookies: ['SESSION' => 'abc']),
            new NodeTranslation(),
            new NodeVersion()->setId(5),
        );
    }
}
