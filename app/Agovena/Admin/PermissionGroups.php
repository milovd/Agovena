<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use Illuminate\Support\Str;

/**
 * Presentation only: arranges the registered Admin permissions into domain groups for the role
 * form. A group is picked from the ability prefix (`products.view` belongs to `products`), so the
 * permission keys, their labels and the stored payload stay exactly as registered. Prefixes that
 * no group claims, for example those of a third party Module, end up in a trailing `other` group
 * so no registered permission is ever hidden from the form.
 */
final class PermissionGroups
{
    public const OTHER = 'other';

    /** @var array<string, list<string>> group key => ability prefixes, in display order */
    public const SECTIONS = [
        'general' => ['dashboard', 'settings', 'currencies', 'notifications'],
        'catalog' => ['products', 'categories', 'inventory', 'digital', 'events'],
        'sales' => ['orders', 'payments', 'invoices', 'discounts', 'taxes', 'plan-changes', 'returns', 'referrals', 'subscriptions'],
        'fulfilment' => ['shipping', 'digital_delivery', 'domains', 'provisioning'],
        'customers' => ['customers', 'tickets'],
        'storefront' => ['theme', 'pages', 'navigation'],
        'access' => ['users', 'roles', 'audit'],
        'platform' => ['modules', 'extensions', 'webhooks', 'api', 'jobs', 'backups', 'data', 'imports', 'maintenance'],
    ];

    /**
     * @param  array<string, string>  $permissions  ability => label translation key
     * @return list<array{key: string, label: string, permissions: array<string, string>}>
     */
    public function group(array $permissions): array
    {
        $byPrefix = [];
        foreach (self::SECTIONS as $key => $prefixes) {
            foreach ($prefixes as $prefix) {
                $byPrefix[$prefix] = $key;
            }
        }

        $buckets = [];
        foreach ($permissions as $ability => $label) {
            $key = $byPrefix[Str::before((string) $ability, '.')] ?? self::OTHER;
            $buckets[$key][$ability] = $label;
        }

        $groups = [];
        foreach ([...array_keys(self::SECTIONS), self::OTHER] as $key) {
            if (isset($buckets[$key])) {
                $groups[] = [
                    'key' => $key,
                    'label' => __('admin.roles.groups.'.$key),
                    'permissions' => $buckets[$key],
                ];
            }
        }

        return $groups;
    }
}
