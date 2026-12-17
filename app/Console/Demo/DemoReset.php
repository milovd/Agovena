<?php

declare(strict_types=1);

namespace App\Console\Demo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Empties the store data a demo reseed replaces. Store configuration outside these tables
 * (settings, customer property definitions) is kept.
 */
final class DemoReset
{
    /** @var list<string> */
    public const TABLES = [
        'audit_logs',
        'back_in_stock_subscriptions',
        'categories',
        'consent_event_categories',
        'consent_events',
        'credit_note_items',
        'credit_notes',
        'customer_addresses',
        'customer_credit_accounts',
        'customer_credit_entries',
        'customer_password_reset_tokens',
        // Property definitions are store configuration (including the default address
        // fields), so a reseed keeps them; only the customers' values are demo data.
        'customer_property_values',
        'customers',
        'digital_assets',
        'digital_entitlements',
        'digital_secret_deliveries',
        'digital_secret_items',
        'discount_codes',
        'discount_redemptions',
        'domain_registrations',
        'email_logs',
        'event_performances',
        'event_ticket_types',
        'event_tickets',
        'events',
        'import_identity_reservations',
        'import_rows',
        'import_runs',
        'inventory_reservations',
        'inventory_stocks',
        'invoice_items',
        'invoices',
        'menu_items',
        'menus',
        'model_has_permissions',
        'model_has_roles',
        'mollie_mandates',
        'notifications',
        'notification_preferences',
        'oauth_identities',
        'order_item_runtime_secrets',
        'order_items',
        'orders',
        'pages',
        'password_reset_tokens',
        'payment_attempts',
        'payment_webhook_events',
        'payments',
        'paypal_payment_authorizations',
        'personal_access_tokens',
        'postnl_shipments',
        'product_capabilities',
        'product_currency_prices',
        'product_images',
        'product_option_choices',
        'product_options',
        'product_plan_change_requests',
        'product_plan_changes',
        'products',
        'provisioning_capacity_locks',
        'provisioning_capacity_reservations',
        'provisioning_servers',
        'proxmox_vms',
        'pterodactyl_servers',
        'push_subscriptions',
        'queue_outboxes',
        'referral_attributions',
        'referral_codes',
        'referral_visits',
        'refunds',
        'return_request_items',
        'return_requests',
        'security_user_suspensions',
        'staff_users',
        'service_instance_runtime_secrets',
        'service_instances',
        'sessions',
        'shipment_items',
        'shipments',
        'shipping_methods',
        'shipping_zones',
        'stripe_payment_authorizations',
        'subscription_renewals',
        'subscriptions',
        'tax_rates',
        'ticket_message_attachments',
        'ticket_messages',
        'tickets',
        'user_notifications',
        'users',
        'webhook_deliveries',

    ];

    public function reset(): void
    {
        Schema::withoutForeignKeyConstraints(function (): void {
            foreach (self::TABLES as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }
        });

        // Public demo images are immutable. Deleting an in-flight image can leave a pending-deletion file on Windows.
        Storage::disk('local')->delete('demo/downloads/agovena_automation_starter.py');
    }
}
