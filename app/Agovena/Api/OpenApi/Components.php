<?php

declare(strict_types=1);

namespace App\Agovena\Api\OpenApi;

use App\Agovena\Api\AdminApiAbilities;
use App\Agovena\Api\AdminListQuery;
use App\Agovena\Api\ApiTokenAbilities;

/**
 * The components section: security schemes, shared parameters, schemas and the
 * customer and staff token ability catalogues.
 *
 * @internal Used by OpenApiDocument only.
 */
final class Components
{
    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'securitySchemes' => [
                'bearerAuth' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'bearerFormat' => 'token',
                    'description' => 'Personal API token (Sanctum). Customer tokens are issued via POST /auth/tokens or the account area; staff tokens are issued in Admin under System > API tokens. Required abilities are exposed as x-required-ability.',
                ],
                'cartToken' => [
                    'type' => 'apiKey',
                    'in' => 'header',
                    'name' => 'X-Cart-Token',
                ],
            ],
            'parameters' => [
                'page' => ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                'perPage' => ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => AdminListQuery::MAX_PER_PAGE], 'description' => 'Defaults to '.AdminListQuery::DEFAULT_PER_PAGE.'.'],
                'q' => ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 200], 'description' => 'Free text search.'],
            ],
            'schemas' => (new Schemas)->toArray(),
            'x-api-token-abilities' => array_map(
                static fn (array $definition): array => [
                    'key' => $definition['key'],
                    'group' => $definition['group'],
                    'action' => $definition['action'],
                    'audience' => 'customer',
                ],
                ApiTokenAbilities::definitions(),
            ),
            'x-admin-api-abilities' => array_map(
                static fn (array $definition): array => [
                    'key' => $definition['key'],
                    'group' => $definition['group'],
                    'action' => $definition['action'],
                    'audience' => 'staff',
                    'permission' => $definition['key'],
                ],
                AdminApiAbilities::definitions(),
            ),
        ];
    }
}
