<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Agovena\Extensions\ExtensionCategory;
use App\Agovena\Extensions\ExtensionConfigurationStatus;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

final class GettingStartedChecklist
{
    public const SETTINGS_GROUP = 'admin';

    public const SETTINGS_KEY = 'getting_started_dismissed';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly GettingStartedSteps $moduleSteps,
        private readonly ExtensionManager $extensions,
        private readonly ExtensionConfigurationStatus $extensionStatus,
    ) {}

    public function dismissed(): bool
    {
        return (bool) $this->settings->get(self::SETTINGS_GROUP, self::SETTINGS_KEY, false);
    }

    public function dismiss(): void
    {
        $this->settings->set(self::SETTINGS_GROUP, self::SETTINGS_KEY, true);
    }

    /**
     * @return list<GettingStartedItem>
     */
    public function items(): array
    {
        if ($this->dismissed()) {
            return [];
        }

        $items = [
            new GettingStartedItem(
                id: 'product',
                labelKey: 'admin.dashboard.getting_started.product',
                href: route('admin.products.create'),
                done: Product::query()->exists(),
                descriptionKey: 'admin.dashboard.getting_started.product_description',
            ),
            new GettingStartedItem(
                id: 'payment',
                labelKey: 'admin.dashboard.getting_started.payment',
                href: $this->paymentHref(),
                done: $this->paymentConfigured(),
                descriptionKey: 'admin.dashboard.getting_started.payment_description',
            ),
        ];

        $items[] = new GettingStartedItem(
            id: 'shipping',
            labelKey: 'admin.dashboard.getting_started.shipping',
            href: Route::has('admin.shipping.methods')
                ? route('admin.shipping.methods')
                : route('admin.modules.index'),
            done: $this->hasConfiguredShippingMethod(),
            descriptionKey: 'admin.dashboard.getting_started.shipping_description',
        );

        foreach ($this->moduleSteps->items() as $step) {
            $items[] = $step;
        }

        $items[] = new GettingStartedItem(
            id: 'theme',
            labelKey: 'admin.dashboard.getting_started.theme',
            href: route('admin.settings.index', ['tab' => 'branding']).'#setting-logo_path',
            done: is_string($this->settings->get('branding', 'logo_path'))
                && $this->settings->get('branding', 'logo_path') !== '',
            descriptionKey: 'admin.dashboard.getting_started.theme_description',
        );

        $from = $this->settings->get('mail', 'from_address');
        $items[] = new GettingStartedItem(
            id: 'mail',
            labelKey: 'admin.dashboard.getting_started.mail',
            href: route('admin.settings.index', ['tab' => 'mail']).'#setting-from_address',
            done: is_string($from) && $from !== '',
            descriptionKey: 'admin.dashboard.getting_started.mail_description',
        );

        foreach ($items as $item) {
            if (! $item->done) {
                return $items;
            }
        }

        return [];
    }

    /**
     * True once an enabled payment Extension has every required setting of its manifest, by the
     * same definition Admin Extensions and `agovena:verify-providers` use. No Extension ids are
     * named here, so third-party payment Extensions count as well.
     */
    private function paymentConfigured(): bool
    {
        foreach ($this->extensionStatus->all() as $id => $configuration) {
            if ($this->extensions->manifest($id)?->category === ExtensionCategory::PaymentGateway && $configuration->configured()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deep link to the Extensions list filtered on payment Extensions. Installed ones are listed first;
     * with none installed yet the link opens the available tab, where a payment Extension can be installed.
     */
    private function paymentHref(): string
    {
        $installed = false;
        foreach ($this->extensions->discover() as $manifest) {
            if ($manifest->category === ExtensionCategory::PaymentGateway && $this->extensions->isInstalled($manifest->id)) {
                $installed = true;

                break;
            }
        }

        return route('admin.extensions.index', [
            'tab' => $installed ? 'installed' : 'available',
            'category' => ExtensionCategory::PaymentGateway->value,
        ]);
    }

    private function hasConfiguredShippingMethod(): bool
    {
        if (! Schema::hasTable('shipping_methods')) {
            return false;
        }

        return DB::table('shipping_methods')->where('is_active', true)->exists();
    }
}
