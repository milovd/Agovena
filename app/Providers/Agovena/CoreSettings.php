<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\SettingsField;
use App\Agovena\Admin\SettingsGroup;

/**
 * Registers the core admin settings groups and fields.
 */
final class CoreSettings
{
    public function register(AdminRegistrar $admin): void
    {
        $admin->settingsGroup(new SettingsGroup(
            id: 'general',
            label: 'admin.settings.groups.general',
            permission: 'settings.view',
            sort: 10,
            description: 'admin.settings.group_help.general',
            icon: 'settings',
        ));
        $admin->settingsGroup(new SettingsGroup(
            id: 'branding',
            label: 'admin.settings.groups.branding',
            permission: 'settings.view',
            sort: 20,
            description: 'admin.settings.group_help.branding',
            icon: 'palette',
        ));
        $admin->settingsGroup(new SettingsGroup(
            id: 'mail',
            label: 'admin.settings.groups.mail',
            permission: 'settings.view',
            sort: 25,
            description: 'admin.settings.group_help.mail',
            icon: 'mail',
        ));
        $admin->settingsGroup(new SettingsGroup(
            id: 'store',
            label: 'admin.settings.groups.store',
            permission: 'settings.view',
            sort: 30,
            description: 'admin.settings.group_help.store',
            icon: 'store',
        ));

        $admin->settingsGroup(new SettingsGroup(
            id: 'auth',
            label: 'admin.settings.groups.auth',
            permission: 'settings.view',
            sort: 28,
            description: 'admin.settings.group_help.auth',
            icon: 'lock',
        ));

        $admin->settingsField(new SettingsField(
            group: 'auth',
            key: 'oauth_google_enabled',
            label: 'admin.settings.fields.oauth_google_enabled',
            type: 'boolean',
            default: (bool) config('services.oauth.google.enabled', false),
            help: 'admin.settings.field_help.oauth_google_enabled',
            sort: 10,
        ));
        $admin->settingsField(new SettingsField(
            group: 'auth',
            key: 'oauth_discord_enabled',
            label: 'admin.settings.fields.oauth_discord_enabled',
            type: 'boolean',
            default: (bool) config('services.oauth.discord.enabled', false),
            help: 'admin.settings.field_help.oauth_discord_enabled',
            sort: 20,
        ));
        $admin->settingsField(new SettingsField(
            group: 'general',
            key: 'site_name',
            label: 'admin.settings.fields.site_name',
            type: 'string',
            default: config('app.name', 'Agovena'),
            help: 'admin.settings.field_help.site_name',
            sort: 10,
        ));
        $admin->settingsField(new SettingsField(
            group: 'general',
            key: 'locale',
            label: 'admin.settings.fields.locale',
            type: 'select',
            default: config('app.locale', 'en'),
            help: 'admin.settings.locale_help',
            sort: 20,
            options: config('agovena.locales', ['en' => 'English']),
        ));
        $admin->settingsField(new SettingsField(
            group: 'general',
            key: 'timezone',
            label: 'admin.settings.fields.timezone',
            type: 'timezone',
            default: config('app.timezone', 'UTC'),
            sort: 30,
        ));
        $admin->settingsField(new SettingsField(
            group: 'general',
            key: 'base_currency',
            label: 'admin.settings.fields.base_currency',
            type: 'currency',
            default: 'EUR',
            help: 'admin.settings.field_help.base_currency',
            sort: 40,
        ));
        $admin->settingsField(new SettingsField(
            group: 'general',
            key: 'auto_currency_conversion',
            label: 'admin.settings.fields.auto_currency_conversion',
            type: 'boolean',
            default: true,
            help: 'admin.settings.field_help.auto_currency_conversion',
            sort: 45,
        ));

        $admin->settingsField(new SettingsField(
            group: 'branding',
            key: 'logo_path',
            label: 'admin.settings.fields.logo_path',
            type: 'image',
            default: null,
            help: 'admin.settings.field_help.logo_path',
            sort: 10,
        ));
        $admin->settingsField(new SettingsField(
            group: 'branding',
            key: 'favicon_path',
            label: 'admin.settings.fields.favicon_path',
            type: 'image',
            default: null,
            help: 'admin.settings.field_help.favicon_path',
            sort: 20,
        ));

        $admin->settingsField(new SettingsField(
            group: 'mail',
            key: 'from_name',
            label: 'admin.settings.fields.from_name',
            type: 'string',
            default: '',
            help: 'admin.settings.field_help.from_name',
            sort: 10,
        ));
        $admin->settingsField(new SettingsField(
            group: 'mail',
            key: 'from_address',
            label: 'admin.settings.fields.from_address',
            type: 'email',
            default: '',
            help: 'admin.settings.field_help.from_address',
            sort: 20,
        ));
        $admin->settingsField(new SettingsField(
            group: 'mail',
            key: 'reply_to',
            label: 'admin.settings.fields.reply_to',
            type: 'email',
            default: '',
            help: 'admin.settings.field_help.reply_to',
            sort: 30,
        ));

        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'google_places_api_key',
            label: 'admin.settings.fields.google_places_api_key',
            type: 'password',
            default: '',
            help: 'admin.settings.field_help.google_places_api_key',
            sort: 15,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'customer_registration',
            label: 'admin.settings.fields.customer_registration',
            type: 'select',
            default: 'optional',
            options: ['disabled', 'optional', 'required'],
            help: 'admin.settings.field_help.customer_registration',
            sort: 10,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'order_number_prefix',
            label: 'admin.settings.fields.order_number_prefix',
            type: 'string',
            default: 'AGO',
            sort: 20,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'invoice_number_prefix',
            label: 'admin.settings.fields.invoice_number_prefix',
            type: 'string',
            default: 'INV',
            sort: 25,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'credit_note_number_prefix',
            label: 'admin.settings.fields.credit_note_number_prefix',
            type: 'string',
            default: 'CN',
            sort: 26,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'seller_name',
            label: 'admin.settings.fields.seller_name',
            type: 'string',
            default: '',
            help: 'admin.settings.field_help.seller_name',
            sort: 27,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'seller_address',
            label: 'admin.settings.fields.seller_address',
            type: 'text',
            default: '',
            help: 'admin.settings.field_help.seller_address',
            sort: 28,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'seller_vat_number',
            label: 'admin.settings.fields.seller_vat_number',
            type: 'string',
            default: '',
            help: 'admin.settings.field_help.seller_vat_number',
            sort: 28,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'seller_company_number',
            label: 'admin.settings.fields.seller_company_number',
            type: 'string',
            default: '',
            help: 'admin.settings.field_help.seller_company_number',
            sort: 28,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'unpaid_order_cancel_after_days',
            label: 'admin.settings.fields.unpaid_order_cancel_after_days',
            type: 'integer',
            default: 0,
            help: 'admin.settings.field_help.unpaid_order_cancel_after_days',
            sort: 29,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'subscription_invoice_lead_days',
            label: 'admin.settings.fields.subscription_invoice_lead_days',
            type: 'integer',
            default: 7,
            help: 'admin.settings.field_help.subscription_invoice_lead_days',
            sort: 30,
            max: 31,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'subscription_auto_charge',
            label: 'admin.settings.fields.subscription_auto_charge',
            type: 'boolean',
            default: true,
            help: 'admin.settings.field_help.subscription_auto_charge',
            sort: 31,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'subscription_retry_max',
            label: 'admin.settings.fields.subscription_retry_max',
            type: 'integer',
            default: 3,
            help: 'admin.settings.field_help.subscription_retry_max',
            sort: 32,
            min: 1,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'subscription_retry_hours',
            label: 'admin.settings.fields.subscription_retry_hours',
            type: 'integer',
            default: 24,
            help: 'admin.settings.field_help.subscription_retry_hours',
            sort: 33,
            min: 1,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'subscription_retry_exhausted',
            label: 'admin.settings.fields.subscription_retry_exhausted',
            type: 'select',
            default: 'manual',
            help: 'admin.settings.field_help.subscription_retry_exhausted',
            sort: 34,
            options: ['manual', 'cancel_at_period_end'],
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'subscription_consolidation_window_days',
            label: 'admin.settings.fields.subscription_consolidation_window_days',
            type: 'integer',
            default: 31,
            help: 'admin.settings.field_help.subscription_consolidation_window_days',
            sort: 34,
            min: 1,
            max: 31,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'enable_reviews',
            label: 'admin.settings.fields.enable_reviews',
            type: 'boolean',
            default: true,
            help: 'admin.settings.field_help.enable_reviews',
            sort: 30,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'referrals_enabled',
            label: 'admin.settings.fields.referrals_enabled',
            type: 'boolean',
            default: true,
            help: 'admin.settings.field_help.referrals_enabled',
            sort: 35,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'referral_reward_percentage',
            label: 'admin.settings.fields.referral_reward_percentage',
            type: 'percentage',
            default: 10,
            help: 'admin.settings.field_help.referral_reward_percentage',
            sort: 36,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'referral_window_days',
            label: 'admin.settings.fields.referral_window_days',
            type: 'integer',
            default: 30,
            help: 'admin.settings.field_help.referral_window_days',
            sort: 37,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'tax_enabled',
            label: 'admin.settings.fields.tax_enabled',
            type: 'boolean',
            default: true,
            help: 'admin.settings.field_help.tax_enabled',
            sort: 38,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'automatic_tax_rates',
            label: 'admin.settings.fields.automatic_tax_rates',
            type: 'boolean',
            default: true,
            help: 'admin.settings.field_help.automatic_tax_rates',
            sort: 39,
        ));
        $admin->settingsField(new SettingsField(
            group: 'store',
            key: 'prices_include_tax',
            label: 'admin.settings.fields.prices_include_tax',
            type: 'boolean',
            default: false,
            help: 'admin.settings.field_help.prices_include_tax',
            sort: 40,
        ));
    }
}
