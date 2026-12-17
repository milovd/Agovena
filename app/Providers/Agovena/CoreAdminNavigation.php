<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\NavigationItem;

/**
 * Registers the core admin navigation items.
 */
final class CoreAdminNavigation
{
    public function register(AdminRegistrar $admin): void
    {
        $admin->navigation(new NavigationItem(
            id: 'dashboard',
            label: 'admin.nav.dashboard',
            group: 'admin.nav_groups.overview',
            href: '/admin',
            icon: 'layout-dashboard',
            sort: 0,
            permission: 'dashboard.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'products',
            label: 'admin.nav.products',
            group: 'admin.nav_groups.catalog',
            href: '/admin/products',
            icon: 'package',
            sort: 20,
            permission: 'products.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'categories',
            label: 'admin.nav.categories',
            group: 'admin.nav_groups.catalog',
            href: '/admin/categories',
            icon: 'folders',
            sort: 21,
            permission: 'categories.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'orders',
            label: 'admin.nav.orders',
            group: 'admin.nav_groups.sales',
            href: '/admin/orders',
            icon: 'shopping-bag',
            sort: 10,
            permission: 'orders.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'invoices',
            label: 'admin.nav.invoices',
            group: 'admin.nav_groups.sales',
            href: '/admin/invoices',
            icon: 'file-text',
            sort: 11,
            permission: 'invoices.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'invoice-design',
            label: 'admin.nav.invoice_design',
            group: 'admin.nav_groups.sales',
            href: '/admin/invoices/design',
            icon: 'palette',
            sort: 12,
            permission: 'invoices.design',
            hideWhenPermission: 'invoices.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'discounts',
            label: 'admin.nav.discounts',
            group: 'admin.nav_groups.marketing',
            href: '/admin/discounts',
            icon: 'percent',
            sort: 40,
            permission: 'discounts.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'customers',
            label: 'admin.nav.all_customers',
            group: 'admin.nav_groups.customers',
            href: '/admin/customers',
            icon: 'users',
            sort: 30,
            permission: 'customers.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'customer-properties',
            label: 'admin.nav.customer_properties',
            group: 'admin.nav_groups.customers',
            href: '/admin/customers/properties',
            icon: 'settings',
            sort: 32,
            permission: 'customers.manage',
            hideWhenPermission: 'customers.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'tickets',
            label: 'admin.nav.tickets',
            group: 'admin.nav_groups.customers',
            href: '/admin/tickets',
            icon: 'file-text',
            sort: 31,
            permission: 'tickets.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'taxes',
            label: 'admin.nav.taxes',
            group: 'admin.nav_groups.settings',
            href: '/admin/taxes',
            icon: 'coins',
            sort: 102,
            permission: 'taxes.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'settings',
            label: 'admin.nav.store_settings',
            group: 'admin.nav_groups.settings',
            href: '/admin/settings',
            icon: 'settings',
            sort: 100,
            permission: 'settings.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'notification-templates',
            label: 'admin.nav.notifications',
            group: 'admin.nav_groups.settings',
            href: '/admin/notifications',
            icon: 'mail',
            sort: 103,
            permission: 'notifications.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'currencies',
            label: 'admin.nav.currencies',
            group: 'admin.nav_groups.settings',
            href: '/admin/currencies',
            icon: 'coins',
            sort: 101,
            permission: 'currencies.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'modules',
            label: 'admin.nav.modules',
            group: 'admin.nav_groups.integrations',
            href: '/admin/modules',
            icon: 'blocks',
            sort: 110,
            permission: 'modules.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'extensions',
            label: 'admin.nav.extensions',
            group: 'admin.nav_groups.integrations',
            href: '/admin/extensions',
            icon: 'package',
            sort: 111,
            permission: 'extensions.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'api-tokens',
            label: 'admin.nav.api_tokens',
            group: 'admin.nav_groups.integrations',
            href: '/admin/api-tokens',
            icon: 'key',
            sort: 121,
            permission: 'api.tokens',
        ));

        $admin->navigation(new NavigationItem(
            id: 'backups',
            label: 'admin.nav.backups',
            group: 'admin.nav_groups.system',
            href: '/admin/backups',
            icon: 'database',
            sort: 210,
            permission: 'backups.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'exports',
            label: 'admin.nav.exports',
            group: 'admin.nav_groups.system',
            href: '/admin/exports',
            icon: 'download',
            sort: 220,
            permission: 'data.export',
        ));

        $admin->navigation(new NavigationItem(
            id: 'imports',
            label: 'admin.nav.imports',
            group: 'admin.nav_groups.system',
            href: '/admin/imports',
            icon: 'upload',
            sort: 225,
            permission: 'imports.manage',
        ));

        $admin->navigation(new NavigationItem(
            id: 'maintenance',
            label: 'admin.nav.maintenance',
            group: 'admin.nav_groups.system',
            href: '/admin/maintenance',
            icon: 'circle-alert',
            sort: 230,
            permission: 'maintenance.manage',
        ));

        $admin->navigation(new NavigationItem(
            id: 'roles',
            label: 'admin.nav.roles',
            group: 'admin.nav_groups.settings',
            href: '/admin/roles',
            icon: 'shield',
            sort: 104,
            permission: 'roles.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'audit',
            label: 'admin.nav.audit',
            group: 'admin.nav_groups.monitoring',
            href: '/admin/audit',
            icon: 'scroll-text',
            sort: 240,
            permission: 'audit.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'email-log',
            label: 'admin.nav.email_log',
            group: 'admin.nav_groups.monitoring',
            href: '/admin/email-log',
            icon: 'mail',
            sort: 250,
            permission: 'notifications.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'referrals',
            label: 'admin.nav.referrals',
            group: 'admin.nav_groups.marketing',
            href: '/admin/referrals',
            icon: 'gift',
            sort: 41,
            permission: 'referrals.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'webhooks',
            label: 'admin.nav.webhooks',
            group: 'admin.nav_groups.integrations',
            href: '/admin/webhooks',
            icon: 'webhook',
            sort: 120,
            permission: 'webhooks.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'cron-statistics',
            label: 'admin.nav.cron_statistics',
            group: 'admin.nav_groups.monitoring',
            href: '/admin/cron-statistics',
            icon: 'calendar',
            sort: 260,
            permission: 'settings.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'failed-jobs',
            label: 'admin.nav.failed_jobs',
            group: 'admin.nav_groups.monitoring',
            href: '/admin/failed-jobs',
            icon: 'circle-alert',
            sort: 270,
            permission: 'jobs.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'updates',
            label: 'admin.nav.updates',
            group: 'admin.nav_groups.system',
            href: '/admin/updates',
            icon: 'circle-arrow-up',
            sort: 200,
            permission: 'settings.view',
        ));

        $admin->navigation(new NavigationItem(
            id: 'themes',
            label: 'admin.nav.themes',
            group: 'admin.nav_groups.online_store',
            href: '/admin/appearance/themes',
            icon: 'layout-template',
            sort: 300,
            permission: 'theme.view',
        ));
        $admin->navigation(new NavigationItem(
            id: 'theme-customize',
            label: 'admin.nav.customize',
            group: 'admin.nav_groups.online_store',
            href: '/admin/appearance/customize',
            icon: 'palette',
            sort: 310,
            permission: 'theme.manage',
        ));
        $admin->navigation(new NavigationItem(
            id: 'pages',
            label: 'admin.nav.pages',
            group: 'admin.nav_groups.online_store',
            href: '/admin/appearance/pages',
            icon: 'file-text',
            sort: 330,
            permission: 'pages.view',
        ));
    }
}
