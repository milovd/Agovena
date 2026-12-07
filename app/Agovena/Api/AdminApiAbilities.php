<?php

declare(strict_types=1);

namespace App\Agovena\Api;

use App\Agovena\Admin\AdminRegistrar;
use App\Models\User;

/**
 * Management API token abilities.
 *
 * Every ability key is exactly one registered staff permission (for example
 * "products.view" or "orders.cancel"). A management request is allowed only when
 * the token carries the ability AND the staff user holds the permission, so a
 * token can never grant more than its owner is allowed to do in Admin.
 */
final class AdminApiAbilities
{
    /** Permissions that only make sense inside the Admin UI and are not exposed as API abilities. */
    private const EXCLUDED = [
        'dashboard.view',
        'api.tokens',
        'theme.view',
        'theme.manage',
        'maintenance.manage',
    ];

    /**
     * Abilities that move money, change who can do what, or destroy or expose customer data.
     * Admin asks for the password before each of these actions; the API cannot re-prompt per
     * request, so a token that carries one is secured when it is issued instead: password
     * confirmation, a mandatory expiry, an owner notification, and an audit entry per write.
     * Register module abilities here when Admin protects them with the password too.
     */
    public const SENSITIVE = [
        'orders.delete',
        'payments.record',
        'payments.refund',
        'invoices.delete',
        'invoices.void',
        'invoices.credit',
        'invoices.debit',
        'invoices.update',
        'customers.manage',
        'subscriptions.manage',
        'referrals.manage',
        'users.create',
        'users.update',
        'roles.create',
        'roles.update',
        'roles.delete',
        'settings.update',
        'modules.manage',
        'extensions.manage',
        'backups.manage',
    ];

    /** Default and maximum lifetime of a token with a sensitive ability. */
    public const SENSITIVE_DEFAULT_DAYS = 30;

    public const SENSITIVE_MAX_DAYS = 365;

    /**
     * @return list<array{key: string, group: string, action: string, label: string}>
     */
    public static function definitions(): array
    {
        $definitions = [];
        foreach (app(AdminRegistrar::class)->permissions() as $permission => $label) {
            $permission = (string) $permission;
            if (in_array($permission, self::EXCLUDED, true)) {
                continue;
            }

            [$group, $action] = array_pad(explode('.', $permission, 2), 2, 'manage');
            $definitions[] = [
                'key' => $permission,
                'group' => $group,
                'action' => $action,
                'label' => $label,
            ];
        }

        return $definitions;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_column(self::definitions(), 'key');
    }

    public static function isAdminAbility(string $ability): bool
    {
        return in_array($ability, self::keys(), true);
    }

    public static function isSensitive(string $ability): bool
    {
        return $ability === ApiTokenAbilities::ALL || in_array($ability, self::SENSITIVE, true);
    }

    /**
     * Whether a token with these abilities can perform a sensitive action. Full access counts,
     * because it covers every permission the owner holds now and later.
     *
     * @param  array<int, mixed>  $abilities
     */
    public static function includesSensitive(array $abilities): bool
    {
        foreach ($abilities as $ability) {
            if (is_string($ability) && self::isSensitive($ability)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Abilities the given staff user may grant to a token: only permissions they hold themselves.
     *
     * @return list<string>
     */
    public static function grantableBy(User $user): array
    {
        return array_values(array_filter(
            self::keys(),
            static fn (string $key): bool => $user->can($key),
        ));
    }
}
