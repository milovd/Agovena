<?php

declare(strict_types=1);

namespace App\Agovena\Api;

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
            ],
            'components' => $this->components(),
            'paths' => array_merge($this->customerPaths(), $this->adminPaths()),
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
                    ], ['email', 'password', 'name']),
                    'responses' => [
                        '201' => ['description' => 'Plain token shown once', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['token' => ['type' => 'string'], 'token_type' => ['type' => 'string', 'example' => 'Bearer'], 'name' => ['type' => 'string']]]]]],
                        '422' => $this->errorResponse('Invalid credentials or validation error'),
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
                    'responses' => ['200' => $this->resource('Customer', 'AdminCustomer'), '404' => $this->errorResponse('Not found'), '422' => $this->errorResponse('Validation error or anonymized customer')],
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
