<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\DashboardWidget;

/**
 * Registers the core admin dashboard widgets.
 */
final class CoreDashboardWidgets
{
    public function register(AdminRegistrar $admin): void
    {
        $admin->widget(new DashboardWidget(
            id: 'commerce-stats',
            label: 'admin.dashboard.widgets.commerce_stats',
            view: 'admin.widgets.commerce-stats',
            permission: 'dashboard.view',
            sort: 10,
        ));
        $admin->widget(new DashboardWidget(
            id: 'recent-orders',
            label: 'admin.dashboard.widgets.recent_orders',
            view: 'admin.widgets.recent-orders',
            permission: 'orders.view',
            sort: 20,
        ));
        $admin->widget(new DashboardWidget(
            id: 'attention',
            label: 'admin.dashboard.widgets.attention',
            view: 'admin.widgets.attention',
            permission: 'dashboard.view',
            sort: 30,
        ));
    }
}
