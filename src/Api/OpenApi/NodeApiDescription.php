<?php

namespace Hgabka\NodeBundle\Api\OpenApi;

use Hgabka\NodeBundle\Controller\ApiController;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;

/**
 * The endpoints of the page tree. The schemas follow PageSerializer and ApiController: the contract test compares them.
 */
readonly class NodeApiDescription implements OpenApiProviderInterface
{
    private const array STRING = ['type' => 'string'];

    private const array INTEGER = ['type' => 'integer'];

    private const array NULLABLE_STRING = ['type' => ['string', 'null']];

    private const array DATE = ['type' => ['string', 'null'], 'format' => 'date-time'];

    public function __construct(private HgabkaUtils $hgabkaUtils)
    {
    }

    public function getOperations(): array
    {
        $locale = ['name' => 'locale', 'schema' => ['type' => 'string', 'enum' => $this->hgabkaUtils->getAvailableLocales()]];
        $id = ['name' => 'id', 'description' => 'id of a page', 'schema' => self::INTEGER];

        return [
            'hgabka_node_api_locales' => $this->operation('The languages of the site', 'Locales'),
            'hgabka_node_api_page' => $this->operation('A page by its address', 'Page', [
                $locale,
                ['name' => 'slug', 'description' => 'the address of the page, may contain "/"; empty: the home page', 'schema' => self::STRING],
                ['name' => 'preview', 'description' => 'signed token: the draft or the offline page, never cached', 'schema' => self::STRING],
            ]),
            'hgabka_node_api_menu' => $this->operation('The tree of the visible pages', 'Menu', [$locale]),
            'hgabka_node_api_nodes' => $this->operation('Every online page of every language', 'NodeList'),
            'hgabka_node_api_children' => $this->operation('The child pages of a page', 'Children', [
                $id,
                $locale,
                ['name' => 'type', 'description' => 'page types, comma separated', 'schema' => self::STRING],
                ['name' => 'sort', 'schema' => ['type' => 'string', 'default' => 'weight', 'enum' => ['weight', '-weight', 'title', '-title', 'created', '-created', 'updated', '-updated']]],
                ['name' => 'limit', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => ApiController::CHILDREN_MAX_LIMIT, 'default' => ApiController::CHILDREN_DEFAULT_LIMIT]],
                ['name' => 'offset', 'schema' => ['type' => 'integer', 'minimum' => 0, 'default' => 0]],
                ['name' => 'expand', 'description' => '"page": the type specific data of every item', 'schema' => ['type' => 'string', 'enum' => ['page']]],
            ]),
        ];
    }

    public function getSchemas(): array
    {
        $media = ['anyOf' => [$this->object(['url' => self::NULLABLE_STRING]), ['type' => 'null']]];
        $locales = ['type' => 'array', 'items' => self::STRING];

        return [
            'Error' => $this->object(['status' => self::INTEGER, 'error' => self::STRING]),
            'Locales' => $this->object(['default' => self::STRING, 'enabled' => $locales, 'strategy' => self::STRING]),
            'PagePart' => $this->object(['type' => self::STRING, 'id' => self::INTEGER], description: 'the other keys depend on the type'),
            'Seo' => $this->object([
                'title' => self::NULLABLE_STRING,
                'description' => self::NULLABLE_STRING,
                'author' => self::NULLABLE_STRING,
                'robots' => self::NULLABLE_STRING,
                'og' => $this->object(['type' => self::NULLABLE_STRING, 'title' => self::NULLABLE_STRING, 'description' => self::NULLABLE_STRING, 'url' => self::NULLABLE_STRING, 'image' => $media]),
                'twitter' => $this->object(['title' => self::NULLABLE_STRING, 'description' => self::NULLABLE_STRING, 'site' => self::NULLABLE_STRING, 'creator' => self::NULLABLE_STRING, 'image' => $media]),
            ]),
            'Page' => $this->object([
                'type' => self::STRING,
                'locale' => self::STRING,
                'id' => self::INTEGER,
                'title' => self::NULLABLE_STRING,
                'url' => self::STRING,
                'translations' => ['type' => 'object', 'description' => 'locale => url', 'additionalProperties' => self::STRING],
                'page' => ['type' => 'object', 'description' => 'the data of the page type'],
                'seo' => ['anyOf' => [$this->ref('Seo'), ['type' => 'null']]],
                'parts' => ['type' => 'object', 'description' => 'pagepart context => parts', 'additionalProperties' => ['type' => 'array', 'items' => $this->ref('PagePart')]],
                'canonical' => ['type' => ['string', 'null'], 'description' => 'the address of the page on the frontend; null in a preview'],
                'jsonLd' => ['type' => ['object', 'null'], 'description' => 'the schema.org data of the page, for a script tag of type application/ld+json; null in a preview'],
                'redirect' => $this->object(['url' => self::NULLABLE_STRING, 'newWindow' => ['type' => 'boolean']], description: 'of link pages only'),
                'preview' => ['type' => 'boolean', 'description' => 'of a preview only'],
            ], ['redirect', 'preview']),
            'MenuItem' => $this->object([
                'id' => self::INTEGER,
                'title' => self::NULLABLE_STRING,
                'url' => self::STRING,
                'type' => self::STRING,
                'children' => ['type' => 'array', 'items' => $this->ref('MenuItem')],
            ]),
            'Menu' => $this->object(['locale' => self::STRING, 'items' => ['type' => 'array', 'items' => $this->ref('MenuItem')]]),
            'NodeList' => $this->object(['nodes' => ['type' => 'array', 'items' => $this->object([
                'id' => self::INTEGER,
                'locale' => self::STRING,
                'url' => self::STRING,
                'title' => self::NULLABLE_STRING,
                'updated' => self::DATE,
            ])]]),
            'PageSummary' => $this->object([
                'id' => self::INTEGER,
                'type' => self::NULLABLE_STRING,
                'locale' => self::STRING,
                'title' => self::NULLABLE_STRING,
                'url' => self::STRING,
                'created' => self::DATE,
                'updated' => self::DATE,
                'page' => ['type' => 'object', 'description' => 'with expand=page only'],
            ], ['page']),
            'Children' => $this->object([
                'locale' => self::STRING,
                'parent' => self::INTEGER,
                'total' => self::INTEGER,
                'limit' => self::INTEGER,
                'offset' => self::INTEGER,
                'items' => ['type' => 'array', 'items' => $this->ref('PageSummary')],
            ]),
        ];
    }

    /**
     * @param list<array<string, mixed>> $parameters
     *
     * @return array<string, mixed>
     */
    private function operation(string $summary, string $schema, array $parameters = []): array
    {
        $error = ['content' => ['application/json' => ['schema' => $this->ref('Error')]]];
        $responses = ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => $this->ref($schema)]]]];
        if ('Children' === $schema) {
            $responses['400'] = ['description' => 'Invalid parameter'] + $error;
        }
        if ([] !== $parameters) {
            $responses['404'] = ['description' => 'Not found, offline, not public or the language is not enabled'] + $error;
        }

        return ['summary' => $summary, 'tags' => ['pages'], 'parameters' => $parameters, 'responses' => $responses];
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string>         $optional
     *
     * @return array<string, mixed>
     */
    private function object(array $properties, array $optional = [], ?string $description = null): array
    {
        return array_filter([
            'type' => 'object',
            'description' => $description,
            'required' => array_values(array_diff(array_keys($properties), $optional)),
            'properties' => $properties,
        ]);
    }

    /**
     * @return array{'$ref': string}
     */
    private function ref(string $schema): array
    {
        return ['$ref' => '#/components/schemas/' . $schema];
    }
}
