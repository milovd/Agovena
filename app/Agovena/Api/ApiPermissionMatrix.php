<?php

declare(strict_types=1);

namespace App\Agovena\Api;

use App\Models\User;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * The API token permission picker: one table of resources (rows) by actions
 * (columns), grouped the way the Admin sidebar groups its pages. Management
 * abilities come from AdminApiAbilities and are only grantable when the staff
 * user holds the permission; customer account abilities are always grantable.
 *
 * @phpstan-type Cell array{key: string, label: string, grantable: bool}
 * @phpstan-type Row array{key: string, label: string, cells: array<string, Cell|null>, other: list<Cell>, keys: list<string>, grantable: list<string>}
 * @phpstan-type Category array{key: string, label: string, customer: bool, rows: list<Row>}
 */
final class ApiPermissionMatrix
{
    public const COLUMNS = ['view', 'create', 'update', 'delete'];

    public const OTHER = 'other';

    public const CUSTOMER_CATEGORY = 'customer_account';

    private const OTHER_CATEGORY = 'other';

    /** Sidebar group order, mirroring AdminNavigation::groupOrder() without the overview links. */
    private const CATEGORY_ORDER = [
        'commerce', 'catalog', 'customers', 'marketing', 'fulfillment',
        'online_store', 'integrations', 'settings', 'system', self::OTHER_CATEGORY,
    ];

    /** Permission prefix => sidebar group; unknown prefixes fall into "other". */
    private const RESOURCE_CATEGORIES = [
        'orders' => 'commerce',
        'payments' => 'commerce',
        'invoices' => 'commerce',
        'subscriptions' => 'commerce',
        'plan-changes' => 'commerce',
        'returns' => 'commerce',
        'products' => 'catalog',
        'categories' => 'catalog',
        'inventory' => 'catalog',
        'digital' => 'catalog',
        'digital_delivery' => 'catalog',
        'events' => 'catalog',
        'customers' => 'customers',
        'tickets' => 'customers',
        'discounts' => 'marketing',
        'referrals' => 'marketing',
        'shipping' => 'fulfillment',
        'provisioning' => 'fulfillment',
        'domains' => 'fulfillment',
        'pages' => 'online_store',
        'navigation' => 'online_store',
        'modules' => 'integrations',
        'extensions' => 'integrations',
        'webhooks' => 'integrations',
        'settings' => 'settings',
        'taxes' => 'settings',
        'currencies' => 'settings',
        'notifications' => 'settings',
        'users' => 'settings',
        'roles' => 'settings',
        'audit' => 'system',
        'jobs' => 'system',
        'backups' => 'system',
        'data' => 'system',
    ];

    /** Ability action => matrix column. Anything else lands in the "other" cell. */
    private const ACTION_COLUMNS = [
        'view' => 'view',
        'read' => 'view',
        'create' => 'create',
        'update' => 'update',
        'delete' => 'delete',
    ];

    /**
     * @return list<Category>
     */
    public static function build(User $user): array
    {
        $grantable = AdminApiAbilities::grantableBy($user);
        $rowsByCategory = [];

        foreach (AdminApiAbilities::definitions() as $definition) {
            $category = self::RESOURCE_CATEGORIES[$definition['group']] ?? self::OTHER_CATEGORY;
            $rowsByCategory[$category][$definition['group']][] = [
                'key' => $definition['key'],
                'action' => $definition['action'],
                'label' => __($definition['label']),
                'grantable' => in_array($definition['key'], $grantable, true),
            ];
        }

        $categories = [];
        foreach (self::CATEGORY_ORDER as $category) {
            if (! isset($rowsByCategory[$category])) {
                continue;
            }

            $categories[] = [
                'key' => $category,
                'label' => $category === self::OTHER_CATEGORY
                    ? __('admin.api_tokens.categories.other')
                    : __('admin.nav_groups.'.$category),
                'customer' => false,
                'rows' => self::rows($rowsByCategory[$category], 'admin.api_tokens.resources.'),
            ];
        }

        $customerRows = [];
        foreach (ApiTokenAbilities::definitions() as $definition) {
            $customerRows[$definition['group']][] = [
                'key' => $definition['key'],
                'action' => $definition['action'],
                'label' => __($definition['label']),
                'grantable' => true,
            ];
        }
        $categories[] = [
            'key' => self::CUSTOMER_CATEGORY,
            'label' => __('admin.api_tokens.categories.customer_account'),
            'customer' => true,
            'rows' => self::rows($customerRows, 'admin.api_tokens.ability_groups.', 'customer:'),
        ];

        return $categories;
    }

    /**
     * Every grantable key in the matrix, in display order.
     *
     * @return list<string>
     */
    public static function grantableKeys(User $user): array
    {
        $keys = [];
        foreach (self::build($user) as $category) {
            foreach ($category['rows'] as $row) {
                array_push($keys, ...$row['grantable']);
            }
        }

        return $keys;
    }

    /**
     * Grantable keys of one row, by resource key (for example "products" or "customer:orders").
     *
     * @return list<string>
     */
    public static function grantableRowKeys(User $user, string $rowKey): array
    {
        foreach (self::build($user) as $category) {
            foreach ($category['rows'] as $row) {
                if ($row['key'] === $rowKey) {
                    return $row['grantable'];
                }
            }
        }

        return [];
    }

    /**
     * Grantable keys in one column; "other" covers every action without its own column.
     *
     * @return list<string>
     */
    public static function grantableColumnKeys(User $user, string $column): array
    {
        $keys = [];
        foreach (self::build($user) as $category) {
            foreach ($category['rows'] as $row) {
                $cells = $column === self::OTHER ? $row['other'] : [$row['cells'][$column] ?? null];
                foreach ($cells as $cell) {
                    if ($cell !== null && $cell['grantable']) {
                        $keys[] = $cell['key'];
                    }
                }
            }
        }

        return $keys;
    }

    /**
     * @param  array<string, list<array{key: string, action: string, label: string, grantable: bool}>>  $abilitiesByResource
     * @return list<Row>
     */
    private static function rows(array $abilitiesByResource, string $labelPrefix, string $keyPrefix = ''): array
    {
        $rows = [];
        foreach ($abilitiesByResource as $resource => $abilities) {
            $resource = (string) $resource;
            $cells = array_fill_keys(self::COLUMNS, null);
            $other = [];
            $keys = [];
            $grantable = [];
            foreach ($abilities as $ability) {
                $cell = ['key' => $ability['key'], 'label' => $ability['label'], 'grantable' => $ability['grantable']];
                $column = self::ACTION_COLUMNS[$ability['action']] ?? null;
                if ($column !== null && $cells[$column] === null) {
                    $cells[$column] = $cell;
                } else {
                    $other[] = $cell;
                }
                $keys[] = $ability['key'];
                if ($ability['grantable']) {
                    $grantable[] = $ability['key'];
                }
            }

            $rows[] = [
                'key' => $keyPrefix.$resource,
                'label' => Lang::has($labelPrefix.$resource) ? __($labelPrefix.$resource) : Str::headline($resource),
                'cells' => $cells,
                'other' => $other,
                'keys' => $keys,
                'grantable' => $grantable,
            ];
        }

        return $rows;
    }
}
