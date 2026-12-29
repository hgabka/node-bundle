<?php

namespace Hgabka\NodeBundle\Tests\Router;

use Hgabka\NodeBundle\Router\ChainRouter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Matcher\RequestMatcherInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Throwable;

/**
 * @coversNothing
 */
class ChainRouterTest extends TestCase
{
    public function testRoutersAreOrderedByPriorityThenByInsertion(): void
    {
        $chain = new ChainRouter();
        $low = $this->createStub(RouterInterface::class);
        $first = $this->createStub(RouterInterface::class);
        $second = $this->createStub(RouterInterface::class);
        $high = $this->createStub(RouterInterface::class);

        $chain->add($low, -5);
        $chain->add($first, 100);
        $chain->add($high, 200);
        $chain->add($second, 100);

        $this->assertSame([$high, $first, $second, $low], $chain->all());
        $this->assertTrue($chain->hasRouters());
        $this->assertFalse(new ChainRouter()->hasRouters());
    }

    public function testMatchFallsThroughOnResourceNotFound(): void
    {
        $chain = new ChainRouter();
        $chain->add($this->matcher(new ResourceNotFoundException('no')), 200);
        $chain->add($this->matcher(['_route' => 'second']), 100);
        $chain->add($this->matcher(['_route' => 'never']), 0);

        $this->assertSame(['_route' => 'second'], $chain->match('/x'));
    }

    public function testAUrlOnlyRouterIsMatchedByThePath(): void
    {
        $router = $this->createMock(RouterInterface::class);
        $router->expects($this->once())->method('match')->with('/legacy')->willReturn(['_route' => 'legacy']);

        $chain = new ChainRouter();
        $chain->add($router);

        $this->assertSame(['_route' => 'legacy'], $chain->match('/legacy'));
    }

    public function testMatchRequestPassesTheRequestOn(): void
    {
        $request = Request::create('/page');
        $router = $this->createMockForIntersectionOfInterfaces([RouterInterface::class, RequestMatcherInterface::class]);
        $router->expects($this->once())->method('matchRequest')->with($request)->willReturn(['_route' => 'r']);

        $chain = new ChainRouter();
        $chain->add($router);

        $this->assertSame(['_route' => 'r'], $chain->matchRequest($request));
    }

    public function testMatchRebuildsARequestFromTheContextForRequestMatchers(): void
    {
        $seen = null;
        $router = $this->createStubForIntersectionOfInterfaces([RouterInterface::class, RequestMatcherInterface::class]);
        $router->method('matchRequest')->willReturnCallback(static function (Request $r) use (&$seen) {
            $seen = $r;

            return ['_route' => 'r'];
        });
        $chain = new ChainRouter();
        $chain->setContext(new RequestContext('', 'GET', 'example.test', 'https'));
        $chain->add($router);

        $chain->match('/about');

        $this->assertSame('https://example.test/about', $seen->getUri());
    }

    public function testMatchRethrowsMethodNotAllowedWhenNothingElseMatched(): void
    {
        $chain = new ChainRouter();
        $chain->add($this->matcher(new MethodNotAllowedException(['POST'])), 200);
        $chain->add($this->matcher(new ResourceNotFoundException('no')), 100);

        $this->expectException(MethodNotAllowedException::class);
        $chain->match('/x');
    }

    public function testMatchThrowsResourceNotFoundWhenNoRouterMatches(): void
    {
        $chain = new ChainRouter();
        $chain->add($this->matcher(new ResourceNotFoundException('no')));

        $this->expectException(ResourceNotFoundException::class);
        $this->expectExceptionMessage("None of the routers in the chain matched url '/x'");
        $chain->match('/x');
    }

    public function testMatchOfAMatchingRouterBeatsAMethodNotAllowedOfAnEarlierOne(): void
    {
        $chain = new ChainRouter();
        $chain->add($this->matcher(new MethodNotAllowedException(['GET'])), 200);
        $chain->add($this->matcher(['_route' => 'ok']), 100);

        $this->assertSame(['_route' => 'ok'], $chain->match('/x'));
    }

    public function testGenerateFallsThroughOnRouteNotFound(): void
    {
        $failing = $this->createStub(RouterInterface::class);
        $failing->method('generate')->willThrowException(new RouteNotFoundException('no'));
        $working = $this->createMock(RouterInterface::class);
        $working->expects($this->once())->method('generate')->with('_slug', ['url' => 'a'], UrlGeneratorInterface::ABSOLUTE_URL)->willReturn('https://x/a');

        $chain = new ChainRouter();
        $chain->add($failing, 200);
        $chain->add($working, 100);

        $this->assertSame('https://x/a', $chain->generate('_slug', ['url' => 'a'], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function testGenerateThrowsWhenNoRouterCan(): void
    {
        $failing = $this->createStub(RouterInterface::class);
        $failing->method('generate')->willThrowException(new RouteNotFoundException('no'));
        $chain = new ChainRouter();
        $chain->add($failing);

        $this->expectException(RouteNotFoundException::class);
        $this->expectExceptionMessage('None of the chained routers were able to generate route: Route "nope" not found');
        $chain->generate('nope');
    }

    public function testTheContextIsHandedToTheRoutersAddedBeforeAndAfter(): void
    {
        $context = new RequestContext('/base');
        $before = $this->createMock(RouterInterface::class);
        $before->expects($this->once())->method('setContext')->with($context);
        $after = $this->createMock(RouterInterface::class);
        $after->expects($this->once())->method('setContext')->with($context);

        $chain = new ChainRouter();
        $chain->add($before);
        $chain->setContext($context);
        $chain->add($after);

        $this->assertSame($context, $chain->getContext());
    }

    public function testRouteCollectionsAreMergedInTheOrderOfMatching(): void
    {
        $high = $this->createStub(RouterInterface::class);
        $high->method('getRouteCollection')->willReturn($this->collection(['admin' => '/admin', 'only_high' => '/h']));
        $low = $this->createStub(RouterInterface::class);
        $low->method('getRouteCollection')->willReturn($this->collection(['catch_all' => '/{url}', 'only_low' => '/l']));

        $chain = new ChainRouter();
        $chain->add($low, 0);
        $chain->add($high, 10);

        $this->assertSame(['admin', 'only_high', 'catch_all', 'only_low'], array_keys($chain->getRouteCollection()->all()));
    }

    public function testWarmUpIsDelegatedToTheWarmableRouters(): void
    {
        $warmable = new class implements RouterInterface, WarmableInterface {
            public function warmUp(string $cacheDir, ?string $buildDir = null): array
            {
                return [$cacheDir . '/routes.php'];
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }

            public function getRouteCollection(): RouteCollection
            {
                return new RouteCollection();
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return '';
            }

            public function match(string $pathinfo): array
            {
                return [];
            }
        };

        $chain = new ChainRouter();
        $chain->add($warmable);
        $chain->add($this->createStub(RouterInterface::class));

        $this->assertSame(['/cache/routes.php'], $chain->warmUp('/cache'));
    }

    /** a router that matches requests (the way the Symfony router does) */
    private function matcher(array|Throwable $result): RouterInterface
    {
        $router = $this->createStubForIntersectionOfInterfaces([RouterInterface::class, RequestMatcherInterface::class]);
        if ($result instanceof Throwable) {
            $router->method('matchRequest')->willThrowException($result);
        } else {
            $router->method('matchRequest')->willReturn($result);
        }

        return $router;
    }

    private function collection(array $paths): RouteCollection
    {
        $collection = new RouteCollection();
        foreach ($paths as $name => $path) {
            $collection->add($name, new Route($path));
        }

        return $collection;
    }
}
