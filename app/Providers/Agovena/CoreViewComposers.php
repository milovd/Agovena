<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\ListStorefrontCategories;
use App\Agovena\Content\MenuResolver;
use App\Agovena\Customer\CustomerAccountNav;
use App\Agovena\Installation\ApplicationSchemaStatus;
use App\Agovena\Maintenance\MaintenanceMode;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Agovena\Theme\StorefrontBrand;
use App\Agovena\Theme\ThemeManager;
use App\Models\UserNotification;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\View;

/**
 * Registers the view composers that share branding, cart, menus and admin data with the layouts.
 */
final class CoreViewComposers
{
    public function __construct(private readonly Application $app) {}

    public function register(): void
    {
        View::composer(['layouts.admin', 'layouts.admin-guest', 'theme::layouts.admin', 'theme::layouts.admin-guest', 'theme::layouts.storefront', 'theme::layouts.checkout', 'theme::layouts.error', 'layouts.error'], function ($view): void {
            $brand = $this->app->make(StorefrontBrand::class);
            $view->with('siteName', $brand->siteName());
            $view->with('brandingLogoUrl', $brand->logoUrl());
            $view->with('brandingFaviconUrl', $brand->faviconUrl());
        });

        View::composer(['theme::layouts.storefront', 'theme::layouts.checkout'], function ($view): void {
            // Staff bypass storefront maintenance; the Theme shows them a notice instead.
            $view->with('maintenanceNotice', $this->app->make(MaintenanceMode::class)->staffNotice(auth()->user()));
        });

        View::composer(['theme::layouts.storefront', 'theme::layouts.checkout', 'theme::layouts.error', 'layouts.error'], function ($view): void {
            $cartCount = 0;
            try {
                $cartCount = $this->app->make(CartService::class)->itemCount();
            } catch (\Throwable) {
                $cartCount = 0;
            }

            $view->with('cartCount', $cartCount);

            $notificationUnreadCount = 0;
            try {
                if (auth()->check()) {
                    $notificationUnreadCount = UserNotification::query()
                        ->where('user_id', auth()->id())
                        ->whereNull('read_at')
                        ->count();
                }
            } catch (\Throwable) {
                $notificationUnreadCount = 0;
            }

            $view->with('notificationUnreadCount', $notificationUnreadCount);

            /** @var MenuResolver $menus */
            $menus = $this->app->make(MenuResolver::class);
            $main = $menus->handle('header');
            $footer = $menus->handle('footer');
            $legal = $menus->handle('footer_legal');

            $view->with('themeMainNav', $main !== [] ? $this->flattenMenuLinks($main) : [
                ['label' => __('storefront.nav.shop_products'), 'url' => route('storefront.home').'#catalog'],
                ['label' => __('storefront.nav.about_us'), 'url' => url('/about')],
            ]);
            $view->with('themeFooterNav', $footer !== [] ? $this->flattenMenuLinks($footer) : [
                ['label' => __('storefront.nav.cart'), 'url' => route('storefront.cart')],
            ]);
            $view->with('themeLegalNav', $legal !== [] ? $this->flattenMenuLinks($legal) : []);
            $view->with(
                'customerAccountNavItems',
                $this->app->make(CustomerAccountNav::class)->items(),
            );

            if (! array_key_exists('themeConfig', $view->getData())) {
                $view->with('themeConfig', $this->app->make(ThemeManager::class)->config());
            }

            $discoveryCategories = collect();
            try {
                $discoveryCategories = $this->app->make(ListStorefrontCategories::class)->handle();
            } catch (\Throwable) {
                $discoveryCategories = collect();
            }
            $view->with('discoveryCategories', $discoveryCategories);

            try {
                $preferences = $this->app->make(StorefrontPreferences::class);
                $view->with('storefrontLocales', $preferences->availableLocales());
                $view->with('storefrontLocale', $preferences->locale());
                $view->with('storefrontCurrencies', $preferences->availableCurrencies());
                $view->with('storefrontCurrency', $preferences->currencyCode());
            } catch (\Throwable) {
                $view->with('storefrontLocales', config('agovena.locales', ['en' => 'English']));
                $view->with('storefrontLocale', app()->getLocale());
                $view->with('storefrontCurrencies', collect());
                $view->with('storefrontCurrency', 'EUR');
            }
        });

        View::composer('theme::account.partials.nav', function ($view): void {
            $view->with(
                'customerAccountNavItems',
                $this->app->make(CustomerAccountNav::class)->items(),
            );
        });

        View::composer(['layouts.admin', 'theme::layouts.admin'], function ($view): void {
            if (! array_key_exists('navigation', $view->getData())) {
                /** @var AdminRegistrar $admin */
                $admin = $this->app->make(AdminRegistrar::class);
                $view->with('navigation', $admin->navigationItems());
            }

            try {
                $view->with(
                    'schemaPendingCount',
                    $this->app->make(ApplicationSchemaStatus::class)->pendingCount(),
                );
            } catch (\Throwable) {
                $view->with('schemaPendingCount', 0);
            }
        });
    }

    /**
     * @param  list<array{id: int, label: string, url: string|null, children: list<array{id: int, label: string, url: string|null}>}>  $items
     * @return list<array{id: int, label: string, url: string|null}>
     */
    private function flattenMenuLinks(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $out[] = ['id' => $item['id'], 'label' => $item['label'], 'url' => $item['url']];
            foreach ($item['children'] as $child) {
                $out[] = ['id' => $child['id'], 'label' => $child['label'], 'url' => $child['url']];
            }
        }

        return $out;
    }
}
