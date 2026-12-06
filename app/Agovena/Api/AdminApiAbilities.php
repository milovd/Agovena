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
