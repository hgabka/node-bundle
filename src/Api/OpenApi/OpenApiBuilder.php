<?php

namespace Hgabka\NodeBundle\Api\OpenApi;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * The OpenAPI 3.1 document of the endpoints that are really there.
 */
readonly class OpenApiBuilder
{
    /**
     * @param iterable<OpenApiProviderInterface> $providers
     */
    public function __construct(
        private RouterInterface $router,
        #[AutowireIterator('hgabka_node.openapi_provider')]
        private iterable $providers,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(string $serverUrl): array
    {
        $routes = $this->router->getRouteCollection();
        $paths = [];
        $schemas = [];

        foreach ($this->providers as $provider) {
            $imported = false;
            foreach ($provider->getOperations() as $name => $operation) {
                $route = $routes->get($name);
                if (null === $route) {
                    continue;
                }

                $paths[$route->getPath()][strtolower($route->getMethods()[0] ?? 'GET')] = $this->operation($name, $route, $operation);
                $imported = true;
            }
            // the schemas of an API that is not imported would be unused
            if ($imported) {
                $schemas += $provider->getSchemas();
            }
        }
        ksort($paths);
        ksort($schemas);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Headless API',
                'version' => '1',
                'description' => 'JSON API of the published content. Public, without cookies; the GET responses are cacheable and validated by ETag.',
            ],
            'servers' => [['url' => '' === $serverUrl ? '/' : $serverUrl]],
            // public: no authentication
            'security' => [],
            'paths' => [] === $paths ? (object) [] : $paths,
            'components' => ['schemas' => [] === $schemas ? (object) [] : $schemas],
        ];
    }

    /**
     * @param array<string, mixed> $operation
     *
     * @return array<string, mixed>
     */
    private function operation(string $name, Route $route, array $operation): array
    {
        $described = [];
        foreach ($operation['parameters'] ?? [] as $parameter) {
            $described[$parameter['name']] = $parameter;
        }

        $parameters = [];
        foreach ($route->compile()->getPathVariables() as $variable) {
            $parameters[] = ['in' => 'path', 'required' => true] + ($described[$variable] ?? []) + ['name' => $variable, 'schema' => ['type' => 'string']];
            unset($described[$variable]);
        }
        foreach ($described as $parameter) {
            $parameters[] = $parameter + ['in' => 'query', 'required' => false];
        }

        $operation['operationId'] ??= $name;
        unset($operation['parameters']);
        if ([] !== $parameters) {
            $operation['parameters'] = $parameters;
        }

        return $operation;
    }
}
