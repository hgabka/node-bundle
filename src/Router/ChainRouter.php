<?php

namespace Hgabka\NodeBundle\Router;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Matcher\RequestMatcherInterface;
use Symfony\Component\Routing\Matcher\UrlMatcherInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RequestContextAwareInterface;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

use function count;

/**
 * Tries the registered routers in the order of their priority (the highest first): the first one that can match a
 * request or generate a URL wins. It replaces the chain router of symfony-cmf/routing, which was the only part of that
 * package the node bundle used.
 */
class ChainRouter implements RouterInterface, RequestMatcherInterface, WarmableInterface
{
    /** @var array<int, list<object>> the routers grouped by priority */
    private array $routers = [];

    /** @var null|list<object> the routers in the order of trying, built lazily */
    private ?array $sortedRouters = null;

    private ?RequestContext $context = null;

    private LoggerInterface $logger;

    public function __construct(?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new NullLogger();
    }

    public function add(RouterInterface|RequestMatcherInterface|UrlMatcherInterface|UrlGeneratorInterface $router, int $priority = 0): void
    {
        $this->routers[$priority][] = $router;
        $this->sortedRouters = null;

        if (null !== $this->context && $router instanceof RequestContextAwareInterface) {
            $router->setContext($this->context);
        }
    }

    /**
     * @return list<object> the routers in the order they are tried
     */
    public function all(): array
    {
        if (null === $this->sortedRouters) {
            $routers = $this->routers;
            krsort($routers);
            $this->sortedRouters = [] === $routers ? [] : array_merge(...$routers);
        }

        return $this->sortedRouters;
    }

    /**
     * @throws BadRequestException
     * @throws MethodNotAllowedException
     * @throws ResourceNotFoundException
     *
     * @return array<string, mixed>
     */
    public function match(string $pathinfo): array
    {
        return $this->doMatch($pathinfo);
    }

    /**
     * @throws BadRequestException
     * @throws MethodNotAllowedException
     * @throws ResourceNotFoundException
     *
     * @return array<string, mixed>
     */
    public function matchRequest(Request $request): array
    {
        return $this->doMatch($request->getPathInfo(), $request);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function generate(string $name, array $parameters = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): string
    {
        $debug = [];

        foreach ($this->all() as $router) {
            if (!$router instanceof UrlGeneratorInterface) {
                continue;
            }

            try {
                return $router->generate($name, $parameters, $referenceType);
            } catch (RouteNotFoundException $e) {
                $debug[] = $this->getErrorMessage($name, $router, $parameters);
                $this->logger->debug('Router ' . $router::class . ' was unable to generate route "' . $name . '": ' . $e->getMessage());
            }
        }

        $info = $debug ? implode(', ', array_unique($debug)) : $this->getErrorMessage($name);

        throw new RouteNotFoundException(sprintf('None of the chained routers were able to generate route: %s', $info));
    }

    public function setContext(RequestContext $context): void
    {
        $this->context = $context;

        foreach ($this->all() as $router) {
            if ($router instanceof RequestContextAwareInterface) {
                $router->setContext($context);
            }
        }
    }

    public function getContext(): RequestContext
    {
        return $this->context ??= new RequestContext();
    }

    /**
     * Merges the route collections of the routers in the order they are tried, so the tools that walk the collection
     * (debug:router, router:match) see the routes in the order the requests are matched. When two routers define a
     * route with the same name the one of the router with the lower priority is kept (same as the CMF chain router).
     */
    public function getRouteCollection(): RouteCollection
    {
        $collection = new RouteCollection();

        foreach ($this->all() as $router) {
            if ($router instanceof RouterInterface) {
                $collection->addCollection($router->getRouteCollection());
            }
        }

        return $collection;
    }

    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        $files = [];

        foreach ($this->all() as $router) {
            if ($router instanceof WarmableInterface) {
                $files[] = $router->warmUp($cacheDir, $buildDir);
            }
        }

        return [] === $files ? [] : array_merge(...$files);
    }

    public function hasRouters(): bool
    {
        return 0 !== count($this->routers);
    }

    /**
     * @throws MethodNotAllowedException
     * @throws ResourceNotFoundException
     * @throws BadRequestException
     *
     * @return array<string, mixed>
     */
    private function doMatch(string $pathinfo, ?Request $request = null): array
    {
        $methodNotAllowed = null;
        $requestForMatching = $request;

        foreach ($this->all() as $router) {
            try {
                if ($router instanceof RequestMatcherInterface) {
                    $requestForMatching ??= $this->rebuildRequest($pathinfo);

                    return $router->matchRequest($requestForMatching);
                }

                if ($router instanceof UrlMatcherInterface) {
                    return $router->match($pathinfo);
                }
            } catch (ResourceNotFoundException $e) {
                $this->logger->debug('Router ' . $router::class . ' was not able to match, message "' . $e->getMessage() . '"');
            } catch (MethodNotAllowedException $e) {
                $this->logger->debug('Router ' . $router::class . ' throws MethodNotAllowedException with message "' . $e->getMessage() . '"');
                $methodNotAllowed = $e;
            }
        }

        throw $methodNotAllowed ?? new ResourceNotFoundException(sprintf('None of the routers in the chain matched %s', $request ? "this request\n" . $request : "url '" . $pathinfo . "'"));
    }

    /**
     * @throws BadRequestException
     */
    private function rebuildRequest(string $pathinfo): Request
    {
        $context = $this->getContext();
        $uri = $pathinfo;

        $server = [];
        if ('' !== $context->getBaseUrl()) {
            $uri = $context->getBaseUrl() . $pathinfo;
            $server['SCRIPT_FILENAME'] = $context->getBaseUrl();
            $server['PHP_SELF'] = $context->getBaseUrl();
        }
        $host = '' !== $context->getHost() ? $context->getHost() : 'localhost';
        if ('https' === $context->getScheme() && 443 !== $context->getHttpsPort()) {
            $host .= ':' . $context->getHttpsPort();
        }
        if ('http' === $context->getScheme() && 80 !== $context->getHttpPort()) {
            $host .= ':' . $context->getHttpPort();
        }
        $uri = $context->getScheme() . '://' . $host . $uri . ('' !== $context->getQueryString() ? '?' . $context->getQueryString() : '');

        return Request::create($uri, $context->getMethod(), $context->getParameters(), [], [], $server);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function getErrorMessage(string $name, ?object $router = null, array $parameters = []): string
    {
        if (null !== $router && method_exists($router, 'getRouteDebugMessage')) {
            return $router->getRouteDebugMessage($name, $parameters);
        }

        return sprintf('Route "%s" not found', $name);
    }
}
