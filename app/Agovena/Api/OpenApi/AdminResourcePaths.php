<?php

declare(strict_types=1);

namespace App\Agovena\Api\OpenApi;

/**
 * Core management paths: products, categories, customers, orders, invoices,
 * credit notes, discounts, support tickets, webhooks and settings.
 *
 * @internal Used by OpenApiDocument only.
 */
final class AdminResourcePaths implements PathGroup
{
    public function __construct(private readonly SpecBuilder $spec) {}

    /** @return array<string, mixed> */
    public function paths(): array
    {
        $enum = static fn (array $values): array => ['type' => 'string', 'enum' => $values];
        $int = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $date = ['type' => 'string', 'format' => 'date'];

        return [
            '/admin/products' => [
                'get' => $this->spec->adminOp('Admin: Products', 'List products', 'products.view', [
                    'parameters' => $this->spec->listParameters(
                        ['status' => $enum(['draft', 'active']), 'category_id' => $int, 'sku' => ['type' => 'string']],
                        ['id', 'name', 'slug', 'sku', 'status', 'price_amount', 'created_at', 'updated_at'],
                        'Searches name, slug and SKU.',
                    ),
                    'responses' => ['200' => $this->spec->paginated('Paginated products', 'AdminProduct')],
                ]),
                'post' => $this->spec->adminOp('Admin: Products', 'Create a product', 'products.create', [
                    'requestBody' => $this->spec->refBody('AdminProductInput'),
                    'responses' => ['201' => $this->spec->resource('Product', 'AdminProduct'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/admin/products/{product}' => [
                'get' => $this->spec->adminOp('Admin: Products', 'Product detail', 'products.view', [
                    'parameters' => [$this->spec->pathParam('product')],
                    'responses' => ['200' => $this->spec->resource('Product', 'AdminProduct'), '404' => $this->spec->errorResponse('Not found')],
                ]),
                'patch' => $this->spec->adminOp('Admin: Products', 'Update a product (partial)', 'products.update', [
                    'parameters' => [$this->spec->pathParam('product')],
                    'requestBody' => $this->spec->refBody('AdminProductInput', false),
                    'responses' => ['200' => $this->spec->resource('Product', 'AdminProduct'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
                'delete' => $this->spec->adminOp('Admin: Products', 'Delete a product (refused when referenced by orders)', 'products.delete', [
                    'parameters' => [$this->spec->pathParam('product')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Referenced by orders')],
                ]),
            ],
            '/admin/products/{product}/status' => [
                'patch' => $this->spec->adminOp('Admin: Products', 'Publish or unpublish a product (audited)', 'products.update', [
                    'parameters' => [$this->spec->pathParam('product')],
                    'requestBody' => $this->spec->jsonBody(['status' => $enum(['draft', 'active'])], ['status']),
                    'responses' => ['200' => $this->spec->resource('Product', 'AdminProduct'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/admin/categories' => [
                'get' => $this->spec->adminOp('Admin: Categories', 'List categories', 'categories.view', [
                    'parameters' => $this->spec->listParameters(['is_active' => $bool, 'parent_id' => $int], ['id', 'name', 'slug', 'is_active', 'created_at', 'updated_at'], 'Searches name and slug. Default sort: name.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated categories', 'AdminCategory')],
                ]),
                'post' => $this->spec->adminOp('Admin: Categories', 'Create a category', 'categories.create', [
                    'requestBody' => $this->spec->refBody('AdminCategoryInput'),
                    'responses' => ['201' => $this->spec->resource('Category', 'AdminCategory'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/admin/categories/{category}' => [
                'get' => $this->spec->adminOp('Admin: Categories', 'Category detail', 'categories.view', [
                    'parameters' => [$this->spec->pathParam('category')],
                    'responses' => ['200' => $this->spec->resource('Category', 'AdminCategory'), '404' => $this->spec->errorResponse('Not found')],
                ]),
                'patch' => $this->spec->adminOp('Admin: Categories', 'Update a category (partial)', 'categories.update', [
                    'parameters' => [$this->spec->pathParam('category')],
                    'requestBody' => $this->spec->refBody('AdminCategoryInput', false),
                    'responses' => ['200' => $this->spec->resource('Category', 'AdminCategory'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
                'delete' => $this->spec->adminOp('Admin: Categories', 'Delete a category (refused with products or children)', 'categories.delete', [
                    'parameters' => [$this->spec->pathParam('category')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Has products or children')],
                ]),
            ],
            '/admin/customers' => [
                'get' => $this->spec->adminOp('Admin: Customers', 'List customers', 'customers.view', [
                    'parameters' => $this->spec->listParameters(['status' => $enum(['active', 'anonymized']), 'email' => ['type' => 'string']], ['id', 'name', 'email', 'created_at', 'updated_at'], 'Searches name and email.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated customers', 'AdminCustomer')],
                ]),
                'post' => $this->spec->adminOp('Admin: Customers', 'Create a customer account', 'customers.manage', [
                    'requestBody' => $this->spec->jsonBody([
                        'name' => ['type' => 'string'],
                        'email' => ['type' => 'string', 'format' => 'email'],
                        'password' => ['type' => 'string', 'nullable' => true, 'description' => 'Optional. When sent it must meet the password policy: at least 10 characters with an uppercase letter, a lowercase letter, a number and a special character. A random password is generated when omitted; the customer can use the password reset flow.'],
                        'email_verified' => ['type' => 'boolean', 'description' => 'Defaults to true.'],
                    ], ['name', 'email']),
                    'responses' => ['201' => $this->spec->resource('Customer', 'AdminCustomer'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/admin/customers/{customer}' => [
                'get' => $this->spec->adminOp('Admin: Customers', 'Customer detail', 'customers.view', [
                    'parameters' => [$this->spec->pathParam('customer')],
                    'responses' => ['200' => $this->spec->resource('Customer', 'AdminCustomer'), '404' => $this->spec->errorResponse('Not found')],
                ]),
                'patch' => $this->spec->adminOp('Admin: Customers', 'Update name or email (an email change resets verification)', 'customers.manage', [
                    'parameters' => [$this->spec->pathParam('customer')],
                    'requestBody' => $this->spec->jsonBody(['name' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email']]),
                    'responses' => ['200' => $this->spec->resource('Customer', 'AdminCustomer'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Validation error, anonymized customer or an Admin account the token owner may not change (errors.customer)')],
                ]),
            ],
            '/admin/orders' => [
                'get' => $this->spec->adminOp('Admin: Orders', 'List orders', 'orders.view', [
                    'parameters' => $this->spec->listParameters(
                        ['status' => $enum(['pending', 'paid', 'cancelled']), 'customer_id' => $int, 'created_from' => $date, 'created_to' => $date],
                        ['id', 'number', 'status', 'total_amount', 'created_at', 'updated_at'],
                        'Searches number, customer name and customer email.',
                    ),
                    'responses' => ['200' => $this->spec->paginated('Paginated orders', 'AdminOrder')],
                ]),
            ],
            '/admin/orders/{order}' => [
                'get' => $this->spec->adminOp('Admin: Orders', 'Order detail', 'orders.view', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'responses' => ['200' => $this->spec->resource('Order', 'AdminOrder'), '404' => $this->spec->errorResponse('Not found')],
                ]),
                'delete' => $this->spec->adminOp('Admin: Orders', 'Delete an order (only when the domain allows it; audited)', 'orders.delete', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Not deletable')],
                ]),
            ],
            '/admin/orders/{order}/payments' => [
                'post' => $this->spec->adminOp('Admin: Orders', 'Record a manual payment (marks the order paid, issues the invoice, fires webhooks)', 'payments.record', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'requestBody' => $this->spec->jsonBody(['reference' => ['type' => 'string', 'nullable' => true, 'maxLength' => 191]]),
                    'responses' => ['200' => $this->spec->resource('Order', 'AdminOrder'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Cannot record payment')],
                ]),
            ],
            '/admin/orders/{order}/cancel' => [
                'post' => $this->spec->adminOp('Admin: Orders', 'Cancel an unpaid order', ['orders.cancel', 'invoices.void'], [
                    'parameters' => [$this->spec->pathParam('order')],
                    'responses' => ['200' => $this->spec->resource('Order', 'AdminOrder'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Order is paid or already cancelled')],
                ]),
            ],
            '/admin/invoices' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'List invoices', 'invoices.view', [
                    'parameters' => $this->spec->listParameters(
                        ['status' => $enum(['issued', 'paid', 'void']), 'customer_id' => $int, 'order_id' => $int, 'issued_from' => $date, 'issued_to' => $date],
                        ['id', 'number', 'status', 'issued_at', 'total_amount', 'created_at'],
                        'Searches number, customer name and customer email.',
                    ),
                    'responses' => ['200' => $this->spec->paginated('Paginated invoices', 'AdminInvoice')],
                ]),
            ],
            '/admin/invoices/{invoice}' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'Invoice detail', 'invoices.view', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'responses' => ['200' => $this->spec->resource('Invoice', 'AdminInvoice'), '404' => $this->spec->errorResponse('Not found')],
                ]),
                'delete' => $this->spec->adminOp('Admin: Invoices', 'Delete an invoice (only when the domain allows it; audited)', 'invoices.delete', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Not deletable')],
                ]),
            ],
            '/admin/invoices/{invoice}/pdf' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'Download the invoice PDF', 'invoices.view', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'responses' => ['200' => $this->spec->pdf(), '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/admin/invoices/{invoice}/void' => [
                'post' => $this->spec->adminOp('Admin: Invoices', 'Void an issued, unpaid invoice', 'invoices.void', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'responses' => ['200' => $this->spec->resource('Invoice', 'AdminInvoice'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Cannot void')],
                ]),
            ],
            '/admin/credit-notes' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'List credit notes', 'invoices.view', [
                    'parameters' => $this->spec->listParameters(['customer_id' => $int, 'invoice_id' => $int, 'order_id' => $int], ['id', 'number', 'issued_at', 'total_amount', 'created_at'], 'Searches number, customer name and customer email.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated credit notes')],
                ]),
            ],
            '/admin/credit-notes/{creditNote}' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'Credit note detail', 'invoices.view', [
                    'parameters' => [$this->spec->pathParam('creditNote')],
                    'responses' => ['200' => ['description' => 'Credit note'], '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/admin/credit-notes/{creditNote}/pdf' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'Download the credit note PDF', 'invoices.view', [
                    'parameters' => [$this->spec->pathParam('creditNote')],
                    'responses' => ['200' => $this->spec->pdf(), '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/admin/discounts' => [
                'get' => $this->spec->adminOp('Admin: Discounts', 'List discount codes', 'discounts.view', [
                    'parameters' => $this->spec->listParameters(['is_active' => $bool, 'type' => $enum(['fixed', 'percent'])], ['id', 'code', 'type', 'value', 'starts_at', 'ends_at', 'is_active', 'created_at'], 'Searches the code.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated discount codes', 'DiscountCode')],
                ]),
                'post' => $this->spec->adminOp('Admin: Discounts', 'Create a discount code', 'discounts.manage', [
                    'requestBody' => $this->spec->jsonBody($this->discountInputProperties(), ['code', 'type', 'value']),
                    'responses' => ['201' => $this->spec->resource('Discount code', 'DiscountCode'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/admin/discounts/{discount}' => [
                'get' => $this->spec->adminOp('Admin: Discounts', 'Discount code detail', 'discounts.view', [
                    'parameters' => [$this->spec->pathParam('discount')],
                    'responses' => ['200' => $this->spec->resource('Discount code', 'DiscountCode'), '404' => $this->spec->errorResponse('Not found')],
                ]),
                'patch' => $this->spec->adminOp('Admin: Discounts', 'Update a discount code (partial)', 'discounts.manage', [
                    'parameters' => [$this->spec->pathParam('discount')],
                    'requestBody' => $this->spec->jsonBody($this->discountInputProperties()),
                    'responses' => ['200' => $this->spec->resource('Discount code', 'DiscountCode'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
                'delete' => $this->spec->adminOp('Admin: Discounts', 'Delete a discount code (refused once redeemed)', 'discounts.manage', [
                    'parameters' => [$this->spec->pathParam('discount')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Already redeemed')],
                ]),
            ],
            '/admin/support-tickets' => [
                'get' => $this->spec->adminOp('Admin: Support', 'List support tickets', 'tickets.view', [
                    'parameters' => $this->spec->listParameters(
                        ['status' => $enum(['open', 'pending', 'answered', 'closed']), 'priority' => $enum(['low', 'normal', 'high']), 'customer_id' => $int, 'assigned_staff_user_id' => $int, 'unassigned' => $bool],
                        ['id', 'number', 'status', 'priority', 'last_reply_at', 'created_at'],
                        'Searches number and subject. Default sort: -last_reply_at.',
                    ),
                    'responses' => ['200' => $this->spec->paginated('Paginated tickets', 'AdminTicket')],
                ]),
            ],
            '/admin/support-tickets/{ticket}' => [
                'get' => $this->spec->adminOp('Admin: Support', 'Ticket detail including internal notes', 'tickets.view', [
                    'parameters' => [$this->spec->pathParam('ticket')],
                    'responses' => ['200' => $this->spec->resource('Ticket', 'AdminTicket'), '404' => $this->spec->errorResponse('Not found')],
                ]),
                'patch' => $this->spec->adminOp('Admin: Support', 'Change status, priority or assignee', 'tickets.manage', [
                    'parameters' => [$this->spec->pathParam('ticket')],
                    'requestBody' => $this->spec->jsonBody([
                        'status' => $enum(['open', 'pending', 'answered', 'closed']),
                        'priority' => $enum(['low', 'normal', 'high']),
                        'assigned_staff_user_id' => ['type' => 'integer', 'nullable' => true],
                    ]),
                    'responses' => ['200' => $this->spec->resource('Ticket', 'AdminTicket'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/admin/support-tickets/{ticket}/messages' => [
                'post' => $this->spec->adminOp('Admin: Support', 'Reply as staff or add an internal note', 'tickets.manage', [
                    'parameters' => [$this->spec->pathParam('ticket')],
                    'requestBody' => $this->spec->jsonBody([
                        'body' => ['type' => 'string', 'maxLength' => 20000],
                        'is_internal' => ['type' => 'boolean', 'description' => 'Internal notes are never shown to the customer and do not change the ticket status.'],
                    ], ['body']),
                    'responses' => ['201' => $this->spec->resource('Ticket', 'AdminTicket'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/admin/webhooks' => [
                'get' => $this->spec->adminOp('Admin: Webhooks', 'List outbound webhook endpoints', 'webhooks.view', [
                    'parameters' => $this->spec->listParameters(['active' => $bool], ['id', 'name', 'active', 'failure_count', 'last_delivered_at', 'created_at'], 'Searches name and URL.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated endpoints', 'WebhookEndpoint')],
                ]),
                'post' => $this->spec->adminOp('Admin: Webhooks', 'Create an outbound webhook endpoint', 'webhooks.manage', [
                    'requestBody' => $this->spec->jsonBody($this->webhookInputProperties(), ['name', 'url', 'events']),
                    'responses' => ['201' => $this->spec->resource('Endpoint', 'WebhookEndpoint'), '422' => $this->spec->errorResponse('Validation error or disallowed URL')],
                ]),
            ],
            '/admin/webhooks/events' => [
                'get' => $this->spec->adminOp('Admin: Webhooks', 'Webhook events: names, documented schemas (Core and enabled Modules) and groups', 'webhooks.view', [
                    'responses' => ['200' => ['description' => 'Event names in data, their schemas in definitions', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
                        'data' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Names a webhook can subscribe to.'],
                        'definitions' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/WebhookEventDefinition']],
                        'groups' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'key' => ['type' => 'string'],
                            'label' => ['type' => 'string'],
                            'events' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ]]],
                    ]]]]]],
                ]),
            ],
            '/admin/webhooks/{webhook}' => [
                'get' => $this->spec->adminOp('Admin: Webhooks', 'Endpoint detail', 'webhooks.view', [
                    'parameters' => [$this->spec->pathParam('webhook')],
                    'responses' => ['200' => $this->spec->resource('Endpoint', 'WebhookEndpoint'), '404' => $this->spec->errorResponse('Not found')],
                ]),
                'patch' => $this->spec->adminOp('Admin: Webhooks', 'Update an endpoint (partial; omit secret to keep it)', 'webhooks.manage', [
                    'parameters' => [$this->spec->pathParam('webhook')],
                    'requestBody' => $this->spec->jsonBody($this->webhookInputProperties()),
                    'responses' => ['200' => $this->spec->resource('Endpoint', 'WebhookEndpoint'), '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Validation error or disallowed URL')],
                ]),
                'delete' => $this->spec->adminOp('Admin: Webhooks', 'Delete an endpoint', 'webhooks.manage', [
                    'parameters' => [$this->spec->pathParam('webhook')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/admin/webhooks/{webhook}/deliveries' => [
                'get' => $this->spec->adminOp('Admin: Webhooks', 'Recent deliveries of an endpoint with their status (no payloads)', 'webhooks.view', [
                    'parameters' => [$this->spec->pathParam('webhook'), ...$this->spec->listParameters([
                        'status' => ['type' => 'string', 'enum' => ['queued', 'in_progress', 'retrying', 'delivered', 'dead_letter', 'skipped']],
                        'event' => ['type' => 'string'],
                    ], ['id', 'created_at', 'status', 'event_type'], 'Searches delivery id and event name.')],
                    'responses' => ['200' => $this->spec->paginated('Paginated deliveries', 'WebhookDelivery'), '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/admin/webhooks/{webhook}/test' => [
                'post' => $this->spec->adminOp('Admin: Webhooks', 'Send a test message (webhook.test), also to a disabled endpoint', 'webhooks.manage', [
                    'parameters' => [$this->spec->pathParam('webhook')],
                    'responses' => ['202' => $this->spec->resource('The test delivery; on the sync queue it is already delivered or failed', 'WebhookDelivery'), '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/admin/settings/store' => [
                'get' => $this->spec->adminOp('Admin: Settings', 'Store information (non-secret general and store settings)', 'settings.view', [
                    'responses' => ['200' => ['description' => 'Settings grouped by general and store', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'object', 'properties' => ['general' => ['type' => 'object'], 'store' => ['type' => 'object']]]]]]]]],
                ]),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function discountInputProperties(): array
    {
        return [
            'code' => ['type' => 'string', 'description' => 'Stored upper-cased.'],
            'type' => ['type' => 'string', 'enum' => ['fixed', 'percent']],
            'value' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Minor units for fixed, 0-100 for percent.'],
            'currency' => ['type' => 'string', 'nullable' => true, 'description' => 'Required for fixed discounts.'],
            'starts_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
            'ends_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
            'max_uses' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1],
            'max_uses_per_customer' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1],
            'min_subtotal_amount' => ['type' => 'integer', 'minimum' => 0],
            'is_active' => ['type' => 'boolean'],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function webhookInputProperties(): array
    {
        return [
            'name' => ['type' => 'string', 'maxLength' => 120],
            'destination' => ['type' => 'string', 'enum' => ['http', 'discord'], 'description' => 'Defaults to http.'],
            'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Public HTTPS URL without credentials; private and loopback addresses are refused. Discord needs a https://discord.com/api/webhooks/... URL.'],
            'secret' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Used to sign deliveries. Write only. Required for http; optional for discord (generated when left out).'],
            'events' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Event names from GET /admin/webhooks/events, or ["*"] for every event including events added later.'],
            'include_personal_data' => ['type' => 'boolean', 'description' => 'Send customer names, email addresses and ticket subjects. Defaults to false.'],
            'active' => ['type' => 'boolean'],
        ];
    }
}
