<?php

declare(strict_types=1);

namespace App\Agovena\Api;

use App\Agovena\Invoices\IssueDebitNote;
use App\Agovena\PlanChanges\SavePlanChange;
use App\Http\Requests\Api\V1\Admin\UpdateInvoiceRequest;

/**
 * OpenAPI 3 description of the versioned REST API: the customer/storefront API
 * and the staff management API under /admin. Protected operations expose the
 * token ability they need as x-required-ability; management operations also
 * list the staff permission (identical key) as x-required-permission.
 */
final class OpenApiDocument
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'Agovena API',
                'version' => 'v1',
                'description' => 'Versioned REST API. The customer API exposes the storefront, cart, checkout and the signed-in customer account. The management API under /admin exposes store administration for staff tokens whose abilities map one to one onto staff permissions. v1 is early but intentional; it is not a frozen public contract.',
            ],
            'servers' => [
                ['url' => '/api/v1'],
            ],
            'tags' => [
                ['name' => 'Catalog'],
                ['name' => 'Auth'],
                ['name' => 'Account'],
                ['name' => 'Cart'],
                ['name' => 'Checkout'],
                ['name' => 'Commerce'],
                ['name' => 'Support'],
                ['name' => 'Admin: Products'],
                ['name' => 'Admin: Categories'],
                ['name' => 'Admin: Customers'],
                ['name' => 'Admin: Orders'],
                ['name' => 'Admin: Invoices'],
                ['name' => 'Admin: Discounts'],
                ['name' => 'Admin: Support'],
                ['name' => 'Admin: Webhooks'],
                ['name' => 'Admin: Settings'],
                ['name' => 'Admin: Currencies and taxes'],
                ['name' => 'Admin: Content'],
                ['name' => 'Admin: Staff and roles'],
                ['name' => 'Admin: Subscriptions'],
                ['name' => 'Admin: Fulfilment'],
                ['name' => 'Admin: Activity'],
            ],
            'components' => $this->components(),
            'paths' => array_merge($this->customerPaths(), $this->mergedAdminPaths()),
        ];
    }

    /** @return array<string, mixed> */
    private function components(): array
    {
        return [
            'securitySchemes' => [
                'bearerAuth' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'bearerFormat' => 'token',
                    'description' => 'Personal API token (Sanctum). Customer tokens are issued via POST /auth/tokens or the account area; staff tokens are issued in Admin under System > API tokens. Required abilities are exposed as x-required-ability.',
                ],
                'cartToken' => [
                    'type' => 'apiKey',
                    'in' => 'header',
                    'name' => 'X-Cart-Token',
                ],
            ],
            'parameters' => [
                'page' => ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                'perPage' => ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => AdminListQuery::MAX_PER_PAGE], 'description' => 'Defaults to '.AdminListQuery::DEFAULT_PER_PAGE.'.'],
                'q' => ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 200], 'description' => 'Free text search.'],
            ],
            'schemas' => [
                'Error' => [
                    'type' => 'object',
                    'required' => ['message', 'code'],
                    'properties' => [
                        'message' => ['type' => 'string'],
                        'code' => [
                            'type' => 'string',
                            'enum' => [
                                'validation_error',
                                'unauthenticated',
                                'unauthorized',
                                'insufficient_scope',
                                'insufficient_permission',
                                'two_factor_required',
                                'email_unverified',
                                'ip_not_allowed',
                                'not_found',
                                'capability_unavailable',
                                'invalid_state',
                                'rate_limited',
                                'payment_failed',
                                'checkout_failed',
                                'http_error',
                            ],
                        ],
                        'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                    ],
                ],
                'PaginationMeta' => [
                    'type' => 'object',
                    'properties' => [
                        'current_page' => ['type' => 'integer'],
                        'from' => ['type' => 'integer', 'nullable' => true],
                        'last_page' => ['type' => 'integer'],
                        'per_page' => ['type' => 'integer'],
                        'to' => ['type' => 'integer', 'nullable' => true],
                        'total' => ['type' => 'integer'],
                    ],
                ],
                'Money' => [
                    'type' => 'object',
                    'properties' => [
                        'amount' => ['type' => 'integer', 'description' => 'Minor units (cents).'],
                        'currency' => ['type' => 'string', 'example' => 'EUR'],
                        'formatted' => ['type' => 'string'],
                    ],
                ],
                'Address' => [
                    'type' => 'object',
                    'properties' => array_fill_keys(['name', 'company', 'line1', 'line2', 'city', 'region', 'postal_code', 'country', 'phone'], ['type' => 'string', 'nullable' => true]),
                ],
                'AdminProduct' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'subtitle' => ['type' => 'string', 'nullable' => true],
                        'slug' => ['type' => 'string'],
                        'sku' => ['type' => 'string', 'nullable' => true],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'active']],
                        'description' => ['type' => 'string', 'nullable' => true],
                        'translations' => ['type' => 'object'],
                        'specifications' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['label' => ['type' => 'string'], 'value' => ['type' => 'string']]]],
                        'price' => ['$ref' => '#/components/schemas/Money'],
                        'currency_prices' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['currency' => ['type' => 'string'], 'amount' => ['type' => 'integer']]]],
                        'category' => ['type' => 'object', 'nullable' => true],
                        'images' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uri']],
                        'gallery' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'id' => ['type' => 'integer'],
                            'url' => ['type' => 'string', 'format' => 'uri', 'nullable' => true],
                            'sort' => ['type' => 'integer'],
                            'is_primary' => ['type' => 'boolean'],
                        ]]],
                        'capabilities' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'created_at' => ['type' => 'string', 'format' => 'date-time'],
                        'updated_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ],
                'AdminProductInput' => [
                    'type' => 'object',
                    'required' => ['name', 'status', 'price_amount', 'currency'],
                    'properties' => [
                        'name' => ['type' => 'string', 'maxLength' => 255],
                        'subtitle' => ['type' => 'string', 'nullable' => true],
                        'slug' => ['type' => 'string', 'nullable' => true, 'description' => 'Generated from the name when omitted.'],
                        'sku' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                        'description' => ['type' => 'string', 'nullable' => true],
                        'translations' => ['type' => 'object', 'description' => 'Locale keyed object with name, subtitle and description.'],
                        'specifications' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['label', 'value'], 'properties' => ['label' => ['type' => 'string'], 'value' => ['type' => 'string']]]],
                        'show_details' => ['type' => 'boolean'],
                        'show_specifications' => ['type' => 'boolean'],
                        'show_delivery_card' => ['type' => 'boolean', 'nullable' => true],
                        'delivery_title' => ['type' => 'string', 'nullable' => true],
                        'delivery_text' => ['type' => 'string', 'nullable' => true],
                        'show_returns_card' => ['type' => 'boolean', 'nullable' => true],
                        'returns_title' => ['type' => 'string', 'nullable' => true],
                        'returns_text' => ['type' => 'string', 'nullable' => true],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'active']],
                        'price_amount' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Minor units.'],
                        'currency' => ['type' => 'string', 'example' => 'EUR'],
                        'category_id' => ['type' => 'integer', 'nullable' => true],
                        'currency_prices' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer'], 'description' => 'Currency code keyed override prices in minor units. Replaces the stored set.'],
                    ],
                ],
                'AdminCategory' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'slug' => ['type' => 'string'],
                        'description' => ['type' => 'string', 'nullable' => true],
                        'parent_id' => ['type' => 'integer', 'nullable' => true],
                        'is_active' => ['type' => 'boolean'],
                        'image' => ['type' => 'string', 'nullable' => true],
                        'products_count' => ['type' => 'integer'],
                    ],
                ],
                'AdminCategoryInput' => [
                    'type' => 'object',
                    'required' => ['name'],
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'slug' => ['type' => 'string', 'nullable' => true],
                        'description' => ['type' => 'string', 'nullable' => true],
                        'parent_id' => ['type' => 'integer', 'nullable' => true, 'description' => 'Only one level of nesting is supported.'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'AdminCustomer' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'user_id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'email' => ['type' => 'string'],
                        'email_verified_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'two_factor_enabled' => ['type' => 'boolean'],
                        'anonymized_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'deletion_requested_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'orders_count' => ['type' => 'integer'],
                    ],
                ],
                'AdminOrder' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'number' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['pending', 'paid', 'cancelled']],
                        'list_status' => ['type' => 'string', 'enum' => ['awaiting_payment', 'payment_failed', 'payment_expired', 'paid', 'partially_refunded', 'refunded', 'cancelled']],
                        'currency' => ['type' => 'string'],
                        'customer' => ['type' => 'object'],
                        'billing' => ['$ref' => '#/components/schemas/Address'],
                        'shipping' => ['$ref' => '#/components/schemas/Address'],
                        'subtotal_amount' => ['type' => 'integer'],
                        'shipping_amount' => ['type' => 'integer', 'nullable' => true],
                        'discount_amount' => ['type' => 'integer', 'nullable' => true],
                        'total_amount' => ['type' => 'integer'],
                        'payment' => ['type' => 'object', 'nullable' => true],
                        'invoices' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'credit_notes' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'items' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'created_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ],
                'AdminInvoice' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'number' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['issued', 'paid', 'void']],
                        'issued_at' => ['type' => 'string', 'format' => 'date'],
                        'currency' => ['type' => 'string'],
                        'customer' => ['type' => 'object'],
                        'billing' => ['$ref' => '#/components/schemas/Address'],
                        'subtotal_amount' => ['type' => 'integer'],
                        'tax_amount' => ['type' => 'integer'],
                        'total_amount' => ['type' => 'integer'],
                        'credited_amount' => ['type' => 'integer'],
                        'order' => ['type' => 'object', 'nullable' => true],
                        'items' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'credit_notes' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'merchant' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'nullable' => true], 'address' => ['type' => 'string', 'nullable' => true]]],
                        'due_at' => ['type' => 'string', 'format' => 'date', 'nullable' => true],
                        'can_void' => ['type' => 'boolean'],
                        'can_issue_credit_note' => ['type' => 'boolean'],
                        'pdf_url' => ['type' => 'string', 'format' => 'uri'],
                    ],
                ],
                'DiscountCode' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'code' => ['type' => 'string'],
                        'type' => ['type' => 'string', 'enum' => ['fixed', 'percent']],
                        'value' => ['type' => 'integer', 'description' => 'Minor units for fixed, 0-100 for percent.'],
                        'currency' => ['type' => 'string', 'nullable' => true],
                        'starts_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'ends_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'max_uses' => ['type' => 'integer', 'nullable' => true],
                        'max_uses_per_customer' => ['type' => 'integer', 'nullable' => true],
                        'min_subtotal_amount' => ['type' => 'integer'],
                        'is_active' => ['type' => 'boolean'],
                        'redemptions_count' => ['type' => 'integer'],
                    ],
                ],
                'AdminTicket' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'number' => ['type' => 'string'],
                        'subject' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['open', 'pending', 'answered', 'closed']],
                        'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high']],
                        'department' => ['type' => 'string', 'nullable' => true],
                        'customer_id' => ['type' => 'integer'],
                        'order_id' => ['type' => 'integer', 'nullable' => true],
                        'assigned_staff_user_id' => ['type' => 'integer', 'nullable' => true],
                        'last_reply_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'messages' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'id' => ['type' => 'integer'],
                            'author_type' => ['type' => 'string', 'enum' => ['customer', 'staff']],
                            'author_id' => ['type' => 'integer'],
                            'body' => ['type' => 'string'],
                            'is_internal' => ['type' => 'boolean'],
                            'created_at' => ['type' => 'string', 'format' => 'date-time'],
                        ]]],
                    ],
                ],
                'WebhookEndpoint' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'destination' => ['type' => 'string', 'enum' => ['http', 'discord']],
                        'url' => ['type' => 'string', 'format' => 'uri'],
                        'events' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'active' => ['type' => 'boolean'],
                        'failure_count' => ['type' => 'integer'],
                        'last_failure_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'last_delivered_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    ],
                ],
                'AdminRefund' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'order_id' => ['type' => 'integer'],
                        'payment_id' => ['type' => 'integer'],
                        'invoice_id' => ['type' => 'integer', 'nullable' => true],
                        'credit_note_id' => ['type' => 'integer', 'nullable' => true],
                        'amount' => ['type' => 'integer'],
                        'currency' => ['type' => 'string'],
                        'status' => ['type' => 'string'],
                        'reason' => ['type' => 'string', 'nullable' => true],
                        'provider_reference' => ['type' => 'string', 'nullable' => true],
                        'completed_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'created_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ],
                'AdminCreditNote' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'number' => ['type' => 'string'],
                        'status' => ['type' => 'string'],
                        'reason' => ['type' => 'string'],
                        'issued_at' => ['type' => 'string', 'format' => 'date'],
                        'invoice_id' => ['type' => 'integer'],
                        'order_id' => ['type' => 'integer', 'nullable' => true],
                        'currency' => ['type' => 'string'],
                        'total_amount' => ['type' => 'integer'],
                        'items' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'pdf_url' => ['type' => 'string', 'format' => 'uri'],
                    ],
                ],
                'AdminDebitNote' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'number' => ['type' => 'string'],
                        'status' => ['type' => 'string'],
                        'reason' => ['type' => 'string'],
                        'issued_at' => ['type' => 'string', 'format' => 'date'],
                        'invoice_id' => ['type' => 'integer'],
                        'order_id' => ['type' => 'integer', 'nullable' => true],
                        'currency' => ['type' => 'string'],
                        'customer' => ['type' => 'object'],
                        'subtotal_amount' => ['type' => 'integer'],
                        'tax_amount' => ['type' => 'integer'],
                        'total_amount' => ['type' => 'integer'],
                        'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'label' => ['type' => 'string'],
                            'quantity' => ['type' => 'integer'],
                            'unit_amount' => ['type' => 'integer'],
                            'line_total_amount' => ['type' => 'integer'],
                        ]]],
                        'pdf_url' => ['type' => 'string', 'format' => 'uri'],
                    ],
                ],
                'SettingsGroup' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'string'],
                        'label' => ['type' => 'string'],
                        'fields' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'key' => ['type' => 'string'],
                            'label' => ['type' => 'string'],
                            'type' => ['type' => 'string'],
                            'value' => ['nullable' => true],
                            'default' => ['nullable' => true],
                            'options' => ['type' => 'array', 'nullable' => true, 'items' => ['type' => 'string']],
                            'writable' => ['type' => 'boolean'],
                        ]]],
                    ],
                ],
                'AdminCurrency' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'code' => ['type' => 'string'],
                        'name' => ['type' => 'string'],
                        'prefix' => ['type' => 'string'],
                        'suffix' => ['type' => 'string'],
                        'precision' => ['type' => 'integer'],
                        'exchange_rate' => ['type' => 'string', 'description' => 'Decimal string with eight decimals, relative to the base currency.'],
                        'is_active' => ['type' => 'boolean'],
                        'is_base' => ['type' => 'boolean'],
                    ],
                ],
                'AdminTaxRate' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'rate_bps' => ['type' => 'integer', 'description' => 'Basis points: 2100 is 21%.'],
                        'country' => ['type' => 'string', 'nullable' => true],
                        'region' => ['type' => 'string', 'nullable' => true],
                        'is_active' => ['type' => 'boolean'],
                        'is_disabled' => ['type' => 'boolean'],
                        'applies_to_shipping' => ['type' => 'boolean'],
                    ],
                ],
                'AdminUser' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'email' => ['type' => 'string'],
                        'email_verified_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'two_factor_enabled' => ['type' => 'boolean'],
                        'roles' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'created_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ],
                'AdminRole' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'is_owner' => ['type' => 'boolean'],
                        'permissions' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'users_count' => ['type' => 'integer'],
                    ],
                ],
                'AdminSubscription' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'number' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['pending', 'active', 'past_due', 'cancelled', 'ended']],
                        'customer' => ['type' => 'object'],
                        'product_id' => ['type' => 'integer', 'nullable' => true],
                        'order_id' => ['type' => 'integer', 'nullable' => true],
                        'interval' => ['type' => 'string'],
                        'interval_count' => ['type' => 'integer'],
                        'price_amount' => ['type' => 'integer'],
                        'currency' => ['type' => 'string'],
                        'next_billing_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'cancel_at_period_end' => ['type' => 'boolean'],
                    ],
                ],
                'AdminReturn' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'order_id' => ['type' => 'integer'],
                        'customer_email' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['requested', 'approved', 'rejected', 'received', 'completed', 'cancelled']],
                        'reason' => ['type' => 'string', 'nullable' => true],
                        'staff_notes' => ['type' => 'string', 'nullable' => true],
                        'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'Return item id, used by restock.'],
                            'order_item_id' => ['type' => 'integer'],
                            'quantity' => ['type' => 'integer'],
                            'restocked_quantity' => ['type' => 'integer'],
                        ]]],
                        'requested_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    ],
                ],
                'AdminShipment' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'order_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'enum' => ['pending', 'processing', 'shipped', 'delivered', 'cancelled']],
                        'carrier_name' => ['type' => 'string', 'nullable' => true],
                        'tracking_number' => ['type' => 'string', 'nullable' => true],
                        'tracking_url' => ['type' => 'string', 'nullable' => true],
                        'has_label' => ['type' => 'boolean'],
                        'items' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'shipped_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    ],
                ],
                'AdminAuditLog' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'event_id' => ['type' => 'string'],
                        'action' => ['type' => 'string'],
                        'category' => ['type' => 'string', 'nullable' => true],
                        'severity' => ['type' => 'string', 'nullable' => true],
                        'outcome' => ['type' => 'string', 'nullable' => true],
                        'actor_type' => ['type' => 'string', 'nullable' => true],
                        'actor_id' => ['type' => 'integer', 'nullable' => true],
                        'subject_type' => ['type' => 'string', 'nullable' => true],
                        'subject_id' => ['type' => 'integer', 'nullable' => true],
                        'properties' => ['type' => 'object', 'description' => 'Sensitive keys are redacted.'],
                        'before' => ['type' => 'object'],
                        'after' => ['type' => 'object'],
                        'created_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ],
            ],
            'x-api-token-abilities' => array_map(
                static fn (array $definition): array => [
                    'key' => $definition['key'],
                    'group' => $definition['group'],
                    'action' => $definition['action'],
                    'audience' => 'customer',
                ],
                ApiTokenAbilities::definitions(),
            ),
            'x-admin-api-abilities' => array_map(
                static fn (array $definition): array => [
                    'key' => $definition['key'],
                    'group' => $definition['group'],
                    'action' => $definition['action'],
                    'audience' => 'staff',
                    'permission' => $definition['key'],
                ],
                AdminApiAbilities::definitions(),
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function customerPaths(): array
    {
        $public = static fn (string $tag, string $summary, array $extra = []): array => array_merge([
            'tags' => [$tag],
            'summary' => $summary,
        ], $extra);

        $customer = fn (string $tag, string $summary, string $ability, array $extra = []): array => array_merge([
            'tags' => [$tag],
            'summary' => $summary,
            'security' => [['bearerAuth' => []]],
            'x-required-ability' => $ability,
            'x-audience' => 'customer',
        ], $extra, [
            'responses' => array_merge(
                ['401' => $this->errorResponse('Unauthenticated'), '403' => $this->errorResponse('Missing token ability (insufficient_scope) or IP not allowed')],
                $extra['responses'] ?? [],
            ),
        ]);

        $cartSecurity = ['security' => [['cartToken' => []], ['bearerAuth' => []]]];

        return [
            '/openapi.json' => [
                'get' => $public('Catalog', 'OpenAPI document', ['responses' => ['200' => ['description' => 'OpenAPI 3 document']]]),
            ],
            '/products' => [
                'get' => $public('Catalog', 'List active products', [
                    'parameters' => [
                        $this->ref('q'),
                        ['name' => 'category', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Category slug'],
                        $this->ref('page'),
                    ],
                    'responses' => ['200' => $this->paginated('Paginated products')],
                ]),
            ],
            '/products/{slug}' => [
                'get' => $public('Catalog', 'Product detail', [
                    'parameters' => [$this->pathParam('slug', 'string')],
                    'responses' => ['200' => ['description' => 'Product'], '404' => $this->errorResponse('Not found')],
                ]),
            ],
            '/categories' => [
                'get' => $public('Catalog', 'List active categories', ['responses' => ['200' => ['description' => 'Categories']]]),
            ],
            '/categories/{slug}' => [
                'get' => $public('Catalog', 'Category with products', [
                    'parameters' => [$this->pathParam('slug', 'string')],
                    'responses' => ['200' => ['description' => 'Category and products'], '404' => $this->errorResponse('Not found')],
                ]),
            ],
            '/search' => [
                'get' => $public('Catalog', 'Product search', [
                    'parameters' => [$this->ref('q')],
                    'responses' => ['200' => ['description' => 'Matches']],
                ]),
            ],
            '/auth/tokens' => [
                'post' => $public('Auth', 'Create a personal API token with email and password', [
                    'requestBody' => $this->jsonBody([
                        'email' => ['type' => 'string', 'format' => 'email'],
                        'password' => ['type' => 'string'],
                        'name' => ['type' => 'string', 'maxLength' => 80],
                        'abilities' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Optional. Omit for full access ("*"); use explicit abilities for least privilege. Accepts customer abilities and, for staff accounts, management abilities.',
                        ],
                        'two_factor_code' => [
                            'type' => 'string',
                            'description' => 'Required when the account has two-factor authentication: the current six-digit code from the authenticator app.',
                        ],
                    ], ['email', 'password', 'name']),
                    'responses' => [
                        '201' => ['description' => 'Plain token shown once', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['token' => ['type' => 'string'], 'token_type' => ['type' => 'string', 'example' => 'Bearer'], 'name' => ['type' => 'string']]]]]],
                        '403' => $this->errorResponse('two_factor_required when the account uses two-factor and no two_factor_code was sent; sensitive_abilities_require_admin for sensitive abilities'),
                        '422' => $this->errorResponse('Invalid credentials, an invalid two_factor_code or a validation error'),
                        '429' => $this->errorResponse('Rate limited (5 per minute per IP and email)'),
                    ],
                ]),
                'delete' => $customer('Auth', 'Revoke the current token', 'tokens.revoke', [
                    'responses' => ['200' => $this->ok()],
                ]),
            ],
            '/me' => [
                'get' => $customer('Account', 'Current customer', 'account.read', ['responses' => ['200' => ['description' => 'Account']]]),
                'patch' => $customer('Account', 'Update the customer name', 'account.update', [
                    'requestBody' => $this->jsonBody(['name' => ['type' => 'string', 'maxLength' => 255]], ['name']),
                    'responses' => ['200' => ['description' => 'Account'], '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/addresses' => [
                'get' => $customer('Account', 'List addresses', 'addresses.read', ['responses' => ['200' => ['description' => 'Addresses']]]),
                'post' => $customer('Account', 'Create address', 'addresses.create', [
                    'requestBody' => $this->jsonBody($this->addressInputProperties(), ['name', 'line1', 'city', 'postal_code', 'country']),
                    'responses' => ['201' => ['description' => 'Address'], '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/addresses/{address}' => [
                'patch' => $customer('Account', 'Update address', 'addresses.update', [
                    'parameters' => [$this->pathParam('address')],
                    'requestBody' => $this->jsonBody($this->addressInputProperties()),
                    'responses' => ['200' => ['description' => 'Address'], '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error')],
                ]),
                'delete' => $customer('Account', 'Delete address', 'addresses.delete', [
                    'parameters' => [$this->pathParam('address')],
                    'responses' => ['200' => $this->ok(), '404' => $this->errorResponse('Not found')],
                ]),
            ],
            '/cart' => [
                'get' => $public('Cart', 'Current cart', array_merge($cartSecurity, ['responses' => ['200' => ['description' => 'Cart with lines, totals and the cart token']]])),
                'post' => $public('Cart', 'Add a line', array_merge($cartSecurity, [
                    'requestBody' => $this->jsonBody([
                        'product_id' => ['type' => 'integer'],
                        'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 99],
                        'selections' => ['type' => 'object', 'description' => 'Purchase option selections keyed by option key.'],
                    ], ['product_id']),
                    'responses' => ['200' => ['description' => 'Cart'], '422' => $this->errorResponse('Validation error')],
                ])),
            ],
            '/cart/{lineKey}' => [
                'patch' => $public('Cart', 'Change the quantity of a line (0 removes it)', array_merge($cartSecurity, [
                    'parameters' => [$this->pathParam('lineKey', 'string')],
                    'requestBody' => $this->jsonBody(['quantity' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 99]], ['quantity']),
                    'responses' => ['200' => ['description' => 'Cart'], '422' => $this->errorResponse('Validation error')],
                ])),
                'delete' => $public('Cart', 'Remove a line', array_merge($cartSecurity, [
                    'parameters' => [$this->pathParam('lineKey', 'string')],
                    'responses' => ['200' => ['description' => 'Cart']],
                ])),
            ],
            '/checkout/requirements' => [
                'get' => $public('Checkout', 'Checkout requirements for the current cart', array_merge($cartSecurity, [
                    'responses' => ['200' => ['description' => 'Required fields, shipping and payment options']],
                ])),
            ],
            '/checkout' => [
                'post' => $customer('Checkout', 'Place an order from the current cart', 'orders.create', [
                    'responses' => ['201' => ['description' => 'Order'], '422' => $this->errorResponse('Invalid state or validation error'), '429' => $this->errorResponse('Rate limited (10 per minute)')],
                ]),
            ],
            '/orders' => [
                'get' => $customer('Commerce', 'Order history of the signed-in customer', 'orders.read', [
                    'parameters' => [$this->ref('page')],
                    'responses' => ['200' => $this->paginated('Paginated orders')],
                ]),
            ],
            '/orders/{order}' => [
                'get' => $customer('Commerce', 'Order detail', 'orders.read', [
                    'parameters' => [$this->pathParam('order')],
                    'responses' => ['200' => ['description' => 'Order'], '404' => $this->errorResponse('Not found or not owned')],
                ]),
            ],
            '/orders/{order}/pay' => [
                'post' => $customer('Checkout', 'Start payment for an unpaid order', 'orders.pay', [
                    'parameters' => [$this->pathParam('order')],
                    'responses' => ['200' => ['description' => 'Payment attempt with redirect information'], '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Cannot pay')],
                ]),
            ],
            '/invoices' => [
                'get' => $customer('Commerce', 'Invoices of the signed-in customer', 'invoices.read', [
                    'parameters' => [$this->ref('page')],
                    'responses' => ['200' => $this->paginated('Paginated invoices')],
                ]),
            ],
            '/invoices/{invoice}' => [
                'get' => $customer('Commerce', 'Invoice detail', 'invoices.read', [
                    'parameters' => [$this->pathParam('invoice')],
                    'responses' => ['200' => ['description' => 'Invoice'], '404' => $this->errorResponse('Not found or not owned')],
                ]),
            ],
            '/invoices/{invoice}/pdf' => [
                'get' => $customer('Commerce', 'Download the invoice PDF', 'invoices.read', [
                    'parameters' => [$this->pathParam('invoice')],
                    'responses' => ['200' => $this->pdf(), '404' => $this->errorResponse('Not found or not owned')],
                ]),
            ],
            '/credit-notes' => [
                'get' => $customer('Commerce', 'Credit notes of the signed-in customer', 'credit_notes.read', [
                    'parameters' => [$this->ref('page')],
                    'responses' => ['200' => $this->paginated('Paginated credit notes')],
                ]),
            ],
            '/credit-notes/{creditNote}' => [
                'get' => $customer('Commerce', 'Credit note detail', 'credit_notes.read', [
                    'parameters' => [$this->pathParam('creditNote')],
                    'responses' => ['200' => ['description' => 'Credit note'], '404' => $this->errorResponse('Not found or not owned')],
                ]),
            ],
            '/credit-notes/{creditNote}/pdf' => [
                'get' => $customer('Commerce', 'Download the credit note PDF', 'credit_notes.read', [
                    'parameters' => [$this->pathParam('creditNote')],
                    'responses' => ['200' => $this->pdf(), '404' => $this->errorResponse('Not found or not owned')],
                ]),
            ],
            '/support-tickets' => [
                'get' => $customer('Support', 'Support tickets of the signed-in customer', 'tickets.read', [
                    'parameters' => [$this->ref('page')],
                    'responses' => ['200' => $this->paginated('Paginated tickets')],
                ]),
                'post' => $customer('Support', 'Open a support ticket', 'tickets.create', [
                    'requestBody' => $this->jsonBody([
                        'subject' => ['type' => 'string', 'maxLength' => 255],
                        'body' => ['type' => 'string', 'maxLength' => 20000],
                        'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high']],
                        'order_id' => ['type' => 'integer', 'nullable' => true, 'description' => 'Must be an order of the customer.'],
                    ], ['subject', 'body']),
                    'responses' => ['201' => ['description' => 'Ticket with messages'], '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/support-tickets/{ticket}' => [
                'get' => $customer('Support', 'Support ticket detail with public messages', 'tickets.read', [
                    'parameters' => [$this->pathParam('ticket')],
                    'responses' => ['200' => ['description' => 'Ticket with messages'], '404' => $this->errorResponse('Not found or not owned')],
                ]),
            ],
            '/support-tickets/{ticket}/messages' => [
                'post' => $customer('Support', 'Reply to a support ticket', 'tickets.reply', [
                    'parameters' => [$this->pathParam('ticket')],
                    'requestBody' => $this->jsonBody(['body' => ['type' => 'string', 'maxLength' => 20000]], ['body']),
                    'responses' => ['201' => ['description' => 'Ticket with messages'], '404' => $this->errorResponse('Not found or not owned'), '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/subscriptions' => [
                'get' => $customer('Commerce', 'Subscriptions (when the recurring capability is available)', 'subscriptions.read', [
                    'responses' => ['200' => $this->paginated('Paginated subscriptions'), '404' => $this->errorResponse('Capability unavailable')],
                ]),
            ],
            '/subscriptions/{subscription}' => [
                'get' => $customer('Commerce', 'Subscription detail (when the recurring capability is available)', 'subscriptions.read', [
                    'parameters' => [$this->pathParam('subscription')],
                    'responses' => ['200' => ['description' => 'Subscription'], '404' => $this->errorResponse('Capability unavailable or not owned')],
                ]),
            ],
            '/services' => [
                'get' => $customer('Commerce', 'Provisioned services (when the Provisioning module is enabled)', 'services.read', [
                    'responses' => ['200' => $this->paginated('Paginated services'), '404' => $this->errorResponse('Capability unavailable')],
                ]),
            ],
            '/services/{instance}' => [
                'get' => $customer('Commerce', 'Service detail (when the Provisioning module is enabled)', 'services.read', [
                    'parameters' => [$this->pathParam('instance')],
                    'responses' => ['200' => ['description' => 'Service'], '404' => $this->errorResponse('Capability unavailable or not owned')],
                ]),
            ],
            '/downloads' => [
                'get' => $customer('Commerce', 'Download entitlements (when the Downloads module is enabled)', 'downloads.read', [
                    'responses' => ['200' => $this->paginated('Paginated downloads'), '404' => $this->errorResponse('Capability unavailable')],
                ]),
            ],
            '/downloads/{token}' => [
                'get' => $customer('Commerce', 'Download file (when the Downloads module is enabled)', 'downloads.read', [
                    'parameters' => [$this->pathParam('token', 'string')],
                    'responses' => ['200' => ['description' => 'File download'], '404' => $this->errorResponse('Capability unavailable or not owned')],
                ]),
            ],
            '/digital-secrets' => [
                'get' => $customer('Commerce', 'Digital deliveries (when the Digital Delivery module is enabled)', 'digital_secrets.read', [
                    'responses' => ['200' => $this->paginated('Paginated owner-scoped secret deliveries (plaintext only for the authenticated customer)'), '404' => $this->errorResponse('Capability unavailable')],
                ]),
            ],
            '/event-tickets' => [
                'get' => $customer('Commerce', 'Event tickets (when the Events module is enabled)', 'event_tickets.read', [
                    'responses' => ['200' => $this->paginated('Paginated tickets'), '404' => $this->errorResponse('Capability unavailable')],
                ]),
            ],
            '/event-tickets/{token}' => [
                'get' => $customer('Commerce', 'Event ticket detail (when the Events module is enabled)', 'event_tickets.read', [
                    'parameters' => [$this->pathParam('token', 'string')],
                    'responses' => ['200' => ['description' => 'Event ticket'], '404' => $this->errorResponse('Capability unavailable or not owned')],
                ]),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function adminPaths(): array
    {
        $enum = static fn (array $values): array => ['type' => 'string', 'enum' => $values];
        $int = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $date = ['type' => 'string', 'format' => 'date'];

        return [
            '/admin/products' => [
                'get' => $this->adminOp('Admin: Products', 'List products', 'products.view', [
                    'parameters' => $this->listParameters(
                        ['status' => $enum(['draft', 'active']), 'category_id' => $int, 'sku' => ['type' => 'string']],
                        ['id', 'name', 'slug', 'sku', 'status', 'price_amount', 'created_at', 'updated_at'],
                        'Searches name, slug and SKU.',
                    ),
                    'responses' => ['200' => $this->paginated('Paginated products', 'AdminProduct')],
                ]),
                'post' => $this->adminOp('Admin: Products', 'Create a product', 'products.create', [
                    'requestBody' => $this->refBody('AdminProductInput'),
                    'responses' => ['201' => $this->resource('Product', 'AdminProduct'), '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/admin/products/{product}' => [
                'get' => $this->adminOp('Admin: Products', 'Product detail', 'products.view', [
                    'parameters' => [$this->pathParam('product')],
                    'responses' => ['200' => $this->resource('Product', 'AdminProduct'), '404' => $this->errorResponse('Not found')],
                ]),
                'patch' => $this->adminOp('Admin: Products', 'Update a product (partial)', 'products.update', [
                    'parameters' => [$this->pathParam('product')],
                    'requestBody' => $this->refBody('AdminProductInput', false),
                    'responses' => ['200' => $this->resource('Product', 'AdminProduct'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error')],
                ]),
                'delete' => $this->adminOp('Admin: Products', 'Delete a product (refused when referenced by orders)', 'products.delete', [
                    'parameters' => [$this->pathParam('product')],
                    'responses' => ['200' => $this->ok(), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Referenced by orders')],
                ]),
            ],
            '/admin/products/{product}/status' => [
                'patch' => $this->adminOp('Admin: Products', 'Publish or unpublish a product (audited)', 'products.update', [
                    'parameters' => [$this->pathParam('product')],
                    'requestBody' => $this->jsonBody(['status' => $enum(['draft', 'active'])], ['status']),
                    'responses' => ['200' => $this->resource('Product', 'AdminProduct'), '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/admin/categories' => [
                'get' => $this->adminOp('Admin: Categories', 'List categories', 'categories.view', [
                    'parameters' => $this->listParameters(['is_active' => $bool, 'parent_id' => $int], ['id', 'name', 'slug', 'is_active', 'created_at', 'updated_at'], 'Searches name and slug. Default sort: name.'),
                    'responses' => ['200' => $this->paginated('Paginated categories', 'AdminCategory')],
                ]),
                'post' => $this->adminOp('Admin: Categories', 'Create a category', 'categories.create', [
                    'requestBody' => $this->refBody('AdminCategoryInput'),
                    'responses' => ['201' => $this->resource('Category', 'AdminCategory'), '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/admin/categories/{category}' => [
                'get' => $this->adminOp('Admin: Categories', 'Category detail', 'categories.view', [
                    'parameters' => [$this->pathParam('category')],
                    'responses' => ['200' => $this->resource('Category', 'AdminCategory'), '404' => $this->errorResponse('Not found')],
                ]),
                'patch' => $this->adminOp('Admin: Categories', 'Update a category (partial)', 'categories.update', [
                    'parameters' => [$this->pathParam('category')],
                    'requestBody' => $this->refBody('AdminCategoryInput', false),
                    'responses' => ['200' => $this->resource('Category', 'AdminCategory'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error')],
                ]),
                'delete' => $this->adminOp('Admin: Categories', 'Delete a category (refused with products or children)', 'categories.delete', [
                    'parameters' => [$this->pathParam('category')],
                    'responses' => ['200' => $this->ok(), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Has products or children')],
                ]),
            ],
            '/admin/customers' => [
                'get' => $this->adminOp('Admin: Customers', 'List customers', 'customers.view', [
                    'parameters' => $this->listParameters(['status' => $enum(['active', 'anonymized']), 'email' => ['type' => 'string']], ['id', 'name', 'email', 'created_at', 'updated_at'], 'Searches name and email.'),
                    'responses' => ['200' => $this->paginated('Paginated customers', 'AdminCustomer')],
                ]),
                'post' => $this->adminOp('Admin: Customers', 'Create a customer account', 'customers.manage', [
                    'requestBody' => $this->jsonBody([
                        'name' => ['type' => 'string'],
                        'email' => ['type' => 'string', 'format' => 'email'],
                        'password' => ['type' => 'string', 'nullable' => true, 'description' => 'Optional. A random password is generated when omitted; the customer can use the password reset flow.'],
                        'email_verified' => ['type' => 'boolean', 'description' => 'Defaults to true.'],
                    ], ['name', 'email']),
                    'responses' => ['201' => $this->resource('Customer', 'AdminCustomer'), '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/admin/customers/{customer}' => [
                'get' => $this->adminOp('Admin: Customers', 'Customer detail', 'customers.view', [
                    'parameters' => [$this->pathParam('customer')],
                    'responses' => ['200' => $this->resource('Customer', 'AdminCustomer'), '404' => $this->errorResponse('Not found')],
                ]),
                'patch' => $this->adminOp('Admin: Customers', 'Update name or email (an email change resets verification)', 'customers.manage', [
                    'parameters' => [$this->pathParam('customer')],
                    'requestBody' => $this->jsonBody(['name' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email']]),
                    'responses' => ['200' => $this->resource('Customer', 'AdminCustomer'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error, anonymized customer or an Admin account the token owner may not change (errors.customer)')],
                ]),
            ],
            '/admin/orders' => [
                'get' => $this->adminOp('Admin: Orders', 'List orders', 'orders.view', [
                    'parameters' => $this->listParameters(
                        ['status' => $enum(['pending', 'paid', 'cancelled']), 'customer_id' => $int, 'created_from' => $date, 'created_to' => $date],
                        ['id', 'number', 'status', 'total_amount', 'created_at', 'updated_at'],
                        'Searches number, customer name and customer email.',
                    ),
                    'responses' => ['200' => $this->paginated('Paginated orders', 'AdminOrder')],
                ]),
            ],
            '/admin/orders/{order}' => [
                'get' => $this->adminOp('Admin: Orders', 'Order detail', 'orders.view', [
                    'parameters' => [$this->pathParam('order')],
                    'responses' => ['200' => $this->resource('Order', 'AdminOrder'), '404' => $this->errorResponse('Not found')],
                ]),
                'delete' => $this->adminOp('Admin: Orders', 'Delete an order (only when the domain allows it; audited)', 'orders.delete', [
                    'parameters' => [$this->pathParam('order')],
                    'responses' => ['200' => $this->ok(), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Not deletable')],
                ]),
            ],
            '/admin/orders/{order}/payments' => [
                'post' => $this->adminOp('Admin: Orders', 'Record a manual payment (marks the order paid, issues the invoice, fires webhooks)', 'payments.record', [
                    'parameters' => [$this->pathParam('order')],
                    'requestBody' => $this->jsonBody(['reference' => ['type' => 'string', 'nullable' => true, 'maxLength' => 191]]),
                    'responses' => ['200' => $this->resource('Order', 'AdminOrder'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Cannot record payment')],
                ]),
            ],
            '/admin/orders/{order}/cancel' => [
                'post' => $this->adminOp('Admin: Orders', 'Cancel an unpaid order', ['orders.cancel', 'invoices.void'], [
                    'parameters' => [$this->pathParam('order')],
                    'responses' => ['200' => $this->resource('Order', 'AdminOrder'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Order is paid or already cancelled')],
                ]),
            ],
            '/admin/invoices' => [
                'get' => $this->adminOp('Admin: Invoices', 'List invoices', 'invoices.view', [
                    'parameters' => $this->listParameters(
                        ['status' => $enum(['issued', 'paid', 'void']), 'customer_id' => $int, 'order_id' => $int, 'issued_from' => $date, 'issued_to' => $date],
                        ['id', 'number', 'status', 'issued_at', 'total_amount', 'created_at'],
                        'Searches number, customer name and customer email.',
                    ),
                    'responses' => ['200' => $this->paginated('Paginated invoices', 'AdminInvoice')],
                ]),
            ],
            '/admin/invoices/{invoice}' => [
                'get' => $this->adminOp('Admin: Invoices', 'Invoice detail', 'invoices.view', [
                    'parameters' => [$this->pathParam('invoice')],
                    'responses' => ['200' => $this->resource('Invoice', 'AdminInvoice'), '404' => $this->errorResponse('Not found')],
                ]),
                'delete' => $this->adminOp('Admin: Invoices', 'Delete an invoice (only when the domain allows it; audited)', 'invoices.delete', [
                    'parameters' => [$this->pathParam('invoice')],
                    'responses' => ['200' => $this->ok(), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Not deletable')],
                ]),
            ],
            '/admin/invoices/{invoice}/pdf' => [
                'get' => $this->adminOp('Admin: Invoices', 'Download the invoice PDF', 'invoices.view', [
                    'parameters' => [$this->pathParam('invoice')],
                    'responses' => ['200' => $this->pdf(), '404' => $this->errorResponse('Not found')],
                ]),
            ],
            '/admin/invoices/{invoice}/void' => [
                'post' => $this->adminOp('Admin: Invoices', 'Void an issued, unpaid invoice', 'invoices.void', [
                    'parameters' => [$this->pathParam('invoice')],
                    'responses' => ['200' => $this->resource('Invoice', 'AdminInvoice'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Cannot void')],
                ]),
            ],
            '/admin/credit-notes' => [
                'get' => $this->adminOp('Admin: Invoices', 'List credit notes', 'invoices.view', [
                    'parameters' => $this->listParameters(['customer_id' => $int, 'invoice_id' => $int, 'order_id' => $int], ['id', 'number', 'issued_at', 'total_amount', 'created_at'], 'Searches number, customer name and customer email.'),
                    'responses' => ['200' => $this->paginated('Paginated credit notes')],
                ]),
            ],
            '/admin/credit-notes/{creditNote}' => [
                'get' => $this->adminOp('Admin: Invoices', 'Credit note detail', 'invoices.view', [
                    'parameters' => [$this->pathParam('creditNote')],
                    'responses' => ['200' => ['description' => 'Credit note'], '404' => $this->errorResponse('Not found')],
                ]),
            ],
            '/admin/credit-notes/{creditNote}/pdf' => [
                'get' => $this->adminOp('Admin: Invoices', 'Download the credit note PDF', 'invoices.view', [
                    'parameters' => [$this->pathParam('creditNote')],
                    'responses' => ['200' => $this->pdf(), '404' => $this->errorResponse('Not found')],
                ]),
            ],
            '/admin/discounts' => [
                'get' => $this->adminOp('Admin: Discounts', 'List discount codes', 'discounts.view', [
                    'parameters' => $this->listParameters(['is_active' => $bool, 'type' => $enum(['fixed', 'percent'])], ['id', 'code', 'type', 'value', 'starts_at', 'ends_at', 'is_active', 'created_at'], 'Searches the code.'),
                    'responses' => ['200' => $this->paginated('Paginated discount codes', 'DiscountCode')],
                ]),
                'post' => $this->adminOp('Admin: Discounts', 'Create a discount code', 'discounts.manage', [
                    'requestBody' => $this->jsonBody($this->discountInputProperties(), ['code', 'type', 'value']),
                    'responses' => ['201' => $this->resource('Discount code', 'DiscountCode'), '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/admin/discounts/{discount}' => [
                'get' => $this->adminOp('Admin: Discounts', 'Discount code detail', 'discounts.view', [
                    'parameters' => [$this->pathParam('discount')],
                    'responses' => ['200' => $this->resource('Discount code', 'DiscountCode'), '404' => $this->errorResponse('Not found')],
                ]),
                'patch' => $this->adminOp('Admin: Discounts', 'Update a discount code (partial)', 'discounts.manage', [
                    'parameters' => [$this->pathParam('discount')],
                    'requestBody' => $this->jsonBody($this->discountInputProperties()),
                    'responses' => ['200' => $this->resource('Discount code', 'DiscountCode'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error')],
                ]),
                'delete' => $this->adminOp('Admin: Discounts', 'Delete a discount code (refused once redeemed)', 'discounts.manage', [
                    'parameters' => [$this->pathParam('discount')],
                    'responses' => ['200' => $this->ok(), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Already redeemed')],
                ]),
            ],
            '/admin/support-tickets' => [
                'get' => $this->adminOp('Admin: Support', 'List support tickets', 'tickets.view', [
                    'parameters' => $this->listParameters(
                        ['status' => $enum(['open', 'pending', 'answered', 'closed']), 'priority' => $enum(['low', 'normal', 'high']), 'customer_id' => $int, 'assigned_staff_user_id' => $int, 'unassigned' => $bool],
                        ['id', 'number', 'status', 'priority', 'last_reply_at', 'created_at'],
                        'Searches number and subject. Default sort: -last_reply_at.',
                    ),
                    'responses' => ['200' => $this->paginated('Paginated tickets', 'AdminTicket')],
                ]),
            ],
            '/admin/support-tickets/{ticket}' => [
                'get' => $this->adminOp('Admin: Support', 'Ticket detail including internal notes', 'tickets.view', [
                    'parameters' => [$this->pathParam('ticket')],
                    'responses' => ['200' => $this->resource('Ticket', 'AdminTicket'), '404' => $this->errorResponse('Not found')],
                ]),
                'patch' => $this->adminOp('Admin: Support', 'Change status, priority or assignee', 'tickets.manage', [
                    'parameters' => [$this->pathParam('ticket')],
                    'requestBody' => $this->jsonBody([
                        'status' => $enum(['open', 'pending', 'answered', 'closed']),
                        'priority' => $enum(['low', 'normal', 'high']),
                        'assigned_staff_user_id' => ['type' => 'integer', 'nullable' => true],
                    ]),
                    'responses' => ['200' => $this->resource('Ticket', 'AdminTicket'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/admin/support-tickets/{ticket}/messages' => [
                'post' => $this->adminOp('Admin: Support', 'Reply as staff or add an internal note', 'tickets.manage', [
                    'parameters' => [$this->pathParam('ticket')],
                    'requestBody' => $this->jsonBody([
                        'body' => ['type' => 'string', 'maxLength' => 20000],
                        'is_internal' => ['type' => 'boolean', 'description' => 'Internal notes are never shown to the customer and do not change the ticket status.'],
                    ], ['body']),
                    'responses' => ['201' => $this->resource('Ticket', 'AdminTicket'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error')],
                ]),
            ],
            '/admin/webhooks' => [
                'get' => $this->adminOp('Admin: Webhooks', 'List outbound webhook endpoints', 'webhooks.view', [
                    'parameters' => $this->listParameters(['active' => $bool], ['id', 'name', 'active', 'failure_count', 'last_delivered_at', 'created_at'], 'Searches name and URL.'),
                    'responses' => ['200' => $this->paginated('Paginated endpoints', 'WebhookEndpoint')],
                ]),
                'post' => $this->adminOp('Admin: Webhooks', 'Create an outbound webhook endpoint', 'webhooks.manage', [
                    'requestBody' => $this->jsonBody($this->webhookInputProperties(), ['name', 'url', 'secret', 'events']),
                    'responses' => ['201' => $this->resource('Endpoint', 'WebhookEndpoint'), '422' => $this->errorResponse('Validation error or disallowed URL')],
                ]),
            ],
            '/admin/webhooks/events' => [
                'get' => $this->adminOp('Admin: Webhooks', 'Available webhook event names', 'webhooks.view', [
                    'responses' => ['200' => ['description' => 'Event names', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['type' => 'string']]]]]]]],
                ]),
            ],
            '/admin/webhooks/{webhook}' => [
                'get' => $this->adminOp('Admin: Webhooks', 'Endpoint detail', 'webhooks.view', [
                    'parameters' => [$this->pathParam('webhook')],
                    'responses' => ['200' => $this->resource('Endpoint', 'WebhookEndpoint'), '404' => $this->errorResponse('Not found')],
                ]),
                'patch' => $this->adminOp('Admin: Webhooks', 'Update an endpoint (partial; omit secret to keep it)', 'webhooks.manage', [
                    'parameters' => [$this->pathParam('webhook')],
                    'requestBody' => $this->jsonBody($this->webhookInputProperties()),
                    'responses' => ['200' => $this->resource('Endpoint', 'WebhookEndpoint'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error or disallowed URL')],
                ]),
                'delete' => $this->adminOp('Admin: Webhooks', 'Delete an endpoint', 'webhooks.manage', [
                    'parameters' => [$this->pathParam('webhook')],
                    'responses' => ['200' => $this->ok(), '404' => $this->errorResponse('Not found')],
                ]),
            ],
            '/admin/settings/store' => [
                'get' => $this->adminOp('Admin: Settings', 'Store information (non-secret general and store settings)', 'settings.view', [
                    'responses' => ['200' => ['description' => 'Settings grouped by general and store', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'object', 'properties' => ['general' => ['type' => 'object'], 'store' => ['type' => 'object']]]]]]]]],
                ]),
            ],
        ];
    }

    /**
     * Existing management paths plus the operation paths; methods on a shared path are combined.
     *
     * @return array<string, mixed>
     */
    private function mergedAdminPaths(): array
    {
        $paths = $this->adminPaths();
        foreach ($this->adminOperationPaths() as $path => $operations) {
            $paths[$path] = array_merge($paths[$path] ?? [], $operations);
        }
        foreach ($this->adminCommercePaths() as $path => $operations) {
            $paths[$path] = array_merge($paths[$path] ?? [], $operations);
        }
        foreach ($this->adminContentPaths() as $path => $operations) {
            $paths[$path] = array_merge($paths[$path] ?? [], $operations);
        }

        return $paths;
    }

    /** @return array<string, mixed> */
    private function adminOperationPaths(): array
    {
        $enum = static fn (array $values): array => ['type' => 'string', 'enum' => $values];
        $int = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $str = ['type' => 'string'];
        $date = ['type' => 'string', 'format' => 'date'];
        $address = ['type' => 'object', 'properties' => array_fill_keys(['name', 'company', 'line1', 'line2', 'city', 'region', 'postal_code', 'country', 'phone'], ['type' => 'string', 'nullable' => true])];
        $orderOk = fn (string $description = 'Order'): array => $this->resource($description, 'AdminOrder');
        $notFound = $this->errorResponse('Not found');
        $invalid = fn (string $description = 'Validation error'): array => $this->errorResponse($description);

        return [
            '/admin/orders' => [
                'post' => $this->adminOp('Admin: Orders', 'Create an order for a customer (priced and placed by the checkout domain)', 'orders.create', [
                    'requestBody' => $this->jsonBody([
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
                'patch' => $this->adminOp('Admin: Orders', 'Edit contact details, addresses, due date and lines of an unpaid order', 'orders.update', [
                    'parameters' => [$this->pathParam('order')],
                    'requestBody' => $this->jsonBody([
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
                'post' => $this->adminOp('Admin: Orders', 'Move an unpaid order to another customer', 'orders.update', [
                    'parameters' => [$this->pathParam('order')],
                    'requestBody' => $this->jsonBody(['customer_id' => $int], ['customer_id']),
                    'responses' => ['200' => $orderOk(), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/orders/{order}/refunds' => [
                'post' => $this->adminOp('Admin: Orders', 'Refund (part of) a paid order through its payment provider', 'payments.refund', [
                    'parameters' => [$this->pathParam('order')],
                    'requestBody' => $this->jsonBody([
                        'amount' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Minor units.'],
                        'reason' => ['type' => 'string', 'maxLength' => 2000],
                        'credit_note_id' => ['type' => 'integer', 'nullable' => true],
                    ], ['amount', 'reason']),
                    'responses' => ['201' => $this->resource('Refund', 'AdminRefund'), '404' => $notFound, '422' => $invalid('Validation error, nothing refundable or provider refusal')],
                ]),
            ],
            '/admin/orders/{order}/invoice' => [
                'post' => $this->adminOp('Admin: Orders', 'Issue the order invoice when it has none (idempotent)', 'invoices.manage', [
                    'parameters' => [$this->pathParam('order')],
                    'responses' => ['201' => $this->resource('Issued invoice', 'AdminInvoice'), '200' => $this->resource('Existing invoice', 'AdminInvoice'), '404' => $notFound],
                ]),
            ],
            '/admin/orders/{order}/invoice/reissue' => [
                'post' => $this->adminOp('Admin: Orders', 'Void the open invoice and issue a replacement from the current order', 'invoices.manage', [
                    'parameters' => [$this->pathParam('order')],
                    'requestBody' => $this->jsonBody(['reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000]], ['reason']),
                    'responses' => ['201' => $this->resource('Replacement invoice', 'AdminInvoice'), '404' => $notFound, '422' => $invalid('No open invoice or the order is not editable')],
                ]),
            ],
            '/admin/orders/{order}/invoices' => [
                'post' => $this->adminOp('Admin: Orders', 'Link a standalone invoice to an unpaid order', 'invoices.manage', [
                    'parameters' => [$this->pathParam('order')],
                    'requestBody' => $this->jsonBody(['invoice_id' => $int], ['invoice_id']),
                    'responses' => ['200' => $orderOk(), '404' => $notFound, '422' => $invalid('Invoice cannot be linked')],
                ]),
            ],
            '/admin/orders/{order}/invoices/{invoice}' => [
                'delete' => $this->adminOp('Admin: Orders', 'Unlink an invoice from an unpaid order', 'invoices.manage', [
                    'parameters' => [$this->pathParam('order'), $this->pathParam('invoice')],
                    'responses' => ['200' => $orderOk(), '404' => $notFound, '422' => $invalid('Invoice cannot be unlinked')],
                ]),
            ],
            '/admin/invoices/{invoice}/credit-notes' => [
                'post' => $this->adminOp('Admin: Invoices', 'Issue a full or partial credit note on a paid invoice', 'invoices.credit', [
                    'parameters' => [$this->pathParam('invoice')],
                    'requestBody' => $this->jsonBody([
                        'reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000],
                        'items' => ['type' => 'array', 'description' => 'Omit to credit the remaining invoice total.', 'items' => ['type' => 'object', 'required' => ['invoice_item_id', 'quantity'], 'properties' => [
                            'invoice_item_id' => $int,
                            'quantity' => ['type' => 'integer', 'minimum' => 1],
                        ]]],
                    ], ['reason']),
                    'responses' => ['201' => $this->resource('Credit note', 'AdminCreditNote'), '404' => $notFound, '422' => $invalid('Validation error or nothing left to credit')],
                ]),
            ],
            '/admin/invoices/{invoice}/debit-notes' => [
                'post' => $this->adminOp('Admin: Invoices', 'Issue a debit note (extra charge) on a paid invoice', 'invoices.debit', [
                    'parameters' => [$this->pathParam('invoice')],
                    'requestBody' => $this->jsonBody([
                        'reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000],
                        'lines' => ['type' => 'array', 'maxItems' => IssueDebitNote::MAX_LINES, 'items' => ['type' => 'object', 'required' => ['label', 'quantity', 'unit_amount'], 'properties' => [
                            'label' => ['type' => 'string', 'maxLength' => 255],
                            'quantity' => ['type' => 'integer', 'minimum' => 1],
                            'unit_amount' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Minor units.'],
                        ]]],
                    ], ['reason', 'lines']),
                    'responses' => ['201' => $this->resource('Debit note', 'AdminDebitNote'), '404' => $notFound, '422' => $invalid('Validation error or invoice not paid')],
                ]),
            ],
            '/admin/debit-notes' => [
                'get' => $this->adminOp('Admin: Invoices', 'List debit notes', 'invoices.view', [
                    'parameters' => $this->listParameters(['customer_id' => $int, 'invoice_id' => $int, 'order_id' => $int], ['id', 'number', 'issued_at', 'total_amount', 'created_at'], 'Searches number, customer name and customer email.'),
                    'responses' => ['200' => $this->paginated('Paginated debit notes', 'AdminDebitNote')],
                ]),
            ],
            '/admin/debit-notes/{debitNote}' => [
                'get' => $this->adminOp('Admin: Invoices', 'Debit note detail', 'invoices.view', [
                    'parameters' => [$this->pathParam('debitNote')],
                    'responses' => ['200' => $this->resource('Debit note', 'AdminDebitNote'), '404' => $notFound],
                ]),
            ],
            '/admin/debit-notes/{debitNote}/pdf' => [
                'get' => $this->adminOp('Admin: Invoices', 'Download the debit note PDF', 'invoices.view', [
                    'parameters' => [$this->pathParam('debitNote')],
                    'responses' => ['200' => $this->pdf(), '404' => $notFound],
                ]),
            ],
            '/admin/products/{product}/prices' => [
                'patch' => $this->adminOp('Admin: Products', 'Replace the per-currency override prices', 'products.update', [
                    'parameters' => [$this->pathParam('product')],
                    'requestBody' => $this->jsonBody(['currency_prices' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer', 'minimum' => 0], 'description' => 'Currency code keyed minor units; codes left out are removed, {} clears all.']], ['currency_prices']),
                    'responses' => ['200' => $this->resource('Product', 'AdminProduct'), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/products/{product}/images' => [
                'post' => $this->adminOp('Admin: Products', 'Upload gallery photos (multipart, field images[])', 'products.update', [
                    'parameters' => [$this->pathParam('product')],
                    'requestBody' => [
                        'required' => true,
                        'content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'required' => ['images'], 'properties' => [
                            'images' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'string', 'format' => 'binary'], 'description' => 'JPEG, PNG, WebP or GIF, at most 4 MB each.'],
                        ]]]],
                    ],
                    'responses' => ['201' => $this->resource('Product with gallery', 'AdminProduct'), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/products/{product}/images/{image}' => [
                'patch' => $this->adminOp('Admin: Products', 'Make a photo primary or move it up or down', 'products.update', [
                    'parameters' => [$this->pathParam('product'), $this->pathParam('image')],
                    'requestBody' => $this->jsonBody(['primary' => ['type' => 'boolean', 'enum' => [true]], 'move' => $enum(['up', 'down'])]),
                    'responses' => ['200' => $this->resource('Product with gallery', 'AdminProduct'), '404' => $notFound, '422' => $invalid()],
                ]),
                'delete' => $this->adminOp('Admin: Products', 'Remove a gallery photo (the next photo becomes primary)', 'products.update', [
                    'parameters' => [$this->pathParam('product'), $this->pathParam('image')],
                    'responses' => ['200' => $this->resource('Product with gallery', 'AdminProduct'), '404' => $notFound],
                ]),
            ],
            '/admin/settings/groups' => [
                'get' => $this->adminOp('Admin: Settings', 'Settings groups the staff user can open', 'settings.view', [
                    'responses' => ['200' => ['description' => 'Groups', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => $str, 'label' => $str, 'description' => ['type' => 'string', 'nullable' => true]]]]]]]]]],
                ]),
            ],
            '/admin/settings/groups/{group}' => [
                'get' => $this->adminOp('Admin: Settings', 'Fields and values of one settings group (secrets omitted)', 'settings.view', [
                    'parameters' => [$this->pathParam('group', 'string')],
                    'responses' => ['200' => $this->resource('Settings group', 'SettingsGroup'), '404' => $notFound],
                ]),
                'patch' => $this->adminOp('Admin: Settings', 'Change settings in one group (partial; secret and image fields stay Admin-only)', 'settings.update', [
                    'parameters' => [$this->pathParam('group', 'string')],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Field key to new value, for example {"site_name": "Lamp Shop"}.']]]],
                    'responses' => ['200' => $this->resource('Settings group', 'SettingsGroup'), '404' => $notFound, '422' => $invalid('Validation error, unknown or Admin-only field')],
                ]),
            ],
            '/admin/currencies' => [
                'get' => $this->adminOp('Admin: Currencies and taxes', 'List currencies', 'currencies.view', [
                    'parameters' => $this->listParameters(['is_active' => $bool], ['id', 'code', 'name', 'is_active', 'created_at'], 'Searches code and name. Default sort: code.'),
                    'responses' => ['200' => $this->paginated('Paginated currencies', 'AdminCurrency')],
                ]),
                'post' => $this->adminOp('Admin: Currencies and taxes', 'Create a currency', 'currencies.create', [
                    'requestBody' => $this->jsonBody($this->currencyInputProperties(), ['code', 'name', 'precision', 'exchange_rate']),
                    'responses' => ['201' => $this->resource('Currency', 'AdminCurrency'), '422' => $invalid()],
                ]),
            ],
            '/admin/currencies/{currency}' => [
                'get' => $this->adminOp('Admin: Currencies and taxes', 'Currency detail', 'currencies.view', [
                    'parameters' => [$this->pathParam('currency')],
                    'responses' => ['200' => $this->resource('Currency', 'AdminCurrency'), '404' => $notFound],
                ]),
                'patch' => $this->adminOp('Admin: Currencies and taxes', 'Update a currency (partial)', 'currencies.update', [
                    'parameters' => [$this->pathParam('currency')],
                    'requestBody' => $this->jsonBody($this->currencyInputProperties()),
                    'responses' => ['200' => $this->resource('Currency', 'AdminCurrency'), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/tax-rates' => [
                'get' => $this->adminOp('Admin: Currencies and taxes', 'List merchant tax rates', 'taxes.view', [
                    'parameters' => $this->listParameters(['country' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 2]], ['id', 'name', 'country', 'rate_bps', 'created_at'], 'Searches name and country. Default sort: country.'),
                    'responses' => ['200' => $this->paginated('Paginated tax rates', 'AdminTaxRate')],
                ]),
                'post' => $this->adminOp('Admin: Currencies and taxes', 'Create a tax rate', 'taxes.manage', [
                    'requestBody' => $this->jsonBody($this->taxRateInputProperties(), ['name', 'rate_bps']),
                    'responses' => ['201' => $this->resource('Tax rate', 'AdminTaxRate'), '422' => $invalid()],
                ]),
            ],
            '/admin/tax-rates/{taxRate}' => [
                'get' => $this->adminOp('Admin: Currencies and taxes', 'Tax rate detail', 'taxes.view', [
                    'parameters' => [$this->pathParam('taxRate')],
                    'responses' => ['200' => $this->resource('Tax rate', 'AdminTaxRate'), '404' => $notFound],
                ]),
                'patch' => $this->adminOp('Admin: Currencies and taxes', 'Update a tax rate (partial)', 'taxes.manage', [
                    'parameters' => [$this->pathParam('taxRate')],
                    'requestBody' => $this->jsonBody($this->taxRateInputProperties()),
                    'responses' => ['200' => $this->resource('Tax rate', 'AdminTaxRate'), '404' => $notFound, '422' => $invalid()],
                ]),
                'delete' => $this->adminOp('Admin: Currencies and taxes', 'Delete a tax rate', 'taxes.manage', [
                    'parameters' => [$this->pathParam('taxRate')],
                    'responses' => ['200' => $this->ok(), '404' => $notFound],
                ]),
            ],
            '/admin/users' => [
                'get' => $this->adminOp('Admin: Staff and roles', 'List staff users (users with at least one role)', 'users.view', [
                    'parameters' => $this->listParameters(['role' => $str], ['id', 'name', 'email', 'created_at'], 'Searches name and email.'),
                    'responses' => ['200' => $this->paginated('Paginated staff users', 'AdminUser')],
                ]),
                'post' => $this->adminOp('Admin: Staff and roles', 'Create a staff user with one grantable role', 'users.create', [
                    'requestBody' => $this->jsonBody([
                        'name' => $str,
                        'email' => ['type' => 'string', 'format' => 'email'],
                        'password' => ['type' => 'string', 'format' => 'password', 'description' => 'Must satisfy the store password policy. Write only.'],
                        'role' => $str,
                    ], ['name', 'email', 'password', 'role']),
                    'responses' => ['201' => $this->resource('Staff user', 'AdminUser'), '422' => $invalid('Validation error or role not grantable')],
                ]),
            ],
            '/admin/users/{user}' => [
                'get' => $this->adminOp('Admin: Staff and roles', 'User detail with roles', 'users.view', [
                    'parameters' => [$this->pathParam('user')],
                    'responses' => ['200' => $this->resource('User', 'AdminUser'), '404' => $notFound],
                ]),
                'patch' => $this->adminOp('Admin: Staff and roles', 'Replace the roles of a user', 'users.update', [
                    'parameters' => [$this->pathParam('user')],
                    'requestBody' => $this->jsonBody(['roles' => ['type' => 'array', 'items' => ['type' => 'string']]], ['roles']),
                    'responses' => ['200' => $this->resource('User', 'AdminUser'), '404' => $notFound, '422' => $invalid('Role not grantable, own roles, owner or last owner')],
                ]),
            ],
            '/admin/roles' => [
                'get' => $this->adminOp('Admin: Staff and roles', 'List roles', 'roles.view', [
                    'parameters' => $this->listParameters([], ['id', 'name', 'created_at'], 'Searches the name. Default sort: name.'),
                    'responses' => ['200' => $this->paginated('Paginated roles', 'AdminRole')],
                ]),
                'post' => $this->adminOp('Admin: Staff and roles', 'Create a role from permissions the staff user holds', 'roles.create', [
                    'requestBody' => $this->jsonBody($this->roleInputProperties(), ['name']),
                    'responses' => ['201' => $this->resource('Role', 'AdminRole'), '422' => $invalid()],
                ]),
            ],
            '/admin/roles/{role}' => [
                'get' => $this->adminOp('Admin: Staff and roles', 'Role detail', 'roles.view', [
                    'parameters' => [$this->pathParam('role')],
                    'responses' => ['200' => $this->resource('Role', 'AdminRole'), '404' => $notFound],
                ]),
                'patch' => $this->adminOp('Admin: Staff and roles', 'Rename a role or replace its permissions (partial)', 'roles.update', [
                    'parameters' => [$this->pathParam('role')],
                    'requestBody' => $this->jsonBody($this->roleInputProperties()),
                    'responses' => ['200' => $this->resource('Role', 'AdminRole'), '404' => $notFound, '422' => $invalid()],
                ]),
                'delete' => $this->adminOp('Admin: Staff and roles', 'Delete an unused role', 'roles.delete', [
                    'parameters' => [$this->pathParam('role')],
                    'responses' => ['200' => $this->ok(), '404' => $notFound, '422' => $invalid('Owner role or still assigned')],
                ]),
            ],
            '/admin/subscriptions' => [
                'get' => $this->adminOp('Admin: Subscriptions', 'List subscriptions', 'subscriptions.view', [
                    'parameters' => $this->listParameters(['status' => $enum(['pending', 'active', 'past_due', 'cancelled', 'ended']), 'customer_id' => $int, 'product_id' => $int], ['id', 'number', 'status', 'next_billing_at', 'created_at'], 'Searches number, customer name and customer email.'),
                    'responses' => ['200' => $this->paginated('Paginated subscriptions', 'AdminSubscription')],
                ]),
            ],
            '/admin/subscriptions/{subscription}' => [
                'get' => $this->adminOp('Admin: Subscriptions', 'Subscription detail', 'subscriptions.view', [
                    'parameters' => [$this->pathParam('subscription')],
                    'responses' => ['200' => $this->resource('Subscription', 'AdminSubscription'), '404' => $notFound],
                ]),
            ],
            '/admin/returns' => [
                'get' => $this->adminOp('Admin: Fulfilment', 'List return requests', 'returns.view', [
                    'parameters' => $this->listParameters(['status' => $enum(['requested', 'approved', 'rejected', 'received', 'completed', 'cancelled']), 'order_id' => $int, 'customer_id' => $int], ['id', 'status', 'requested_at', 'created_at'], 'Searches customer email and reason.'),
                    'responses' => ['200' => $this->paginated('Paginated returns', 'AdminReturn')],
                ]),
            ],
            '/admin/returns/{returnRequest}' => [
                'get' => $this->adminOp('Admin: Fulfilment', 'Return request detail', 'returns.view', [
                    'parameters' => [$this->pathParam('returnRequest')],
                    'responses' => ['200' => $this->resource('Return request', 'AdminReturn'), '404' => $notFound],
                ]),
            ],
            '/admin/shipments' => [
                'get' => $this->adminOp('Admin: Fulfilment', 'List shipments', 'shipping.view', [
                    'parameters' => $this->listParameters(['status' => $enum(['pending', 'processing', 'shipped', 'delivered', 'cancelled']), 'order_id' => $int], ['id', 'status', 'shipped_at', 'delivered_at', 'created_at'], 'Searches tracking number, carrier and external reference.'),
                    'responses' => ['200' => $this->paginated('Paginated shipments', 'AdminShipment')],
                ]),
            ],
            '/admin/shipments/{shipment}' => [
                'get' => $this->adminOp('Admin: Fulfilment', 'Shipment detail', 'shipping.view', [
                    'parameters' => [$this->pathParam('shipment')],
                    'responses' => ['200' => $this->resource('Shipment', 'AdminShipment'), '404' => $notFound],
                ]),
            ],
            '/admin/plan-changes' => [
                'get' => $this->adminOp('Admin: Activity', 'List configured plan changes (upgrade and downgrade paths)', 'plan-changes.view', [
                    'parameters' => $this->listParameters(['from_product_id' => $int, 'is_active' => $bool], ['id', 'sort', 'created_at'], 'Not searchable; use the filters. Default sort: sort.'),
                    'responses' => ['200' => $this->paginated('Paginated plan changes')],
                ]),
            ],
            '/admin/audit-logs' => [
                'get' => $this->adminOp('Admin: Activity', 'List audit log entries (newest first)', 'audit.view', [
                    'parameters' => $this->listParameters(['category' => $str, 'severity' => $str, 'outcome' => $str, 'actor_type' => $str, 'actor_id' => $int, 'action' => $str, 'subject_type' => $str, 'subject_id' => $int, 'request_id' => $str, 'from' => $date, 'to' => $date], ['id', 'created_at'], 'Not searchable with q; use the filters (action, subject_type and request_id match partially).'),
                    'responses' => ['200' => $this->paginated('Paginated audit log', 'AdminAuditLog')],
                ]),
            ],
            '/admin/audit-logs/{auditLog}' => [
                'get' => $this->adminOp('Admin: Activity', 'Audit log entry', 'audit.view', [
                    'parameters' => [$this->pathParam('auditLog')],
                    'responses' => ['200' => $this->resource('Audit log entry', 'AdminAuditLog'), '404' => $notFound],
                ]),
            ],
            '/admin/referrals' => [
                'get' => $this->adminOp('Admin: Activity', 'List referral attributions', 'referrals.view', [
                    'parameters' => $this->listParameters(['status' => $enum(['pending', 'review', 'posted', 'no_reward', 'void']), 'referrer_customer_id' => $int], ['id', 'status', 'created_at'], 'Searches the referral code.'),
                    'responses' => ['200' => $this->paginated('Paginated referral attributions')],
                ]),
            ],
            '/admin/referral-codes' => [
                'get' => $this->adminOp('Admin: Activity', 'List referral codes', 'referrals.view', [
                    'parameters' => $this->listParameters(['customer_id' => $int, 'is_active' => $bool], ['id', 'code', 'uses_count', 'created_at'], 'Searches the code.'),
                    'responses' => ['200' => $this->paginated('Paginated referral codes')],
                ]),
            ],
        ];
    }

    /**
     * Commerce write operations: returns, shipments, subscriptions, plan changes,
     * referral codes, customer account actions and invoice edits.
     *
     * @return array<string, mixed>
     */
    private function adminCommercePaths(): array
    {
        $int = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $nullableString = static fn (int $max): array => ['type' => 'string', 'maxLength' => $max, 'nullable' => true];
        $notFound = $this->errorResponse('Not found');
        $invalid = fn (string $description = 'Validation error'): array => $this->errorResponse($description);
        $inline = static fn (string $description, array $properties, array $meta = []): array => [
            'description' => $description,
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => array_filter([
                'data' => ['type' => 'object', 'properties' => $properties],
                'meta' => $meta === [] ? null : ['type' => 'object', 'properties' => $meta],
            ])]]],
        ];
        $returnOk = $this->resource('Return request', 'AdminReturn');
        $returnAction = fn (string $summary): array => ['post' => $this->adminOp('Admin: Fulfilment', $summary, 'returns.manage', [
            'parameters' => [$this->pathParam('returnRequest')],
            'responses' => ['200' => $returnOk, '404' => $notFound, '422' => $invalid('Transition not allowed from the current status (errors.status)')],
        ])];
        $shipmentOk = $this->resource('Shipment', 'AdminShipment');
        $tracking = [
            'carrier_name' => $nullableString(120),
            'tracking_number' => $nullableString(120),
            'tracking_url' => ['type' => 'string', 'maxLength' => 2048, 'nullable' => true, 'description' => 'http or https only.'],
        ];
        $shipmentAction = fn (string $summary, array $extra = []): array => ['post' => $this->adminOp('Admin: Fulfilment', $summary, 'shipping.manage', array_merge([
            'parameters' => [$this->pathParam('shipment')],
            'responses' => ['200' => $shipmentOk, '404' => $notFound, '422' => $invalid('Transition not allowed from the current status (errors.status)')],
        ], $extra))];
        $subscriptionOk = $this->resource('Subscription', 'AdminSubscription');
        $subscriptionAction = fn (string $summary, array $extra = []): array => ['post' => $this->adminOp('Admin: Subscriptions', $summary, 'subscriptions.manage', array_merge([
            'parameters' => [$this->pathParam('subscription')],
            'responses' => ['200' => $subscriptionOk, '404' => $notFound, '422' => $invalid('Not allowed in the current state (errors.subscription)')],
        ], $extra))];
        $planChange = [
            'id' => $int, 'from_product_id' => $int, 'to_product_id' => $int,
            'change_type' => ['type' => 'string', 'enum' => SavePlanChange::CHANGE_TYPES],
            'timing' => ['type' => 'string', 'enum' => SavePlanChange::TIMINGS],
            'is_active' => $bool, 'sort' => $int,
        ];
        $referralCode = [
            'id' => $int, 'customer_id' => $int, 'code' => ['type' => 'string'], 'is_active' => $bool, 'uses_count' => $int,
            'max_uses' => ['type' => 'integer', 'nullable' => true], 'expires_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
            'reward_percentage' => ['type' => 'integer', 'nullable' => true], 'window_days' => ['type' => 'integer', 'nullable' => true],
        ];
        $referralCodeSettings = [
            'max_uses' => ['type' => 'integer', 'minimum' => 1, 'nullable' => true],
            'expires_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true, 'description' => 'Must be in the future.'],
            'reward_percentage' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100, 'nullable' => true, 'description' => 'Empty uses the store default.'],
            'window_days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365, 'nullable' => true, 'description' => 'Empty uses the store default.'],
        ];
        $referral = ['id' => $int, 'order_id' => $int, 'referral_code_id' => $int, 'code' => ['type' => 'string'], 'status' => ['type' => 'string', 'enum' => ['pending', 'review', 'posted', 'no_reward', 'void']]];
        $referralAction = fn (string $summary): array => ['post' => $this->adminOp('Admin: Activity', $summary, 'referrals.manage', [
            'parameters' => [$this->pathParam('referral')],
            'responses' => ['200' => $inline('Referral attribution', $referral), '404' => $notFound, '422' => $invalid('The attribution is not held for review (errors.status)')],
        ])];
        $customerOk = $this->resource('Customer', 'AdminCustomer');
        $customerAction = fn (string $summary, array $responses, array $extra = []): array => ['post' => $this->adminOp('Admin: Customers', $summary, 'customers.manage', array_merge([
            'parameters' => [$this->pathParam('customer')],
            'responses' => array_merge(['404' => $notFound], $responses),
        ], $extra))];

        return [
            '/admin/returns/{returnRequest}' => [
                'patch' => $this->adminOp('Admin: Fulfilment', 'Save the internal staff notes of a return request', 'returns.manage', [
                    'parameters' => [$this->pathParam('returnRequest')],
                    'requestBody' => $this->jsonBody(['staff_notes' => $nullableString(5000)], ['staff_notes']),
                    'responses' => ['200' => $returnOk, '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/returns/{returnRequest}/approve' => $returnAction('Approve a requested return'),
            '/admin/returns/{returnRequest}/reject' => ['post' => $this->adminOp('Admin: Fulfilment', 'Reject a requested return; the reason is stored as staff notes', 'returns.manage', [
                'parameters' => [$this->pathParam('returnRequest')],
                'requestBody' => $this->jsonBody(['reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000]], ['reason']),
                'responses' => ['200' => $returnOk, '404' => $notFound, '422' => $invalid('Missing reason or transition not allowed')],
            ])],
            '/admin/returns/{returnRequest}/receive' => $returnAction('Mark an approved return as received'),
            '/admin/returns/{returnRequest}/restock' => ['post' => $this->adminOp('Admin: Fulfilment', 'Put returned units back in stock (received or completed returns only)', 'returns.manage', [
                'parameters' => [$this->pathParam('returnRequest')],
                'requestBody' => $this->jsonBody(['items' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'object', 'required' => ['id', 'quantity'], 'properties' => [
                    'id' => ['type' => 'integer', 'description' => 'Return item id (items[].id on the return request).'],
                    'quantity' => ['type' => 'integer', 'minimum' => 0],
                ]]]], ['items']),
                'responses' => [
                    '200' => ['description' => 'Return request with the units restocked by this call in meta.restocked_units', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
                        'data' => ['$ref' => '#/components/schemas/AdminReturn'],
                        'meta' => ['type' => 'object', 'properties' => ['restocked_units' => $int]],
                    ]]]]],
                    '404' => $notFound,
                    '422' => $invalid('Not received yet (errors.status) or more than returned (errors.restock)'),
                ],
            ])],
            '/admin/returns/{returnRequest}/complete' => $returnAction('Complete a received return'),
            '/admin/shipments/{shipment}/process' => $shipmentAction('Mark a pending shipment as processing'),
            '/admin/shipments/{shipment}/ship' => $shipmentAction('Mark a shipment as shipped (emails the customer); optional tracking details', [
                'requestBody' => $this->jsonBody($tracking),
            ]),
            '/admin/shipments/{shipment}/deliver' => $shipmentAction('Mark a shipped shipment as delivered'),
            '/admin/shipments/{shipment}/cancel' => $shipmentAction('Cancel a shipment that is not delivered (also cancels a carrier shipment)'),
            '/admin/shipments/{shipment}/tracking' => [
                'patch' => $this->adminOp('Admin: Fulfilment', 'Update carrier name, tracking number and tracking URL', 'shipping.manage', [
                    'parameters' => [$this->pathParam('shipment')],
                    'requestBody' => $this->jsonBody($tracking),
                    'responses' => ['200' => $shipmentOk, '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/shipments/{shipment}/carrier-shipment' => $shipmentAction('Create the shipment at a configured carrier extension and store its label (paid orders only)', [
                'requestBody' => $this->jsonBody(['carrier_id' => ['type' => 'string', 'maxLength' => 64]], ['carrier_id']),
                'responses' => ['200' => $shipmentOk, '404' => $notFound, '422' => $invalid('Unknown or unconfigured carrier, order not paid or carrier refusal')],
            ]),
            '/admin/shipments/{shipment}/sync-tracking' => $shipmentAction('Fetch tracking and status from the carrier (no-op without a carrier shipment)'),
            '/admin/subscriptions/{subscription}/cancel' => $subscriptionAction('Cancel a subscription at period end (default) or immediately', [
                'requestBody' => $this->jsonBody(['at_period_end' => ['type' => 'boolean', 'default' => true]]),
            ]),
            '/admin/subscriptions/{subscription}/resume' => $subscriptionAction('Undo a scheduled cancellation'),
            '/admin/subscriptions/{subscription}/past-due' => $subscriptionAction('Mark an active subscription as past due (emails the customer)'),
            '/admin/subscriptions/{subscription}/renewals' => $subscriptionAction('Create the next renewal order and run the renewal charge', [
                'responses' => [
                    '201' => ['description' => 'Renewal order', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
                        'data' => ['$ref' => '#/components/schemas/AdminOrder'],
                        'meta' => ['type' => 'object', 'properties' => [
                            'subscription_id' => $int,
                            'charge_outcome' => ['type' => 'string', 'enum' => ['charged', 'pending', 'skipped', 'failed']],
                        ]],
                    ]]]]],
                    '404' => $notFound,
                    '422' => $invalid('Not active, cancellation scheduled or a renewal is already pending'),
                ],
            ]),
            '/admin/plan-changes' => [
                'post' => $this->adminOp('Admin: Activity', 'Create or update the plan change path for a product pair', 'plan-changes.manage', [
                    'requestBody' => $this->jsonBody([
                        'from_product_id' => $int,
                        'to_product_id' => $int,
                        'change_type' => ['type' => 'string', 'enum' => SavePlanChange::CHANGE_TYPES],
                        'timing' => ['type' => 'string', 'enum' => SavePlanChange::TIMINGS],
                        'is_active' => ['type' => 'boolean', 'default' => true],
                        'sort' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
                    ], ['from_product_id', 'to_product_id', 'change_type', 'timing']),
                    'responses' => ['201' => $inline('Created plan change', $planChange), '200' => $inline('Updated plan change (existing pair)', $planChange), '422' => $invalid()],
                ]),
            ],
            '/admin/plan-changes/{planChange}' => [
                'delete' => $this->adminOp('Admin: Activity', 'Delete a plan change path', 'plan-changes.manage', [
                    'parameters' => [$this->pathParam('planChange')],
                    'responses' => ['200' => $this->ok(), '404' => $notFound],
                ]),
            ],
            '/admin/referral-codes' => [
                'post' => $this->adminOp('Admin: Activity', 'Create a referral code for a customer', 'referrals.manage', [
                    'requestBody' => $this->jsonBody(array_merge([
                        'customer_id' => $int,
                        'code' => ['type' => 'string', 'pattern' => '^[A-Z0-9][A-Z0-9_-]{2,63}$', 'description' => 'Upper-cased before validation; unique.'],
                    ], $referralCodeSettings), ['customer_id', 'code']),
                    'responses' => ['201' => $inline('Referral code', $referralCode), '422' => $invalid()],
                ]),
            ],
            '/admin/referral-codes/{referralCode}' => [
                'patch' => $this->adminOp('Admin: Activity', 'Change limits, expiry and reward of a referral code, or disable it', 'referrals.manage', [
                    'parameters' => [$this->pathParam('referralCode')],
                    'requestBody' => $this->jsonBody(array_merge($referralCodeSettings, ['is_active' => $bool])),
                    'responses' => ['200' => $inline('Referral code', $referralCode), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/referrals/{referral}/approve' => $referralAction('Approve a referral held for fraud review and settle its reward'),
            '/admin/referrals/{referral}/reject' => $referralAction('Reject a referral held for fraud review (status void)'),
            '/admin/customers/{customer}' => [
                'delete' => $this->adminOp('Admin: Customers', 'Delete a customer and their account completely (only without orders, invoices, credit or referral records, never a staff account)', 'customers.manage', [
                    'parameters' => [$this->pathParam('customer')],
                    'responses' => ['200' => $this->ok(), '404' => $notFound, '422' => $invalid('Records block full deletion, or an Admin account the token owner may not remove (errors.customer); anonymize instead')],
                ]),
            ],
            '/admin/customers/{customer}/credit-adjustments' => $customerAction('Credit or debit the customer account balance with a reason', [
                '201' => $inline('Ledger entry', [
                    'id' => $int, 'customer_id' => $int, 'entry_type' => ['type' => 'string', 'enum' => ['credit', 'debit']],
                    'amount' => $int, 'balance_after' => $int, 'reason' => ['type' => 'string'], 'staff_user_id' => $int,
                    'created_at' => ['type' => 'string', 'format' => 'date-time'],
                ], ['currency' => ['type' => 'string'], 'balance' => $int, 'available' => $int]),
                '422' => $invalid('Validation error, debit above the available balance, or an account with Admin access that the token holder may not change (owner accounts and accounts with permissions the holder lacks)'),
            ], [
                'requestBody' => $this->jsonBody([
                    'type' => ['type' => 'string', 'enum' => ['credit', 'debit']],
                    'amount' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Minor units.'],
                    'reason' => ['type' => 'string', 'maxLength' => 255],
                ], ['type', 'amount', 'reason']),
            ]),
            '/admin/customers/{customer}/password-reset' => $customerAction('Email the customer a password reset link (no password is set or returned)', [
                '200' => $this->ok(),
                '422' => $invalid('Anonymized, no account or an Admin account the token owner may not change (errors.customer), or throttled (errors.email)'),
            ]),
            '/admin/customers/{customer}/two-factor/disable' => $customerAction('Turn off two-factor authentication for the customer account', [
                '200' => $customerOk,
                '422' => $invalid('No account, or an Admin account the token owner may not change (errors.customer)'),
            ]),
            '/admin/customers/{customer}/email-verification' => $customerAction('Mark the customer email address as verified or unverified', [
                '200' => $customerOk,
                '422' => $invalid('Validation error, no account or an Admin account the token owner may not change (errors.customer)'),
            ], [
                'requestBody' => $this->jsonBody(['verified' => $bool], ['verified']),
            ]),
            '/admin/customers/{customer}/anonymize' => $customerAction('Anonymize the customer (GDPR erasure); orders and invoices are kept', [
                '200' => $customerOk,
                '422' => $invalid('An Admin account the token owner may not remove, or the token owner\'s own account (errors.customer)'),
            ]),
            '/admin/invoices/{invoice}' => [
                'patch' => $this->adminOp('Admin: Invoices', 'Edit the contact, billing, merchant and due date snapshot of an invoice', 'invoices.update', [
                    'parameters' => [$this->pathParam('invoice')],
                    'requestBody' => $this->jsonBody([
                        'customer_name' => ['type' => 'string', 'maxLength' => 255],
                        'customer_email' => ['type' => 'string', 'format' => 'email'],
                        'billing' => ['type' => 'object', 'properties' => array_fill_keys(UpdateInvoiceRequest::BILLING_FIELDS, ['type' => 'string', 'nullable' => true])],
                        'merchant_name' => $nullableString(255),
                        'merchant_address' => $nullableString(2000),
                        'due_at' => ['type' => 'string', 'format' => 'date', 'nullable' => true],
                    ]),
                    'responses' => ['200' => $this->resource('Invoice', 'AdminInvoice'), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
        ];
    }

    /**
     * Content and configuration: pages, navigation menus, product capabilities and
     * the currency actions of the Admin currency screen.
     *
     * @return array<string, mixed>
     */
    private function adminContentPaths(): array
    {
        $str = ['type' => 'string'];
        $nullableStr = ['type' => 'string', 'nullable' => true];
        $int = ['type' => 'integer'];
        $nullableInt = ['type' => 'integer', 'nullable' => true];
        $notFound = $this->errorResponse('Not found');
        $invalid = fn (string $description = 'Validation error'): array => $this->errorResponse($description);
        $data = static fn (string $description, array $schema): array => [
            'description' => $description,
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => $schema]]]],
        ];
        $page = ['type' => 'object', 'properties' => [
            'id' => $int,
            'title' => $str,
            'slug' => $str,
            'status' => ['type' => 'string', 'enum' => ['draft', 'published']],
            'body' => $nullableStr,
            'body_format' => ['type' => 'string', 'enum' => ['plain', 'html']],
            'url' => ['type' => 'string', 'nullable' => true, 'description' => 'Storefront URL while published.'],
            'created_at' => ['type' => 'string', 'format' => 'date-time'],
            'updated_at' => ['type' => 'string', 'format' => 'date-time'],
        ]];
        $pageInput = [
            'title' => ['type' => 'string', 'maxLength' => 255],
            'slug' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Letters, digits and hyphens; reserved words such as admin or cart are refused. Defaults to the slugged title.'],
            'body' => ['type' => 'string', 'nullable' => true, 'maxLength' => 200000, 'description' => 'HTML, cleaned by the page sanitizer (scripts and event attributes are removed).'],
            'status' => ['type' => 'string', 'enum' => ['draft', 'published'], 'description' => 'Defaults to draft on create.'],
        ];
        $menuItem = ['type' => 'object', 'properties' => [
            'id' => $int,
            'parent_id' => $nullableInt,
            'label' => ['type' => 'string', 'description' => 'Label in the store language.'],
            'translations' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Label per extra store language, for example {"nl": "Over ons"}.'],
            'type' => ['type' => 'string', 'enum' => ['url', 'page', 'category']],
            'url' => $nullableStr,
            'page_id' => $nullableInt,
            'category_id' => $nullableInt,
            'sort' => $int,
            'resolved_url' => ['type' => 'string', 'nullable' => true, 'description' => 'Null while the target page or category is not public.'],
        ]];
        $menu = ['type' => 'object', 'properties' => [
            'handle' => ['type' => 'string', 'enum' => ['header', 'footer', 'footer_legal']],
            'name' => $str,
            'base_locale' => $str,
            'translation_locales' => ['type' => 'array', 'items' => $str],
            'items' => ['type' => 'array', 'items' => $menuItem],
        ]];
        $menuItemInput = [
            'label' => ['type' => 'string', 'maxLength' => 120],
            'translations' => ['type' => 'object', 'additionalProperties' => ['type' => 'string', 'nullable' => true, 'maxLength' => 120], 'description' => 'Keys are store languages other than the base language; null or "" removes a translation.'],
            'type' => ['type' => 'string', 'enum' => ['url', 'page', 'category']],
            'url' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Path starting with /, #anchor, http(s) URL, mailto: or tel:. Required for type url.'],
            'page_id' => ['type' => 'integer', 'description' => 'Required for type page.'],
            'category_id' => ['type' => 'integer', 'description' => 'Required for type category.'],
        ];
        $capabilities = ['type' => 'object', 'properties' => [
            'product_id' => $int,
            'enabled' => ['type' => 'array', 'items' => $str],
            'unavailable' => ['type' => 'array', 'items' => $str, 'description' => 'Enabled capabilities whose Module is off; kept untouched.'],
            'capabilities' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'key' => $str,
                'label' => $str,
                'description' => $nullableStr,
                'requires' => ['type' => 'array', 'items' => $str],
                'module' => $nullableStr,
                'enabled' => ['type' => 'boolean'],
                'config' => ['type' => 'object', 'nullable' => true, 'description' => 'Secret provider settings are shown as [REDACTED].'],
            ]]],
            'stock_quantity' => $nullableInt,
        ]];
        $handle = $this->pathParam('handle', 'string');

        return [
            '/admin/pages' => [
                'get' => $this->adminOp('Admin: Content', 'List content pages', 'pages.view', [
                    'parameters' => $this->listParameters(['status' => ['type' => 'string', 'enum' => ['draft', 'published']]], ['id', 'title', 'slug', 'status', 'created_at', 'updated_at'], 'Searches title and slug. Default sort: title.'),
                    'responses' => ['200' => $this->paginated('Paginated pages')],
                ]),
                'post' => $this->adminOp('Admin: Content', 'Create a content page', 'pages.manage', [
                    'requestBody' => $this->jsonBody($pageInput, ['title']),
                    'responses' => ['201' => $data('Page', $page), '422' => $invalid()],
                ]),
            ],
            '/admin/pages/{page}' => [
                'get' => $this->adminOp('Admin: Content', 'Page detail', 'pages.view', [
                    'parameters' => [$this->pathParam('page')],
                    'responses' => ['200' => $data('Page', $page), '404' => $notFound],
                ]),
                'patch' => $this->adminOp('Admin: Content', 'Update a page (partial)', 'pages.manage', [
                    'parameters' => [$this->pathParam('page')],
                    'requestBody' => $this->jsonBody($pageInput),
                    'responses' => ['200' => $data('Page', $page), '404' => $notFound, '422' => $invalid()],
                ]),
                'delete' => $this->adminOp('Admin: Content', 'Delete a page', 'pages.manage', [
                    'parameters' => [$this->pathParam('page')],
                    'responses' => ['200' => $this->ok(), '404' => $notFound],
                ]),
            ],
            '/admin/menus' => [
                'get' => $this->adminOp('Admin: Content', 'The store menus (header, footer, footer legal) with their items', 'navigation.view', [
                    'responses' => ['200' => $data('Menus', ['type' => 'array', 'items' => $menu])],
                ]),
            ],
            '/admin/menus/{handle}' => [
                'get' => $this->adminOp('Admin: Content', 'One menu with its items', 'navigation.view', [
                    'parameters' => [$handle],
                    'responses' => ['200' => $data('Menu', $menu), '404' => $notFound],
                ]),
            ],
            '/admin/menus/{handle}/items' => [
                'post' => $this->adminOp('Admin: Content', 'Add a menu item at the end of the menu', 'navigation.manage', [
                    'parameters' => [$handle],
                    'requestBody' => $this->jsonBody($menuItemInput, ['label', 'type']),
                    'responses' => ['201' => $data('Menu item', $menuItem), '404' => $notFound, '422' => $invalid('Validation error or unsafe link')],
                ]),
            ],
            '/admin/menus/{handle}/items/reorder' => [
                'post' => $this->adminOp('Admin: Content', 'Set the order of the top-level menu items', 'navigation.manage', [
                    'parameters' => [$handle],
                    'requestBody' => $this->jsonBody(['items' => ['type' => 'array', 'items' => $int, 'description' => 'Every top-level item id of the menu, exactly once, in the new order.']], ['items']),
                    'responses' => ['200' => $data('Menu', $menu), '404' => $notFound, '422' => $invalid('The list does not match the menu items')],
                ]),
            ],
            '/admin/menus/{handle}/items/{item}' => [
                'patch' => $this->adminOp('Admin: Content', 'Update a menu item (partial; translations are merged per language)', 'navigation.manage', [
                    'parameters' => [$handle, $this->pathParam('item')],
                    'requestBody' => $this->jsonBody($menuItemInput),
                    'responses' => ['200' => $data('Menu item', $menuItem), '404' => $notFound, '422' => $invalid('Validation error or unsafe link')],
                ]),
                'delete' => $this->adminOp('Admin: Content', 'Remove a menu item', 'navigation.manage', [
                    'parameters' => [$handle, $this->pathParam('item')],
                    'responses' => ['200' => $this->ok(), '404' => $notFound],
                ]),
            ],
            '/admin/products/{product}/capabilities' => [
                'get' => $this->adminOp('Admin: Products', 'Capabilities the product can use (enabled Modules only) and their settings', 'products.view', [
                    'parameters' => [$this->pathParam('product')],
                    'responses' => ['200' => $data('Product capabilities', $capabilities), '404' => $notFound],
                ]),
                'patch' => $this->adminOp('Admin: Products', 'Replace the enabled capabilities and change their settings', 'products.update', [
                    'parameters' => [$this->pathParam('product')],
                    'requestBody' => $this->jsonBody([
                        'capabilities' => ['type' => 'array', 'items' => $str, 'description' => 'Full set of capabilities to enable; each must be available and come with the capabilities it requires.'],
                        'shippable' => ['type' => 'object', 'properties' => ['weight_grams' => ['type' => 'integer', 'minimum' => 0]]],
                        'subscribable' => ['type' => 'object', 'properties' => [
                            'interval' => ['type' => 'string', 'enum' => ['day', 'week', 'month', 'year']],
                            'interval_count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
                            'trial_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                        ]],
                        'provisionable' => ['type' => 'object', 'properties' => [
                            'server_id' => $nullableInt,
                            'provider_key' => $nullableStr,
                            'provider_settings' => ['type' => 'object', 'description' => 'Provider product settings; send [REDACTED] or "" to keep a stored secret.'],
                        ]],
                        'domain_registration' => ['type' => 'object', 'properties' => [
                            'registrar_key' => $nullableStr,
                            'dns_provider_key' => $nullableStr,
                            'domain_name' => $nullableStr,
                            'auto_renew' => ['type' => 'boolean'],
                            'years' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                            'allowed_tlds' => ['type' => 'array', 'items' => $str],
                        ]],
                        'digital_secret' => ['type' => 'object', 'properties' => ['source' => ['type' => 'string', 'enum' => ['pool', 'manual', 'provider']]]],
                        'stock_quantity' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Applied when the product has inventory.'],
                    ], ['capabilities']),
                    'responses' => ['200' => $data('Product capabilities', $capabilities), '404' => $notFound, '422' => $invalid('Validation error, unavailable capability or missing requirement')],
                ]),
            ],
            '/admin/currencies/sync-rates' => [
                'post' => $this->adminOp('Admin: Currencies and taxes', 'Fetch exchange rates against the base currency now (synchronous)', 'currencies.update', [
                    'responses' => [
                        '200' => $data('Sync result', ['type' => 'object', 'properties' => ['updated' => $int, 'base' => $str]]),
                        '502' => $this->errorResponse('The rate provider could not be reached (exchange_rates_unavailable)'),
                    ],
                ]),
            ],
            '/admin/currencies/{currency}/base' => [
                'post' => $this->adminOp('Admin: Currencies and taxes', 'Make an active currency the base currency (its rate becomes 1)', 'settings.update', [
                    'parameters' => [$this->pathParam('currency')],
                    'responses' => ['200' => $this->resource('Currency', 'AdminCurrency'), '404' => $notFound, '422' => $invalid('The currency is not active')],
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

    /**
     * @param  string|list<string>  $permission
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function adminOp(string $tag, string $summary, string|array $permission, array $extra = []): array
    {
        $permissions = is_array($permission) ? $permission : [$permission];

        return array_merge([
            'tags' => [$tag],
            'summary' => $summary,
            'security' => [['bearerAuth' => []]],
            'x-required-ability' => count($permissions) === 1 ? $permissions[0] : $permissions,
            'x-required-permission' => count($permissions) === 1 ? $permissions[0] : $permissions,
            'x-audience' => 'staff',
        ], $extra, [
            'responses' => array_merge(
                [
                    '401' => $this->errorResponse('Unauthenticated or expired token'),
                    '403' => $this->errorResponse('Token lacks the ability (insufficient_scope), the staff user lacks the permission (insufficient_permission) or IP not allowed'),
                    '429' => $this->errorResponse('Rate limited (240 requests per minute per staff user)'),
                ],
                $extra['responses'] ?? [],
            ),
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $filters
     * @param  list<string>  $sortable
     * @return list<array<string, mixed>>
     */
    private function listParameters(array $filters, array $sortable, string $searchDescription): array
    {
        $parameters = [
            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 200], 'description' => $searchDescription],
        ];
        foreach ($filters as $name => $schema) {
            $parameters[] = ['name' => $name, 'in' => 'query', 'schema' => $schema];
        }
        $parameters[] = [
            'name' => 'sort',
            'in' => 'query',
            'schema' => ['type' => 'string', 'enum' => array_merge($sortable, array_map(static fn (string $column): string => '-'.$column, $sortable))],
            'description' => 'Prefix with "-" for descending. Default: -id.',
        ];
        $parameters[] = $this->ref('page');
        $parameters[] = $this->ref('perPage');

        return $parameters;
    }

    /** @return array<string, mixed> */
    private function ref(string $parameter): array
    {
        return ['$ref' => '#/components/parameters/'.$parameter];
    }

    /** @return array<string, mixed> */
    private function pathParam(string $name, string $type = 'integer'): array
    {
        return ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => $type]];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    private function jsonBody(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return [
            'required' => $required !== [],
            'content' => ['application/json' => ['schema' => $schema]],
        ];
    }

    /** @return array<string, mixed> */
    private function refBody(string $schema, bool $required = true): array
    {
        return [
            'required' => $required,
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$schema]]],
        ];
    }

    /** @return array<string, mixed> */
    private function paginated(string $description, ?string $schema = null): array
    {
        return [
            'description' => $description,
            'content' => ['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'array', 'items' => $schema === null ? ['type' => 'object'] : ['$ref' => '#/components/schemas/'.$schema]],
                    'links' => ['type' => 'object'],
                    'meta' => ['$ref' => '#/components/schemas/PaginationMeta'],
                ],
            ]]],
        ];
    }

    /** @return array<string, mixed> */
    private function resource(string $description, string $schema): array
    {
        return [
            'description' => $description,
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/'.$schema]]]]],
        ];
    }

    /** @return array<string, mixed> */
    private function errorResponse(string $description): array
    {
        return [
            'description' => $description,
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
        ];
    }

    /** @return array<string, mixed> */
    private function ok(): array
    {
        return [
            'description' => 'Done',
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']]]]],
        ];
    }

    /** @return array<string, mixed> */
    private function pdf(): array
    {
        return [
            'description' => 'PDF document',
            'content' => ['application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']]],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function addressInputProperties(): array
    {
        return [
            'label' => ['type' => 'string', 'nullable' => true, 'maxLength' => 80],
            'name' => ['type' => 'string'],
            'company' => ['type' => 'string', 'nullable' => true],
            'line1' => ['type' => 'string'],
            'line2' => ['type' => 'string', 'nullable' => true],
            'city' => ['type' => 'string'],
            'region' => ['type' => 'string', 'nullable' => true],
            'postal_code' => ['type' => 'string'],
            'country' => ['type' => 'string', 'description' => 'ISO 3166-1 alpha-2'],
            'phone' => ['type' => 'string', 'nullable' => true],
            'is_default_billing' => ['type' => 'boolean'],
            'is_default_shipping' => ['type' => 'boolean'],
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
            'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Public HTTPS URL without credentials; private and loopback addresses are refused.'],
            'secret' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Used to sign deliveries. Write only.'],
            'events' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'See GET /admin/webhooks/events.'],
            'active' => ['type' => 'boolean'],
        ];
    }
}
