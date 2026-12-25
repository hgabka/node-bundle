<?php

namespace Hgabka\NodeBundle\Api\OpenApi;

/**
 * A part of the OpenAPI description of the headless API. A service tagged "hgabka_node.openapi_provider" adds the
 * endpoints of its bundle (or of the project).
 */
interface OpenApiProviderInterface
{
    /**
     * The GET operations by the name of their route. The path and its parameters come from the route: a route that is
     * not imported is left out, and "parameters" holds the query parameters and the path parameters that need more than
     * "a string".
     *
     * @return array<string, array<string, mixed>>
     */
    public function getOperations(): array;

    /**
     * @return array<string, array<string, mixed>> the schemas of components/schemas
     */
    public function getSchemas(): array;
}
