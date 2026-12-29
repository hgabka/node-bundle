<?php

namespace Hgabka\NodeBundle\Tests\Api;

use Hgabka\NodeBundle\Api\OpenApi\NodeApiDescription;
use Hgabka\NodeBundle\Api\OpenApi\OpenApiBuilder;
use Hgabka\NodeBundle\Controller\ApiController;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Routing\Attribute\Route as RouteAttribute;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/**
 * @coversNothing
 */
class OpenApiTest extends TestCase
{
    public function testEveryRouteOfTheControllerIsDescribed(): void
    {
        $routes = [];
        foreach (new ReflectionClass(ApiController::class)->getMethods() as $method) {
            foreach ($method->getAttributes(RouteAttribute::class) as $attribute) {
                $routes[] = $attribute->getArguments()['name'];
            }
        }

        $described = [...array_keys($this->description()->getOperations()), 'hgabka_node_api_openapi'];
        sort($routes);
        sort($described);

        $this->assertSame($routes, $described);
    }

    public function testTheDocumentHoldsTheImportedRoutesWithTheirPrefix(): void
    {
        $document = $this->document(['hgabka_node_api_page' => new Route('/api/v1/pages/{locale}/{slug}')]);

        $this->assertSame(['/api/v1/pages/{locale}/{slug}'], array_keys($document['paths']));
        $parameters = $document['paths']['/api/v1/pages/{locale}/{slug}']['get']['parameters'];
        $this->assertSame(['locale', 'slug', 'preview'], array_column($parameters, 'name'));
        $this->assertSame(['path', 'path', 'query'], array_column($parameters, 'in'));
        $this->assertSame(['hu', 'en'], $parameters[0]['schema']['enum']);
    }

    public function testAnOperationHasTheMethodOfItsRoute(): void
    {
        $document = $this->document(['hgabka_node_api_page' => new Route('/x', methods: ['POST'])]);

        $this->assertSame(['post'], array_keys($document['paths']['/x']));
    }

    public function testAnApiThatIsNotImportedAddsNoSchema(): void
    {
        $this->assertThat($this->document([])['components']['schemas'], $this->equalTo((object) []));
    }

    public function testEveryReferenceHasASchema(): void
    {
        $document = $this->document([]);
        $json = json_encode([$document, $this->description()->getOperations()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        preg_match_all('~#/components/schemas/(\w+)~', $json, $matches);

        $this->assertSame([], array_diff($matches[1], array_keys($this->description()->getSchemas())));
    }

    public function testTheSchemasFollowTheSnapshotsOfTheContract(): void
    {
        foreach (['page' => 'Page', 'children' => 'Children', 'locales' => 'Locales', 'error' => 'Error'] as $file => $schema) {
            $data = json_decode((string) file_get_contents(__DIR__ . '/snapshots/' . $file . '.json'), false, flags: JSON_THROW_ON_ERROR);
            $this->assertMatches($data, ['$ref' => '#/components/schemas/' . $schema], $file);
        }
    }

    /**
     * Only what the description uses: $ref, anyOf, type, required, properties, additionalProperties, items.
     *
     * @param array<string, mixed> $schema
     */
    private function assertMatches(mixed $value, array $schema, string $at): void
    {
        if (isset($schema['$ref'])) {
            $schema = $this->description()->getSchemas()[basename($schema['$ref'])];
        }
        if (isset($schema['anyOf'])) {
            $schema = $schema['anyOf'][null === $value ? 1 : 0];
            if (isset($schema['$ref'])) {
                $schema = $this->description()->getSchemas()[basename($schema['$ref'])];
            }
        }

        $type = match (true) {
            null === $value => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_string($value) => 'string',
            is_array($value) => 'array',
            default => 'object',
        };
        $this->assertContains($type, (array) $schema['type'], $at);

        if (is_object($value)) {
            $values = get_object_vars($value);
            $this->assertSame([], array_diff($schema['required'] ?? [], array_keys($values)), $at . ': missing keys');
            foreach ($values as $key => $item) {
                $property = $schema['properties'][$key] ?? $schema['additionalProperties'] ?? null;
                if (isset($schema['properties']) && !isset($schema['description'])) {
                    $this->assertNotNull($property, $at . '.' . $key . ' is not described');
                }
                if (null !== $property) {
                    $this->assertMatches($item, $property, $at . '.' . $key);
                }
            }
        }
        if (is_array($value)) {
            foreach ($value as $index => $item) {
                $this->assertMatches($item, $schema['items'], $at . '.' . $index);
            }
        }
    }

    private function description(): NodeApiDescription
    {
        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);

        return new NodeApiDescription($utils);
    }

    /**
     * @param array<string, Route> $routes
     *
     * @return array<string, mixed>
     */
    private function document(array $routes): array
    {
        $collection = new RouteCollection();
        foreach ($routes as $name => $route) {
            $collection->add($name, $route);
        }
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($collection);

        return (array) new OpenApiBuilder($router, [$this->description()])->build('');
    }
}
