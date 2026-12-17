<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Admin\AdminRegistrar;

/**
 * Registers the core admin permissions.
 */
final class CorePermissions
{
    public function register(AdminRegistrar $admin): void
    {
        foreach ([
            'dashboard.view',
            'products.view',
            'products.create',
            'products.update',
            'products.delete',
            'categories.view',
            'categories.create',
            'categories.update',
            'categories.delete',
            'orders.view',
            'orders.create',
            'orders.update',
            'orders.delete',
            'orders.cancel',
            'payments.record',
            'payments.refund',
            'invoices.view',
            'invoices.update',
            'invoices.delete',
            'invoices.manage',
            'invoices.credit',
            'invoices.debit',
            'invoices.void',
            'invoices.design',
            'discounts.view',
            'discounts.manage',
            'taxes.view',
            'taxes.manage',
            'plan-changes.view',
            'plan-changes.manage',
            'customers.view',
            'customers.manage',
            'tickets.view',
            'tickets.manage',
            'audit.view',
            'webhooks.view',
            'webhooks.manage',
            'referrals.view',
            'referrals.manage',
            'settings.view',
            'settings.update',
            'currencies.view',
            'currencies.create',
            'currencies.update',
            'modules.view',
            'modules.manage',
            'extensions.view',
            'extensions.manage',
            'users.view',
            'users.create',
            'users.update',
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
            'theme.view',
            'theme.manage',
            'pages.view',
            'pages.manage',
            'navigation.view',
            'navigation.manage',
            'notifications.view',
            'notifications.manage',
            'jobs.view',
            'jobs.manage',
            'api.tokens',
            'backups.view',
            'backups.manage',
            'data.export',
            'imports.manage',
            'maintenance.manage',
        ] as $ability) {
            $admin->permission($ability, 'admin.permissions.'.$ability);
        }
    }
}
