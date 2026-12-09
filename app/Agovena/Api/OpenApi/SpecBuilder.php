<?php

declare(strict_types=1);

namespace App\Agovena\Api\OpenApi;

/**
 * Shared building blocks for OpenAPI operations: the staff operation envelope,
 * list query parameters, request bodies and common responses.
 *
 * @internal Used by OpenApiDocument only.
 */
final class SpecBuilder
{
    /**
     * @param  string|list<string>  $permission
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function adminOp(string $tag, string $summary, string|array $permission, array $extra = []): array
    {
        $permissions = is_array($permission) ? $permission : [$permission];

        return array_merge([
            'tags' => [$tag],
            'summary' => $summary,
            'security' => [['bearerAuth' => []]],
            'x-required-ability' => count($permissions) === 1 ? $permissions[0] : $permissions,
            'x-required-permission' => count($permissions) === 1 ? $permissions[0] : $permissions,
            'x-audience' => 'staff',
        ], $extra, [
            'responses' => array_merge(
                [
                    '401' => $this->errorResponse('Unauthenticated or expired token'),
                    '403' => $this->errorResponse('Token lacks the ability (insufficient_scope), the staff user lacks the permission (insufficient_permission) or IP not allowed'),
                    '429' => $this->errorResponse('Rate limited (240 requests per minute per staff user)'),
                ],
                $extra['responses'] ?? [],
            ),
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $filters
     * @param  list<string>  $sortable
     * @return list<array<string, mixed>>
     */
    public function listParameters(array $filters, array $sortable, string $searchDescription): array
    {
        $parameters = [
            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 200], 'description' => $searchDescription],
        ];
        foreach ($filters as $name => $schema) {
            $parameters[] = ['name' => $name, 'in' => 'query', 'schema' => $schema];
        }
        $parameters[] = [
            'name' => 'sort',
            'in' => 'query',
            'schema' => ['type' => 'string', 'enum' => array_merge($sortable, array_map(static fn (string $column): string => '-'.$column, $sortable))],
            'description' => 'Prefix with "-" for descending. Default: -id.',
        ];
        $parameters[] = $this->ref('page');
        $parameters[] = $this->ref('perPage');

        return $parameters;
    }

    /** @return array<string, mixed> */
    public function ref(string $parameter): array
    {
        return ['$ref' => '#/components/parameters/'.$parameter];
    }

    /** @return array<string, mixed> */
    public function pathParam(string $name, string $type = 'integer'): array
    {
        return ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => $type]];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    public function jsonBody(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return [
            'required' => $required !== [],
            'content' => ['application/json' => ['schema' => $schema]],
        ];
    }

    /** @return array<string, mixed> */
    public function refBody(string $schema, bool $required = true): array
    {
        return [
            'required' => $required,
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$schema]]],
        ];
    }

    /** @return array<string, mixed> */
    public function paginated(string $description, ?string $schema = null): array
    {
        return [
            'description' => $description,
            'content' => ['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'array', 'items' => $schema === null ? ['type' => 'object'] : ['$ref' => '#/components/schemas/'.$schema]],
                    'links' => ['type' => 'object'],
                    'meta' => ['$ref' => '#/components/schemas/PaginationMeta'],
                ],
            ]]],
        ];
    }

    /** @return array<string, mixed> */
    public function resource(string $description, string $schema): array
    {
        return [
            'description' => $description,
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/'.$schema]]]]],
        ];
    }

    /** @return array<string, mixed> */
    public function errorResponse(string $description): array
    {
        return [
            'description' => $description,
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
        ];
    }

    /** @return array<string, mixed> */
    public function ok(): array
    {
        return [
            'description' => 'Done',
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']]]]],
        ];
    }

    /** @return array<string, mixed> */
    public function pdf(): array
    {
        return [
            'description' => 'PDF document',
            'content' => ['application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']]],
        ];
    }
}
