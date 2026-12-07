<?php

declare(strict_types=1);

namespace App\Agovena\Api;

use App\Models\User;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * The API token permission picker: one row per resource with an access level
 * (none, read or write), grouped the way the Admin sidebar groups its pages.
 * Read is the resource's view/read ability; write is every ability of the
 * resource. Management abilities come from AdminApiAbilities and are only
 * grantable when the staff user holds the permission; customer account
 * abilities are always grantable.
 *
 * @phpstan-type Row array{key: string, label: string, hint: string, read: ?string, write: list<string>, levels: list<string>, grantable: array<string, bool>}
 * @phpstan-type Category array{key: string, label: string, customer: bool, rows: list<Row>}
 */
final class ApiPermissionMatrix
{
    public const NONE = 'none';

    public const READ = 'read';

    public const WRITE = 'write';

    /** A stored selection that matches no level, for example from an older token. */
    public const CUSTOM = 'custom';

    public const LEVELS = [self::NONE, self::READ, self::WRITE];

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

    /** Actions that form the read level of a resource. */
    private const READ_ACTIONS = ['view', 'read'];

    /**
     * @return list<Category>
     */
    public static function build(User $user): array
    {
        $grantable = AdminApiAbilities::grantableBy($user);
        $abilitiesByCategory = [];

        foreach (AdminApiAbilities::definitions() as $definition) {
            $category = self::RESOURCE_CATEGORIES[$definition['group']] ?? self::OTHER_CATEGORY;
            $abilitiesByCategory[$category][$definition['group']][] = [
                'key' => $definition['key'],
                'action' => $definition['action'],
                'grantable' => in_array($definition['key'], $grantable, true),
            ];
        }

        $categories = [];
        foreach (self::CATEGORY_ORDER as $category) {
            if (! isset($abilitiesByCategory[$category])) {
                continue;
            }

            $categories[] = [
                'key' => $category,
                'label' => (string) ($category === self::OTHER_CATEGORY
                    ? __('admin.api_tokens.categories.other')
                    : __('admin.nav_groups.'.$category)),
                'customer' => false,
                'rows' => self::rows($abilitiesByCategory[$category], 'admin.api_tokens.resources.'),
            ];
        }

        $customerAbilities = [];
        foreach (ApiTokenAbilities::definitions() as $definition) {
            $customerAbilities[$definition['group']][] = [
                'key' => $definition['key'],
                'action' => $definition['action'],
                'grantable' => true,
            ];
        }
        $categories[] = [
            'key' => self::CUSTOMER_CATEGORY,
            'label' => (string) __('admin.api_tokens.categories.customer_account'),
            'customer' => true,
            'rows' => self::rows($customerAbilities, 'admin.api_tokens.ability_groups.', 'customer:'),
        ];

        return $categories;
    }

    /**
     * @param  list<Category>  $categories
     * @return Row|null
     */
    public static function findRow(array $categories, string $rowKey): ?array
    {
        foreach ($categories as $category) {
            foreach ($category['rows'] as $row) {
                if ($row['key'] === $rowKey) {
                    return $row;
                }
            }
        }

        return null;
    }

    /**
     * Ability keys for a level, or null when the row does not offer it or the user cannot grant it.
     *
     * @param  Row  $row
     * @return list<string>|null
     */
    public static function keysFor(array $row, string $level): ?array
    {
        if (! in_array($level, $row['levels'], true) || ! ($row['grantable'][$level] ?? false)) {
            return null;
        }

        return match ($level) {
            self::READ => [(string) $row['read']],
            self::WRITE => $row['write'],
            default => [],
        };
    }

    /**
     * The highest level the user can grant for a row, used by "Write all".
     *
     * @param  Row  $row
     */
    public static function highestGrantable(array $row): string
    {
        foreach ([self::WRITE, self::READ] as $level) {
            if (self::keysFor($row, $level) !== null) {
                return $level;
            }
        }

        return self::NONE;
    }

    /**
     * The level a selection represents for a row.
     *
     * @param  Row  $row
     * @param  array<string, bool>  $selected
     */
    public static function levelOf(array $row, array $selected): string
    {
        $chosen = array_values(array_filter($row['write'], static fn (string $key): bool => isset($selected[$key])));

        return match (true) {
            $chosen === [] => self::NONE,
            in_array(self::WRITE, $row['levels'], true) && count($chosen) === count($row['write']) => self::WRITE,
            $row['read'] !== null && $chosen === [$row['read']] => self::READ,
            default => self::CUSTOM,
        };
    }

    /**
     * @param  array<string, list<array{key: string, action: string, grantable: bool}>>  $abilitiesByResource
     * @return list<Row>
     */
    private static function rows(array $abilitiesByResource, string $labelPrefix, string $keyPrefix = ''): array
    {
        $rows = [];
        foreach ($abilitiesByResource as $resource => $abilities) {
            $resource = (string) $resource;
            $read = null;
            $readGrantable = false;
            $writeActions = [];
            foreach ($abilities as $ability) {
                if ($read === null && in_array($ability['action'], self::READ_ACTIONS, true)) {
                    $read = $ability['key'];
                    $readGrantable = $ability['grantable'];
                } else {
                    $writeActions[] = $ability['action'];
                }
            }

            $levels = [self::NONE];
            if ($read !== null) {
                $levels[] = self::READ;
            }
            if ($writeActions !== []) {
                $levels[] = self::WRITE;
            }

            $rows[] = [
                'key' => $keyPrefix.$resource,
                'label' => (string) (Lang::has($labelPrefix.$resource) ? __($labelPrefix.$resource) : Str::headline($resource)),
                'hint' => self::hint($read !== null, $writeActions),
                'read' => $read,
                'write' => array_column($abilities, 'key'),
                'levels' => $levels,
                'grantable' => [
                    self::NONE => true,
                    self::READ => $readGrantable,
                    self::WRITE => ! in_array(false, array_column($abilities, 'grantable'), true),
                ],
            ];
        }

        return $rows;
    }

    /**
     * One short line naming what read and write cover, built from the resource's actions so
     * abilities added later describe themselves.
     *
     * @param  list<string>  $writeActions
     */
    private static function hint(bool $hasRead, array $writeActions): string
    {
        if ($writeActions === []) {
            return (string) __('admin.api_tokens.hint_read_only');
        }

        $verbs = array_map(
            static fn (string $action): string => Lang::has('admin.api_tokens.actions.'.$action)
                ? (string) __('admin.api_tokens.actions.'.$action)
                : str_replace(['_', '-'], ' ', $action),
            array_values(array_unique($writeActions)),
        );
        $last = (string) array_pop($verbs);
        $list = $verbs === [] ? $last : implode(', ', $verbs).' '.__('admin.api_tokens.and').' '.$last;

        return (string) __($hasRead ? 'admin.api_tokens.hint_read_write' : 'admin.api_tokens.hint_write_only', ['actions' => $list]);
    }
}
