<?php

declare(strict_types=1);

namespace App\Agovena\Api;

use App\Agovena\Api\OpenApi\AdminCommercePaths;
use App\Agovena\Api\OpenApi\AdminContentPaths;
use App\Agovena\Api\OpenApi\AdminOperationPaths;
use App\Agovena\Api\OpenApi\AdminResourcePaths;
use App\Agovena\Api\OpenApi\Components;
use App\Agovena\Api\OpenApi\CustomerPaths;
use App\Agovena\Api\OpenApi\PathGroup;
use App\Agovena\Api\OpenApi\SpecBuilder;

/**
 * OpenAPI 3 description of the versioned REST API: the customer/storefront API
 * and the staff management API under /admin. Protected operations expose the
 * token ability they need as x-required-ability; management operations also
 * list the staff permission (identical key) as x-required-permission.
 *
 * This class assembles the document; the content lives in per-domain builders
 * under App\Agovena\Api\OpenApi (Components, CustomerPaths and the Admin*Paths
 * groups, sharing SpecBuilder for operations, parameters and responses).
 *
 * Adding a management domain: create a final class implementing PathGroup in
 * App\Agovena\Api\OpenApi and append it to adminPathGroups(). That list is the
 * single place to register a group; mergedAdminPaths() merges the groups in list
 * order and combines the methods of a path that several groups document. Append
 * new groups at the end so the existing path order (and the snapshot in
 * tests/fixtures/openapi/v1.json) stays stable.
 */
final class OpenApiDocument
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $spec = new SpecBuilder;

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'Agovena API',
                'version' => 'v1',
                'description' => 'Versioned REST API. The customer API exposes the storefront, cart, checkout and the signed-in customer account. The management API under /admin exposes store administration for staff tokens whose abilities map one to one onto staff permissions. v1 is early but intentional; it is not a frozen public contract.',
            ],
            'servers' => [
                ['url' => '/api/v1'],
            ],
            'tags' => [
                ['name' => 'Catalog'],
                ['name' => 'Auth'],
                ['name' => 'Account'],
                ['name' => 'Cart'],
                ['name' => 'Checkout'],
                ['name' => 'Commerce'],
                ['name' => 'Support'],
                ['name' => 'Admin: Products'],
                ['name' => 'Admin: Categories'],
                ['name' => 'Admin: Customers'],
                ['name' => 'Admin: Orders'],
                ['name' => 'Admin: Invoices'],
                ['name' => 'Admin: Discounts'],
                ['name' => 'Admin: Support'],
                ['name' => 'Admin: Webhooks'],
                ['name' => 'Admin: Settings'],
                ['name' => 'Admin: Currencies and taxes'],
                ['name' => 'Admin: Content'],
                ['name' => 'Admin: Staff and roles'],
                ['name' => 'Admin: Subscriptions'],
                ['name' => 'Admin: Fulfilment'],
                ['name' => 'Admin: Activity'],
            ],
            'components' => (new Components)->toArray(),
            'paths' => array_merge((new CustomerPaths($spec))->paths(), $this->mergedAdminPaths($spec)),
        ];
    }

    /**
     * Management path groups in document order. Register a new domain group here.
     *
     * @return list<PathGroup>
     */
    private function adminPathGroups(SpecBuilder $spec): array
    {
        return [
            new AdminResourcePaths($spec),
            new AdminOperationPaths($spec),
            new AdminCommercePaths($spec),
            new AdminContentPaths($spec),
        ];
    }

    /**
     * All management paths; methods on a path shared by several groups are combined.
     *
     * @return array<string, mixed>
     */
    private function mergedAdminPaths(SpecBuilder $spec): array
    {
        $paths = [];
        foreach ($this->adminPathGroups($spec) as $group) {
            foreach ($group->paths() as $path => $operations) {
                $paths[$path] = array_merge($paths[$path] ?? [], $operations);
            }
        }

        return $paths;
    }
}
