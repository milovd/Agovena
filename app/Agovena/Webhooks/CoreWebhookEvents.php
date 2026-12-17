<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

/**
 * The webhook events Core sends. Module events come from a WebhookEventSource.
 *
 * Every payload is data-minimal: ids, numbers, statuses and amounts. Names and email addresses
 * are personal fields and only reach webhooks that include customer details. Invoice lines,
 * addresses, message bodies, secrets and payment details are never part of an event.
 */
final class CoreWebhookEvents
{
    public const TEST_EVENT = 'webhook.test';

    /** @return list<WebhookEventDefinition> */
    public static function definitions(): array
    {
        return [
            ...self::orders(),
            ...self::payments(),
            ...self::invoices(),
            ...self::customers(),
            ...self::subscriptions(),
            ...self::support(),
            ...self::inventory(),
            ...self::operations(),
            new WebhookEventDefinition(
                name: self::TEST_EVENT,
                group: 'system',
                label: 'admin.webhooks.catalog.webhook_test',
                groupLabel: 'admin.webhooks.groups.system',
                description: 'A test message sent from Admin or the API to check the endpoint.',
                fields: [
                    self::string('message', 'A short test message.', label: 'admin.webhooks.fields.message', inline: false),
                    self::string('webhook_name', 'The name of the webhook that sent the test.', label: 'admin.webhooks.fields.webhook_name'),
                ],
                tone: 'neutral',
                adminRoute: 'admin.webhooks.index',
                subscribable: false,
            ),
        ];
    }

    /** @return list<WebhookEventDefinition> */
    private static function orders(): array
    {
        $fields = static fn (): array => [
            self::integer('order_id', 'Order id.'),
            self::string('order_number', 'Order number shown to the customer.', label: 'admin.webhooks.fields.order_number'),
            self::enum('status', 'Order status: pending, paid or cancelled.', label: 'admin.webhooks.fields.status'),
            self::enum('payment_status', 'Status of the order payment, when there is one.', nullable: true, label: 'admin.webhooks.fields.payment_status'),
            self::money('total', 'Order total in minor units (cents).', label: 'admin.webhooks.fields.total'),
            self::currency(),
            self::integer('item_count', 'Number of items on the order.', label: 'admin.webhooks.fields.item_count'),
            self::integer('customer_id', 'Customer id, empty for guest orders.', nullable: true),
            ...self::customerContact(),
        ];

        return [
            self::orderEvent('order.created', 'order_created', 'A customer or staff member placed an order.', 'info', $fields()),
            self::orderEvent('order.paid', 'order_paid', 'The order is fully paid.', 'success', $fields()),
            self::orderEvent('order.cancelled', 'order_cancelled', 'The order was cancelled.', 'warning', $fields()),
            self::orderEvent('order.refunded', 'order_refunded', 'The order payment is fully refunded.', 'warning', [
                self::integer('order_id', 'Order id.'),
                self::string('order_number', 'Order number shown to the customer.', label: 'admin.webhooks.fields.order_number'),
                self::money('refunded_total', 'Refunded amount in minor units.', label: 'admin.webhooks.fields.refunded_total'),
                self::money('total', 'Order total in minor units.', label: 'admin.webhooks.fields.total'),
                self::currency(),
                self::integer('customer_id', 'Customer id, empty for guest orders.', nullable: true),
                ...self::customerContact(),
            ]),
        ];
    }

    /** @return list<WebhookEventDefinition> */
    private static function payments(): array
    {
        return [
            self::event('payment.recorded', 'payments', 'payment_recorded', 'A payment was received for an order.', 'success', [
                self::integer('payment_id', 'Payment id.'),
                self::integer('order_id', 'Order id.'),
                self::string('order_number', 'Order number.', nullable: true, label: 'admin.webhooks.fields.order_number'),
                self::enum('status', 'Payment status.', label: 'admin.webhooks.fields.status'),
                self::money('amount', 'Amount in minor units.', label: 'admin.webhooks.fields.amount'),
                self::currency(),
                self::string('gateway', 'Id of the payment Extension or method that took the payment.', nullable: true, label: 'admin.webhooks.fields.gateway'),
            ], 'admin.orders.show', 'order_id', 'order_number'),
            self::event('payment.failed', 'payments', 'payment_failed', 'A payment attempt failed at the payment provider. Cancelled and expired attempts are not sent.', 'danger', [
                self::integer('payment_id', 'Payment id.'),
                self::integer('order_id', 'Order id.'),
                self::string('order_number', 'Order number.', nullable: true, label: 'admin.webhooks.fields.order_number'),
                self::money('amount', 'Amount in minor units.', label: 'admin.webhooks.fields.amount'),
                self::currency(),
                self::string('gateway', 'Id of the payment Extension that reported the failure.', nullable: true, label: 'admin.webhooks.fields.gateway'),
            ], 'admin.orders.show', 'order_id', 'order_number'),
            self::event('refund.recorded', 'payments', 'refund_recorded', 'A refund was completed, in full or in part.', 'warning', [
                self::integer('refund_id', 'Refund id.'),
                self::integer('order_id', 'Order id.'),
                self::string('order_number', 'Order number.', nullable: true, label: 'admin.webhooks.fields.order_number'),
                self::money('amount', 'Refunded amount in minor units.', label: 'admin.webhooks.fields.amount'),
                self::currency(),
                self::enum('status', 'Refund status.', label: 'admin.webhooks.fields.status'),
            ], 'admin.orders.show', 'order_id', 'order_number'),
        ];
    }

    /** @return list<WebhookEventDefinition> */
    private static function invoices(): array
    {
        $fields = static fn (array $extra = []): array => [
            self::integer('invoice_id', 'Invoice id.'),
            self::string('invoice_number', 'Invoice number.', label: 'admin.webhooks.fields.invoice_number'),
            self::integer('order_id', 'Order id, when the invoice belongs to an order.', nullable: true),
            self::enum('status', 'Invoice status: issued, paid or void.', label: 'admin.webhooks.fields.status'),
            self::money('total', 'Invoice total in minor units.', label: 'admin.webhooks.fields.total'),
            self::currency(),
            new WebhookField('due_date', 'date', 'Due date, when the invoice has one.', nullable: true, label: 'admin.webhooks.fields.due_date'),
            ...$extra,
            self::integer('customer_id', 'Customer id.', nullable: true),
            ...self::customerContact(),
        ];

        return [
            self::event('invoice.issued', 'invoices', 'invoice_issued', 'A numbered invoice was issued. Invoice lines and addresses are never sent.', 'info', $fields(), 'admin.invoices.show', 'invoice_id', 'invoice_number'),
            self::event('invoice.paid', 'invoices', 'invoice_paid', 'An invoice became paid, also when it was issued for an order that was already paid.', 'success', $fields(), 'admin.invoices.show', 'invoice_id', 'invoice_number'),
            self::event('invoice.overdue', 'invoices', 'invoice_overdue', 'An issued invoice passed its due date without payment. Sent once per invoice.', 'danger', $fields([
                self::integer('days_overdue', 'Days since the due date.', label: 'admin.webhooks.fields.days_overdue'),
            ]), 'admin.invoices.show', 'invoice_id', 'invoice_number'),
            self::event('invoice.voided', 'invoices', 'invoice_voided', 'An invoice was voided, for example when an order was cancelled or reissued.', 'warning', $fields(), 'admin.invoices.show', 'invoice_id', 'invoice_number'),
            self::event('credit_note.issued', 'invoices', 'credit_note_issued', 'A credit note was issued against a paid invoice.', 'warning', [
                self::integer('credit_note_id', 'Credit note id.'),
                self::string('credit_note_number', 'Credit note number.', nullable: true, label: 'admin.webhooks.fields.credit_note_number'),
                self::integer('invoice_id', 'Invoice id.'),
                self::string('invoice_number', 'Number of the credited invoice.', nullable: true, label: 'admin.webhooks.fields.invoice_number'),
                self::integer('order_id', 'Order id.', nullable: true),
                self::money('amount', 'Credited amount in minor units.', label: 'admin.webhooks.fields.amount'),
                self::currency(),
            ], 'admin.credit-notes.show', 'credit_note_id', 'credit_note_number'),
        ];
    }

    /** @return list<WebhookEventDefinition> */
    private static function customers(): array
    {
        return [
            self::event('customer.registered', 'customers', 'customer_registered', 'A customer account was created: by the customer, through a social login or through the API.', 'success', [
                self::integer('customer_id', 'Customer id.'),
                self::enum('source', 'Where the account was created: storefront, oauth or api.', label: 'admin.webhooks.fields.source'),
                new WebhookField('email_verified', 'boolean', 'Whether the email address is already verified.', label: 'admin.webhooks.fields.email_verified'),
                ...self::customerContact(),
            ], 'admin.customers.show', 'customer_id'),
        ];
    }

    /** @return list<WebhookEventDefinition> */
    private static function subscriptions(): array
    {
        $fields = static fn (array $extra = []): array => [
            self::integer('subscription_id', 'Subscription id.'),
            self::string('subscription_number', 'Subscription number.', label: 'admin.webhooks.fields.subscription_number'),
            self::enum('status', 'Subscription status.', label: 'admin.webhooks.fields.status'),
            self::integer('product_id', 'Product id.', nullable: true),
            self::string('product_name', 'Product name.', nullable: true, label: 'admin.webhooks.fields.product'),
            self::money('price', 'Price per period in minor units.', label: 'admin.webhooks.fields.price'),
            self::currency(),
            self::enum('interval', 'Billing interval: day, week, month or year.'),
            self::integer('interval_count', 'Number of intervals per period.'),
            new WebhookField('current_period_end', 'datetime', 'End of the current period.', nullable: true, label: 'admin.webhooks.fields.current_period_end'),
            ...$extra,
            self::integer('customer_id', 'Customer id.', nullable: true),
            ...self::customerContact(),
        ];

        return [
            self::event('subscription.created', 'subscriptions', 'subscription_created', 'A subscription started after its first order was paid.', 'success', $fields(), 'admin.subscriptions.show', 'subscription_id', 'subscription_number'),
            self::event('subscription.renewed', 'subscriptions', 'subscription_renewed', 'A renewal was paid and the subscription moved to its next period.', 'success', $fields([
                self::integer('order_id', 'Id of the paid renewal order.', nullable: true),
            ]), 'admin.subscriptions.show', 'subscription_id', 'subscription_number'),
            self::event('subscription.renewal_failed', 'subscriptions', 'subscription_renewal_failed', 'An automatic renewal charge failed. Sent for every failed attempt.', 'danger', $fields([
                self::integer('order_id', 'Id of the renewal order.', nullable: true),
                self::integer('attempt', 'Number of the failed charge attempt.', label: 'admin.webhooks.fields.attempt'),
                new WebhookField('will_retry', 'boolean', 'Whether Agovena tries to charge again.', label: 'admin.webhooks.fields.will_retry'),
                new WebhookField('next_retry_at', 'datetime', 'When the next attempt runs.', nullable: true, label: 'admin.webhooks.fields.next_retry_at'),
            ]), 'admin.subscriptions.show', 'subscription_id', 'subscription_number'),
            self::event('subscription.cancelled', 'subscriptions', 'subscription_cancelled', 'A subscription was cancelled, at the end of the period or right away.', 'warning', $fields([
                new WebhookField('at_period_end', 'boolean', 'True when the subscription runs until the end of the current period.', label: 'admin.webhooks.fields.at_period_end'),
            ]), 'admin.subscriptions.show', 'subscription_id', 'subscription_number'),
            self::event('subscription.ended', 'subscriptions', 'subscription_ended', 'A subscription ended and no longer renews.', 'neutral', $fields(), 'admin.subscriptions.show', 'subscription_id', 'subscription_number'),
        ];
    }

    /** @return list<WebhookEventDefinition> */
    private static function support(): array
    {
        $base = static fn (array $extra = []): array => [
            self::integer('ticket_id', 'Ticket id.'),
            self::string('ticket_number', 'Ticket number.', label: 'admin.webhooks.fields.ticket_number'),
            self::enum('status', 'Ticket status.', label: 'admin.webhooks.fields.status'),
            self::enum('priority', 'Ticket priority: low, normal, high or urgent.', label: 'admin.webhooks.fields.priority'),
            ...$extra,
            self::integer('customer_id', 'Customer id.'),
            ...self::customerContact(),
        ];

        return [
            self::event('ticket.created', 'support', 'ticket_created', 'A customer opened a support ticket. The message itself is never sent.', 'info', $base([
                self::string('department', 'Department, when the store uses them.', nullable: true, label: 'admin.webhooks.fields.department'),
                self::integer('order_id', 'Order the ticket is about.', nullable: true),
                new WebhookField('subject', 'string', 'Subject written by the customer. Personal, because customers may write anything.', personal: true, label: 'admin.webhooks.fields.subject', inline: false),
            ]), 'admin.tickets.show', 'ticket_id', 'ticket_number'),
            self::event('ticket.customer_replied', 'support', 'ticket_customer_replied', 'The customer replied to a ticket. The reply itself is never sent.', 'info', $base(), 'admin.tickets.show', 'ticket_id', 'ticket_number'),
            self::event('ticket.closed', 'support', 'ticket_closed', 'A ticket was closed.', 'neutral', $base(), 'admin.tickets.show', 'ticket_id', 'ticket_number'),
        ];
    }

    /** @return list<WebhookEventDefinition> */
    private static function inventory(): array
    {
        $fields = static fn (): array => [
            self::integer('product_id', 'Product id.'),
            self::string('product_name', 'Product name.', label: 'admin.webhooks.fields.product'),
            self::string('sku', 'Stock keeping unit, when set.', nullable: true, label: 'admin.webhooks.fields.sku'),
            self::integer('quantity', 'Quantity in stock now.', label: 'admin.webhooks.fields.quantity'),
            self::integer('threshold', 'Low stock threshold (AGOVENA_LOW_STOCK_THRESHOLD, default 5).'),
        ];

        return [
            self::event('product.low_stock', 'inventory', 'product_low_stock', 'Tracked stock dropped to the low stock threshold or below, and is not zero.', 'warning', $fields(), 'admin.products.edit', 'product_id', 'product_name'),
            self::event('product.out_of_stock', 'inventory', 'product_out_of_stock', 'Tracked stock reached zero.', 'danger', $fields(), 'admin.products.edit', 'product_id', 'product_name'),
        ];
    }

    /** @return list<WebhookEventDefinition> */
    private static function operations(): array
    {
        return [
            self::event('backup.failed', 'operations', 'backup_failed', 'A scheduled or command line backup failed. Only the error code is sent.', 'danger', [
                self::string('error_code', 'Error code of the failed backup.', label: 'admin.webhooks.fields.error_code'),
            ], 'admin.backups'),
            self::event('package.update_available', 'operations', 'package_update_available', 'A newer version of an installed Module or Extension was found. Sent once per version.', 'info', [
                self::string('package_id', 'Package id from its manifest.', label: 'admin.webhooks.fields.package'),
                self::enum('package_kind', 'module or extension.', label: 'admin.webhooks.fields.package_kind'),
                self::string('installed_version', 'Installed version.', nullable: true, label: 'admin.webhooks.fields.installed_version'),
                self::string('available_version', 'Newest available version.', label: 'admin.webhooks.fields.available_version'),
            ], null, null, 'package_id'),
            self::event('maintenance.enabled', 'operations', 'maintenance_enabled', 'The storefront went into maintenance mode.', 'warning', [
                new WebhookField('ends_at', 'datetime', 'Planned end, when set.', nullable: true, label: 'admin.webhooks.fields.ends_at'),
            ], 'admin.maintenance'),
            self::event('maintenance.disabled', 'operations', 'maintenance_disabled', 'The storefront is open again.', 'success', [], 'admin.maintenance'),
        ];
    }

    /** @param list<WebhookField> $fields */
    private static function orderEvent(string $name, string $key, string $description, string $tone, array $fields): WebhookEventDefinition
    {
        return self::event($name, 'orders', $key, $description, $tone, $fields, 'admin.orders.show', 'order_id', 'order_number');
    }

    /** @param list<WebhookField> $fields */
    private static function event(
        string $name,
        string $group,
        string $key,
        string $description,
        string $tone,
        array $fields,
        ?string $adminRoute = null,
        ?string $adminRouteField = null,
        ?string $headlineField = null,
    ): WebhookEventDefinition {
        return new WebhookEventDefinition(
            name: $name,
            group: $group,
            label: 'admin.webhooks.catalog.'.$key,
            groupLabel: 'admin.webhooks.groups.'.$group,
            description: $description,
            fields: $fields,
            tone: $tone,
            adminRoute: $adminRoute,
            adminRouteField: $adminRouteField,
            headlineField: $headlineField,
        );
    }

    /** @return list<WebhookField> */
    public static function customerContact(): array
    {
        return [
            new WebhookField('customer_name', 'string', 'Customer name. Personal: only sent when the webhook includes customer details.', personal: true, nullable: true, label: 'admin.webhooks.fields.customer_name'),
            new WebhookField('customer_email', 'email', 'Customer email address. Personal: only sent when the webhook includes customer details.', personal: true, nullable: true, label: 'admin.webhooks.fields.customer_email'),
        ];
    }

    private static function integer(string $name, string $description, bool $nullable = false, ?string $label = null): WebhookField
    {
        return new WebhookField($name, 'integer', $description, nullable: $nullable, label: $label);
    }

    private static function string(string $name, string $description, bool $nullable = false, ?string $label = null, bool $inline = true): WebhookField
    {
        return new WebhookField($name, 'string', $description, nullable: $nullable, label: $label, inline: $inline);
    }

    private static function enum(string $name, string $description, bool $nullable = false, ?string $label = null): WebhookField
    {
        return new WebhookField($name, 'enum', $description, nullable: $nullable, label: $label);
    }

    private static function money(string $name, string $description, ?string $label = null): WebhookField
    {
        return new WebhookField($name, 'money', $description, label: $label, currencyField: 'currency');
    }

    private static function currency(): WebhookField
    {
        return new WebhookField('currency', 'currency', 'ISO 4217 currency code.');
    }
}
