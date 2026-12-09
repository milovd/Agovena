<?php

declare(strict_types=1);

namespace App\Agovena\Api\OpenApi;

use App\Agovena\Invoices\IssueDebitNote;

/**
 * Management operations: order and invoice actions, debit notes, settings,
 * currencies, tax rates, staff users and roles, subscriptions, returns,
 * shipments, plan changes, audit logs and referrals.
 *
 * @internal Used by OpenApiDocument only.
 */
final class AdminOperationPaths implements PathGroup
{
    public function __construct(private readonly SpecBuilder $spec) {}

    /** @return array<string, mixed> */
    public function paths(): array
    {
        $enum = static fn (array $values): array => ['type' => 'string', 'enum' => $values];
        $int = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $str = ['type' => 'string'];
        $date = ['type' => 'string', 'format' => 'date'];
        $address = ['type' => 'object', 'properties' => array_fill_keys(['name', 'company', 'line1', 'line2', 'city', 'region', 'postal_code', 'country', 'phone'], ['type' => 'string', 'nullable' => true])];
        $orderOk = fn (string $description = 'Order'): array => $this->spec->resource($description, 'AdminOrder');
        $notFound = $this->spec->errorResponse('Not found');
        $invalid = fn (string $description = 'Validation error'): array => $this->spec->errorResponse($description);

        return [
            '/admin/orders' => [
                'post' => $this->spec->adminOp('Admin: Orders', 'Create an order for a customer (priced and placed by the checkout domain)', 'orders.create', [
                    'requestBody' => $this->spec->jsonBody([
                        'customer_id' => $int,
                        'items' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'object', 'required' => ['product_id', 'quantity'], 'properties' => [
                            'product_id' => $int,
                            'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10000],
                            'options' => ['type' => 'object', 'description' => 'Product option selections, as on POST /cart.'],
                        ]]],
                        'billing' => $address,
                        'shipping' => $address,
                        'shipping_same_as_billing' => $bool,
                        'shipping_method_id' => ['type' => 'integer', 'nullable' => true],
                        'payment_method' => ['type' => 'string', 'nullable' => true],
                        'discount_code' => ['type' => 'string', 'nullable' => true],
                        'apply_credit' => $bool,
                        'idempotency_key' => ['type' => 'string', 'maxLength' => 64, 'nullable' => true],
                    ], ['customer_id', 'items', 'billing']),
                    'responses' => ['201' => $orderOk('Created order'), '200' => $orderOk('Existing order for a replayed idempotency_key'), '422' => $invalid()],
                ]),
            ],
            '/admin/orders/{order}' => [
                'patch' => $this->spec->adminOp('Admin: Orders', 'Edit contact details, addresses, due date and lines of an unpaid order', 'orders.update', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'requestBody' => $this->spec->jsonBody([
                        'customer_name' => $str,
                        'customer_email' => ['type' => 'string', 'format' => 'email'],
                        'due_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'billing' => $address,
                        'shipping' => $address,
                        'shipping_same_as_billing' => $bool,
                        'lines' => ['type' => 'array', 'description' => 'Full desired line list. Lines missing from the list are removed; a line without id is added.', 'items' => ['type' => 'object', 'required' => ['product_id', 'quantity', 'unit_amount'], 'properties' => [
                            'id' => ['type' => 'integer', 'nullable' => true],
                            'product_id' => $int,
                            'quantity' => ['type' => 'integer', 'minimum' => 1],
                            'unit_amount' => ['type' => 'integer', 'minimum' => 0],
                        ]]],
                    ]),
                    'responses' => ['200' => $orderOk(), '404' => $notFound, '422' => $invalid('Validation error or the order is no longer editable')],
                ]),
            ],
            '/admin/orders/{order}/customer' => [
                'post' => $this->spec->adminOp('Admin: Orders', 'Move an unpaid order to another customer', 'orders.update', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'requestBody' => $this->spec->jsonBody(['customer_id' => $int], ['customer_id']),
                    'responses' => ['200' => $orderOk(), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/orders/{order}/refunds' => [
                'post' => $this->spec->adminOp('Admin: Orders', 'Refund (part of) a paid order through its payment provider', 'payments.refund', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'requestBody' => $this->spec->jsonBody([
                        'amount' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Minor units.'],
                        'reason' => ['type' => 'string', 'maxLength' => 2000],
                        'credit_note_id' => ['type' => 'integer', 'nullable' => true],
                    ], ['amount', 'reason']),
                    'responses' => ['201' => $this->spec->resource('Refund', 'AdminRefund'), '404' => $notFound, '422' => $invalid('Validation error, nothing refundable or provider refusal')],
                ]),
            ],
            '/admin/orders/{order}/invoice' => [
                'post' => $this->spec->adminOp('Admin: Orders', 'Issue the order invoice when it has none (idempotent)', 'invoices.manage', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'responses' => ['201' => $this->spec->resource('Issued invoice', 'AdminInvoice'), '200' => $this->spec->resource('Existing invoice', 'AdminInvoice'), '404' => $notFound],
                ]),
            ],
            '/admin/orders/{order}/invoice/reissue' => [
                'post' => $this->spec->adminOp('Admin: Orders', 'Void the open invoice and issue a replacement from the current order', 'invoices.manage', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'requestBody' => $this->spec->jsonBody(['reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000]], ['reason']),
                    'responses' => ['201' => $this->spec->resource('Replacement invoice', 'AdminInvoice'), '404' => $notFound, '422' => $invalid('No open invoice or the order is not editable')],
                ]),
            ],
            '/admin/orders/{order}/invoices' => [
                'post' => $this->spec->adminOp('Admin: Orders', 'Link a standalone invoice to an unpaid order', 'invoices.manage', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'requestBody' => $this->spec->jsonBody(['invoice_id' => $int], ['invoice_id']),
                    'responses' => ['200' => $orderOk(), '404' => $notFound, '422' => $invalid('Invoice cannot be linked')],
                ]),
            ],
            '/admin/orders/{order}/invoices/{invoice}' => [
                'delete' => $this->spec->adminOp('Admin: Orders', 'Unlink an invoice from an unpaid order', 'invoices.manage', [
                    'parameters' => [$this->spec->pathParam('order'), $this->spec->pathParam('invoice')],
                    'responses' => ['200' => $orderOk(), '404' => $notFound, '422' => $invalid('Invoice cannot be unlinked')],
                ]),
            ],
            '/admin/invoices/{invoice}/credit-notes' => [
                'post' => $this->spec->adminOp('Admin: Invoices', 'Issue a full or partial credit note on a paid invoice', 'invoices.credit', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'requestBody' => $this->spec->jsonBody([
                        'reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000],
                        'items' => ['type' => 'array', 'description' => 'Omit to credit the remaining invoice total.', 'items' => ['type' => 'object', 'required' => ['invoice_item_id', 'quantity'], 'properties' => [
                            'invoice_item_id' => $int,
                            'quantity' => ['type' => 'integer', 'minimum' => 1],
                        ]]],
                    ], ['reason']),
                    'responses' => ['201' => $this->spec->resource('Credit note', 'AdminCreditNote'), '404' => $notFound, '422' => $invalid('Validation error or nothing left to credit')],
                ]),
            ],
            '/admin/invoices/{invoice}/debit-notes' => [
                'post' => $this->spec->adminOp('Admin: Invoices', 'Issue a debit note (extra charge) on a paid invoice', 'invoices.debit', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'requestBody' => $this->spec->jsonBody([
                        'reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000],
                        'lines' => ['type' => 'array', 'maxItems' => IssueDebitNote::MAX_LINES, 'items' => ['type' => 'object', 'required' => ['label', 'quantity', 'unit_amount'], 'properties' => [
                            'label' => ['type' => 'string', 'maxLength' => 255],
                            'quantity' => ['type' => 'integer', 'minimum' => 1],
                            'unit_amount' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Minor units.'],
                        ]]],
                    ], ['reason', 'lines']),
                    'responses' => ['201' => $this->spec->resource('Debit note', 'AdminDebitNote'), '404' => $notFound, '422' => $invalid('Validation error or invoice not paid')],
                ]),
            ],
            '/admin/debit-notes' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'List debit notes', 'invoices.view', [
                    'parameters' => $this->spec->listParameters(['customer_id' => $int, 'invoice_id' => $int, 'order_id' => $int], ['id', 'number', 'issued_at', 'total_amount', 'created_at'], 'Searches number, customer name and customer email.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated debit notes', 'AdminDebitNote')],
                ]),
            ],
            '/admin/debit-notes/{debitNote}' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'Debit note detail', 'invoices.view', [
                    'parameters' => [$this->spec->pathParam('debitNote')],
                    'responses' => ['200' => $this->spec->resource('Debit note', 'AdminDebitNote'), '404' => $notFound],
                ]),
            ],
            '/admin/debit-notes/{debitNote}/pdf' => [
                'get' => $this->spec->adminOp('Admin: Invoices', 'Download the debit note PDF', 'invoices.view', [
                    'parameters' => [$this->spec->pathParam('debitNote')],
                    'responses' => ['200' => $this->spec->pdf(), '404' => $notFound],
                ]),
            ],
            '/admin/products/{product}/prices' => [
                'patch' => $this->spec->adminOp('Admin: Products', 'Replace the per-currency override prices', 'products.update', [
                    'parameters' => [$this->spec->pathParam('product')],
                    'requestBody' => $this->spec->jsonBody(['currency_prices' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer', 'minimum' => 0], 'description' => 'Currency code keyed minor units; codes left out are removed, {} clears all.']], ['currency_prices']),
                    'responses' => ['200' => $this->spec->resource('Product', 'AdminProduct'), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/products/{product}/images' => [
                'post' => $this->spec->adminOp('Admin: Products', 'Upload gallery photos (multipart, field images[])', 'products.update', [
                    'parameters' => [$this->spec->pathParam('product')],
                    'requestBody' => [
                        'required' => true,
                        'content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'required' => ['images'], 'properties' => [
                            'images' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'string', 'format' => 'binary'], 'description' => 'JPEG, PNG, WebP or GIF, at most 4 MB each.'],
                        ]]]],
                    ],
                    'responses' => ['201' => $this->spec->resource('Product with gallery', 'AdminProduct'), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/products/{product}/images/{image}' => [
                'patch' => $this->spec->adminOp('Admin: Products', 'Make a photo primary or move it up or down', 'products.update', [
                    'parameters' => [$this->spec->pathParam('product'), $this->spec->pathParam('image')],
                    'requestBody' => $this->spec->jsonBody(['primary' => ['type' => 'boolean', 'enum' => [true]], 'move' => $enum(['up', 'down'])]),
                    'responses' => ['200' => $this->spec->resource('Product with gallery', 'AdminProduct'), '404' => $notFound, '422' => $invalid()],
                ]),
                'delete' => $this->spec->adminOp('Admin: Products', 'Remove a gallery photo (the next photo becomes primary)', 'products.update', [
                    'parameters' => [$this->spec->pathParam('product'), $this->spec->pathParam('image')],
                    'responses' => ['200' => $this->spec->resource('Product with gallery', 'AdminProduct'), '404' => $notFound],
                ]),
            ],
            '/admin/settings/groups' => [
                'get' => $this->spec->adminOp('Admin: Settings', 'Settings groups the staff user can open', 'settings.view', [
                    'responses' => ['200' => ['description' => 'Groups', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => $str, 'label' => $str, 'description' => ['type' => 'string', 'nullable' => true]]]]]]]]]],
                ]),
            ],
            '/admin/settings/groups/{group}' => [
                'get' => $this->spec->adminOp('Admin: Settings', 'Fields and values of one settings group (secrets omitted)', 'settings.view', [
                    'parameters' => [$this->spec->pathParam('group', 'string')],
                    'responses' => ['200' => $this->spec->resource('Settings group', 'SettingsGroup'), '404' => $notFound],
                ]),
                'patch' => $this->spec->adminOp('Admin: Settings', 'Change settings in one group (partial; secret and image fields stay Admin-only)', 'settings.update', [
                    'parameters' => [$this->spec->pathParam('group', 'string')],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Field key to new value, for example {"site_name": "Lamp Shop"}.']]]],
                    'responses' => ['200' => $this->spec->resource('Settings group', 'SettingsGroup'), '404' => $notFound, '422' => $invalid('Validation error, unknown or Admin-only field')],
                ]),
            ],
            '/admin/currencies' => [
                'get' => $this->spec->adminOp('Admin: Currencies and taxes', 'List currencies', 'currencies.view', [
                    'parameters' => $this->spec->listParameters(['is_active' => $bool], ['id', 'code', 'name', 'is_active', 'created_at'], 'Searches code and name. Default sort: code.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated currencies', 'AdminCurrency')],
                ]),
                'post' => $this->spec->adminOp('Admin: Currencies and taxes', 'Create a currency', 'currencies.create', [
                    'requestBody' => $this->spec->jsonBody($this->currencyInputProperties(), ['code', 'name', 'precision', 'exchange_rate']),
                    'responses' => ['201' => $this->spec->resource('Currency', 'AdminCurrency'), '422' => $invalid()],
                ]),
            ],
            '/admin/currencies/{currency}' => [
                'get' => $this->spec->adminOp('Admin: Currencies and taxes', 'Currency detail', 'currencies.view', [
                    'parameters' => [$this->spec->pathParam('currency')],
                    'responses' => ['200' => $this->spec->resource('Currency', 'AdminCurrency'), '404' => $notFound],
                ]),
                'patch' => $this->spec->adminOp('Admin: Currencies and taxes', 'Update a currency (partial)', 'currencies.update', [
                    'parameters' => [$this->spec->pathParam('currency')],
                    'requestBody' => $this->spec->jsonBody($this->currencyInputProperties()),
                    'responses' => ['200' => $this->spec->resource('Currency', 'AdminCurrency'), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/tax-rates' => [
                'get' => $this->spec->adminOp('Admin: Currencies and taxes', 'List merchant tax rates', 'taxes.view', [
                    'parameters' => $this->spec->listParameters(['country' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 2]], ['id', 'name', 'country', 'rate_bps', 'created_at'], 'Searches name and country. Default sort: country.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated tax rates', 'AdminTaxRate')],
                ]),
                'post' => $this->spec->adminOp('Admin: Currencies and taxes', 'Create a tax rate', 'taxes.manage', [
                    'requestBody' => $this->spec->jsonBody($this->taxRateInputProperties(), ['name', 'rate_bps']),
                    'responses' => ['201' => $this->spec->resource('Tax rate', 'AdminTaxRate'), '422' => $invalid()],
                ]),
            ],
            '/admin/tax-rates/{taxRate}' => [
                'get' => $this->spec->adminOp('Admin: Currencies and taxes', 'Tax rate detail', 'taxes.view', [
                    'parameters' => [$this->spec->pathParam('taxRate')],
                    'responses' => ['200' => $this->spec->resource('Tax rate', 'AdminTaxRate'), '404' => $notFound],
                ]),
                'patch' => $this->spec->adminOp('Admin: Currencies and taxes', 'Update a tax rate (partial)', 'taxes.manage', [
                    'parameters' => [$this->spec->pathParam('taxRate')],
                    'requestBody' => $this->spec->jsonBody($this->taxRateInputProperties()),
                    'responses' => ['200' => $this->spec->resource('Tax rate', 'AdminTaxRate'), '404' => $notFound, '422' => $invalid()],
                ]),
                'delete' => $this->spec->adminOp('Admin: Currencies and taxes', 'Delete a tax rate', 'taxes.manage', [
                    'parameters' => [$this->spec->pathParam('taxRate')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $notFound],
                ]),
            ],
            '/admin/users' => [
                'get' => $this->spec->adminOp('Admin: Staff and roles', 'List staff users (users with at least one role)', 'users.view', [
                    'parameters' => $this->spec->listParameters(['role' => $str], ['id', 'name', 'email', 'created_at'], 'Searches name and email.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated staff users', 'AdminUser')],
                ]),
                'post' => $this->spec->adminOp('Admin: Staff and roles', 'Create a staff user with one grantable role', 'users.create', [
                    'requestBody' => $this->spec->jsonBody([
                        'name' => $str,
                        'email' => ['type' => 'string', 'format' => 'email'],
                        'password' => ['type' => 'string', 'format' => 'password', 'description' => 'Must meet the password policy: at least 10 characters with an uppercase letter, a lowercase letter, a number and a special character. Write only.'],
                        'role' => $str,
                    ], ['name', 'email', 'password', 'role']),
                    'responses' => ['201' => $this->spec->resource('Staff user', 'AdminUser'), '422' => $invalid('Validation error or role not grantable')],
                ]),
            ],
            '/admin/users/{user}' => [
                'get' => $this->spec->adminOp('Admin: Staff and roles', 'User detail with roles', 'users.view', [
                    'parameters' => [$this->spec->pathParam('user')],
                    'responses' => ['200' => $this->spec->resource('User', 'AdminUser'), '404' => $notFound],
                ]),
                'patch' => $this->spec->adminOp('Admin: Staff and roles', 'Replace the roles of a user', 'users.update', [
                    'parameters' => [$this->spec->pathParam('user')],
                    'requestBody' => $this->spec->jsonBody(['roles' => ['type' => 'array', 'items' => ['type' => 'string']]], ['roles']),
                    'responses' => ['200' => $this->spec->resource('User', 'AdminUser'), '404' => $notFound, '422' => $invalid('Role not grantable, own roles, owner or last owner')],
                ]),
            ],
            '/admin/roles' => [
                'get' => $this->spec->adminOp('Admin: Staff and roles', 'List roles', 'roles.view', [
                    'parameters' => $this->spec->listParameters([], ['id', 'name', 'created_at'], 'Searches the name. Default sort: name.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated roles', 'AdminRole')],
                ]),
                'post' => $this->spec->adminOp('Admin: Staff and roles', 'Create a role from permissions the staff user holds', 'roles.create', [
                    'requestBody' => $this->spec->jsonBody($this->roleInputProperties(), ['name']),
                    'responses' => ['201' => $this->spec->resource('Role', 'AdminRole'), '422' => $invalid()],
                ]),
            ],
            '/admin/roles/{role}' => [
                'get' => $this->spec->adminOp('Admin: Staff and roles', 'Role detail', 'roles.view', [
                    'parameters' => [$this->spec->pathParam('role')],
                    'responses' => ['200' => $this->spec->resource('Role', 'AdminRole'), '404' => $notFound],
                ]),
                'patch' => $this->spec->adminOp('Admin: Staff and roles', 'Rename a role or replace its permissions (partial)', 'roles.update', [
                    'parameters' => [$this->spec->pathParam('role')],
                    'requestBody' => $this->spec->jsonBody($this->roleInputProperties()),
                    'responses' => ['200' => $this->spec->resource('Role', 'AdminRole'), '404' => $notFound, '422' => $invalid()],
                ]),
                'delete' => $this->spec->adminOp('Admin: Staff and roles', 'Delete an unused role', 'roles.delete', [
                    'parameters' => [$this->spec->pathParam('role')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $notFound, '422' => $invalid('Owner role or still assigned')],
                ]),
            ],
            '/admin/subscriptions' => [
                'get' => $this->spec->adminOp('Admin: Subscriptions', 'List subscriptions', 'subscriptions.view', [
                    'parameters' => $this->spec->listParameters(['status' => $enum(['pending', 'active', 'past_due', 'cancelled', 'ended']), 'customer_id' => $int, 'product_id' => $int], ['id', 'number', 'status', 'next_billing_at', 'created_at'], 'Searches number, customer name and customer email.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated subscriptions', 'AdminSubscription')],
                ]),
            ],
            '/admin/subscriptions/{subscription}' => [
                'get' => $this->spec->adminOp('Admin: Subscriptions', 'Subscription detail', 'subscriptions.view', [
                    'parameters' => [$this->spec->pathParam('subscription')],
                    'responses' => ['200' => $this->spec->resource('Subscription', 'AdminSubscription'), '404' => $notFound],
                ]),
            ],
            '/admin/returns' => [
                'get' => $this->spec->adminOp('Admin: Fulfilment', 'List return requests', 'returns.view', [
                    'parameters' => $this->spec->listParameters(['status' => $enum(['requested', 'approved', 'rejected', 'received', 'completed', 'cancelled']), 'order_id' => $int, 'customer_id' => $int], ['id', 'status', 'requested_at', 'created_at'], 'Searches customer email and reason.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated returns', 'AdminReturn')],
                ]),
            ],
            '/admin/returns/{returnRequest}' => [
                'get' => $this->spec->adminOp('Admin: Fulfilment', 'Return request detail', 'returns.view', [
                    'parameters' => [$this->spec->pathParam('returnRequest')],
                    'responses' => ['200' => $this->spec->resource('Return request', 'AdminReturn'), '404' => $notFound],
                ]),
            ],
            '/admin/shipments' => [
                'get' => $this->spec->adminOp('Admin: Fulfilment', 'List shipments', 'shipping.view', [
                    'parameters' => $this->spec->listParameters(['status' => $enum(['pending', 'processing', 'shipped', 'delivered', 'cancelled']), 'order_id' => $int], ['id', 'status', 'shipped_at', 'delivered_at', 'created_at'], 'Searches tracking number, carrier and external reference.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated shipments', 'AdminShipment')],
                ]),
            ],
            '/admin/shipments/{shipment}' => [
                'get' => $this->spec->adminOp('Admin: Fulfilment', 'Shipment detail', 'shipping.view', [
                    'parameters' => [$this->spec->pathParam('shipment')],
                    'responses' => ['200' => $this->spec->resource('Shipment', 'AdminShipment'), '404' => $notFound],
                ]),
            ],
            '/admin/plan-changes' => [
                'get' => $this->spec->adminOp('Admin: Activity', 'List configured plan changes (upgrade and downgrade paths)', 'plan-changes.view', [
                    'parameters' => $this->spec->listParameters(['from_product_id' => $int, 'is_active' => $bool], ['id', 'sort', 'created_at'], 'Not searchable; use the filters. Default sort: sort.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated plan changes')],
                ]),
            ],
            '/admin/audit-logs' => [
                'get' => $this->spec->adminOp('Admin: Activity', 'List audit log entries (newest first)', 'audit.view', [
                    'parameters' => $this->spec->listParameters(['category' => $str, 'severity' => $str, 'outcome' => $str, 'actor_type' => $str, 'actor_id' => $int, 'action' => $str, 'subject_type' => $str, 'subject_id' => $int, 'request_id' => $str, 'from' => $date, 'to' => $date], ['id', 'created_at'], 'Not searchable with q; use the filters (action, subject_type and request_id match partially).'),
                    'responses' => ['200' => $this->spec->paginated('Paginated audit log', 'AdminAuditLog')],
                ]),
            ],
            '/admin/audit-logs/{auditLog}' => [
                'get' => $this->spec->adminOp('Admin: Activity', 'Audit log entry', 'audit.view', [
                    'parameters' => [$this->spec->pathParam('auditLog')],
                    'responses' => ['200' => $this->spec->resource('Audit log entry', 'AdminAuditLog'), '404' => $notFound],
                ]),
            ],
            '/admin/referrals' => [
                'get' => $this->spec->adminOp('Admin: Activity', 'List referral attributions', 'referrals.view', [
                    'parameters' => $this->spec->listParameters(['status' => $enum(['pending', 'review', 'posted', 'no_reward', 'void']), 'referrer_customer_id' => $int], ['id', 'status', 'created_at'], 'Searches the referral code.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated referral attributions')],
                ]),
            ],
            '/admin/referral-codes' => [
                'get' => $this->spec->adminOp('Admin: Activity', 'List referral codes', 'referrals.view', [
                    'parameters' => $this->spec->listParameters(['customer_id' => $int, 'is_active' => $bool], ['id', 'code', 'uses_count', 'created_at'], 'Searches the code.'),
                    'responses' => ['200' => $this->spec->paginated('Paginated referral codes')],
                ]),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function currencyInputProperties(): array
    {
        return [
            'code' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 3, 'description' => 'Stored upper-cased; unique.'],
            'name' => ['type' => 'string', 'maxLength' => 255],
            'prefix' => ['type' => 'string', 'maxLength' => 16, 'nullable' => true],
            'suffix' => ['type' => 'string', 'maxLength' => 16, 'nullable' => true],
            'precision' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 6],
            'exchange_rate' => ['type' => 'string', 'description' => 'Positive decimal; forced to 1 for the base currency.'],
            'is_active' => ['type' => 'boolean'],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function taxRateInputProperties(): array
    {
        return [
            'name' => ['type' => 'string', 'maxLength' => 255],
            'rate_bps' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
            'country' => ['type' => 'string', 'nullable' => true, 'description' => 'ISO 3166-1 alpha-2; one rate per country.'],
            'region' => ['type' => 'string', 'nullable' => true],
            'is_active' => ['type' => 'boolean'],
            'is_disabled' => ['type' => 'boolean', 'description' => 'Turns tax off for the country (rate 0); requires a country.'],
            'applies_to_shipping' => ['type' => 'boolean'],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function roleInputProperties(): array
    {
        return [
            'name' => ['type' => 'string', 'pattern' => '^[a-z0-9_\-]+$', 'maxLength' => 64],
            'permissions' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Registered permission keys the staff user holds.'],
        ];
    }
}
