<?php

declare(strict_types=1);

namespace App\Agovena\Api\OpenApi;

/**
 * Customer and storefront paths: catalog, auth, account, cart, checkout and the
 * signed-in customer's orders, invoices, tickets, subscriptions and downloads.
 *
 * @internal Used by OpenApiDocument only.
 */
final class CustomerPaths implements PathGroup
{
    public function __construct(private readonly SpecBuilder $spec) {}

    /** @return array<string, mixed> */
    public function paths(): array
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
                ['401' => $this->spec->errorResponse('Unauthenticated'), '403' => $this->spec->errorResponse('Missing token ability (insufficient_scope) or IP not allowed')],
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
                        $this->spec->ref('q'),
                        ['name' => 'category', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Category slug'],
                        $this->spec->ref('page'),
                    ],
                    'responses' => ['200' => $this->spec->paginated('Paginated products')],
                ]),
            ],
            '/products/{slug}' => [
                'get' => $public('Catalog', 'Product detail', [
                    'parameters' => [$this->spec->pathParam('slug', 'string')],
                    'responses' => ['200' => ['description' => 'Product'], '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/categories' => [
                'get' => $public('Catalog', 'List active categories', ['responses' => ['200' => ['description' => 'Categories']]]),
            ],
            '/categories/{slug}' => [
                'get' => $public('Catalog', 'Category with products', [
                    'parameters' => [$this->spec->pathParam('slug', 'string')],
                    'responses' => ['200' => ['description' => 'Category and products'], '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/search' => [
                'get' => $public('Catalog', 'Product search', [
                    'parameters' => [$this->spec->ref('q')],
                    'responses' => ['200' => ['description' => 'Matches']],
                ]),
            ],
            '/auth/tokens' => [
                'post' => $public('Auth', 'Create a personal API token with email and password', [
                    'requestBody' => $this->spec->jsonBody([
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
                        'expires_in_days' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'description' => 'Optional. Days until the token expires, at the end of that day. Default 90 (AGOVENA_API_TOKEN_DEFAULT_DAYS), at most 365 (AGOVENA_API_TOKEN_MAX_DAYS).',
                        ],
                    ], ['email', 'password', 'name']),
                    'responses' => [
                        '201' => ['description' => 'Plain token shown once', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['token' => ['type' => 'string', 'example' => '12|agv_...'], 'token_type' => ['type' => 'string', 'example' => 'Bearer'], 'name' => ['type' => 'string'], 'expires_at' => ['type' => 'string', 'format' => 'date-time']]]]]],
                        '403' => $this->spec->errorResponse('two_factor_required when the account uses two-factor and no two_factor_code was sent; sensitive_abilities_require_admin for sensitive abilities'),
                        '422' => $this->spec->errorResponse('Invalid credentials, an invalid two_factor_code or a validation error'),
                        '429' => $this->spec->errorResponse('Rate limited (5 per minute per IP and email)'),
                    ],
                ]),
                'delete' => $customer('Auth', 'Revoke the current token', 'tokens.revoke', [
                    'responses' => ['200' => $this->spec->ok()],
                ]),
            ],
            '/me' => [
                'get' => $customer('Account', 'Current customer', 'account.read', ['responses' => ['200' => ['description' => 'Account']]]),
                'patch' => $customer('Account', 'Update the customer name', 'account.update', [
                    'requestBody' => $this->spec->jsonBody(['name' => ['type' => 'string', 'maxLength' => 255]], ['name']),
                    'responses' => ['200' => ['description' => 'Account'], '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/addresses' => [
                'get' => $customer('Account', 'List addresses', 'addresses.read', ['responses' => ['200' => ['description' => 'Addresses']]]),
                'post' => $customer('Account', 'Create address', 'addresses.create', [
                    'requestBody' => $this->spec->jsonBody($this->addressInputProperties(), ['name', 'line1', 'city', 'postal_code', 'country']),
                    'responses' => ['201' => ['description' => 'Address'], '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/addresses/{address}' => [
                'patch' => $customer('Account', 'Update address', 'addresses.update', [
                    'parameters' => [$this->spec->pathParam('address')],
                    'requestBody' => $this->spec->jsonBody($this->addressInputProperties()),
                    'responses' => ['200' => ['description' => 'Address'], '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
                'delete' => $customer('Account', 'Delete address', 'addresses.delete', [
                    'parameters' => [$this->spec->pathParam('address')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $this->spec->errorResponse('Not found')],
                ]),
            ],
            '/cart' => [
                'get' => $public('Cart', 'Current cart', array_merge($cartSecurity, ['responses' => ['200' => ['description' => 'Cart with lines, totals and the cart token']]])),
                'post' => $public('Cart', 'Add a line', array_merge($cartSecurity, [
                    'requestBody' => $this->spec->jsonBody([
                        'product_id' => ['type' => 'integer'],
                        'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 99],
                        'selections' => ['type' => 'object', 'description' => 'Purchase option selections keyed by option key.'],
                    ], ['product_id']),
                    'responses' => ['200' => ['description' => 'Cart'], '422' => $this->spec->errorResponse('Validation error')],
                ])),
            ],
            '/cart/{lineKey}' => [
                'patch' => $public('Cart', 'Change the quantity of a line (0 removes it)', array_merge($cartSecurity, [
                    'parameters' => [$this->spec->pathParam('lineKey', 'string')],
                    'requestBody' => $this->spec->jsonBody(['quantity' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 99]], ['quantity']),
                    'responses' => ['200' => ['description' => 'Cart'], '422' => $this->spec->errorResponse('Validation error')],
                ])),
                'delete' => $public('Cart', 'Remove a line', array_merge($cartSecurity, [
                    'parameters' => [$this->spec->pathParam('lineKey', 'string')],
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
                    'responses' => ['201' => ['description' => 'Order'], '422' => $this->spec->errorResponse('Invalid state or validation error'), '429' => $this->spec->errorResponse('Rate limited (10 per minute)')],
                ]),
            ],
            '/orders' => [
                'get' => $customer('Commerce', 'Order history of the signed-in customer', 'orders.read', [
                    'parameters' => [$this->spec->ref('page')],
                    'responses' => ['200' => $this->spec->paginated('Paginated orders')],
                ]),
            ],
            '/orders/{order}' => [
                'get' => $customer('Commerce', 'Order detail', 'orders.read', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'responses' => ['200' => ['description' => 'Order'], '404' => $this->spec->errorResponse('Not found or not owned')],
                ]),
            ],
            '/orders/{order}/pay' => [
                'post' => $customer('Checkout', 'Start payment for an unpaid order', 'orders.pay', [
                    'parameters' => [$this->spec->pathParam('order')],
                    'responses' => ['200' => ['description' => 'Payment attempt with redirect information'], '404' => $this->spec->errorResponse('Not found'), '422' => $this->spec->errorResponse('Cannot pay')],
                ]),
            ],
            '/invoices' => [
                'get' => $customer('Commerce', 'Invoices of the signed-in customer', 'invoices.read', [
                    'parameters' => [$this->spec->ref('page')],
                    'responses' => ['200' => $this->spec->paginated('Paginated invoices')],
                ]),
            ],
            '/invoices/{invoice}' => [
                'get' => $customer('Commerce', 'Invoice detail', 'invoices.read', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'responses' => ['200' => ['description' => 'Invoice'], '404' => $this->spec->errorResponse('Not found or not owned')],
                ]),
            ],
            '/invoices/{invoice}/pdf' => [
                'get' => $customer('Commerce', 'Download the invoice PDF', 'invoices.read', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'responses' => ['200' => $this->spec->pdf(), '404' => $this->spec->errorResponse('Not found or not owned')],
                ]),
            ],
            '/credit-notes' => [
                'get' => $customer('Commerce', 'Credit notes of the signed-in customer', 'credit_notes.read', [
                    'parameters' => [$this->spec->ref('page')],
                    'responses' => ['200' => $this->spec->paginated('Paginated credit notes')],
                ]),
            ],
            '/credit-notes/{creditNote}' => [
                'get' => $customer('Commerce', 'Credit note detail', 'credit_notes.read', [
                    'parameters' => [$this->spec->pathParam('creditNote')],
                    'responses' => ['200' => ['description' => 'Credit note'], '404' => $this->spec->errorResponse('Not found or not owned')],
                ]),
            ],
            '/credit-notes/{creditNote}/pdf' => [
                'get' => $customer('Commerce', 'Download the credit note PDF', 'credit_notes.read', [
                    'parameters' => [$this->spec->pathParam('creditNote')],
                    'responses' => ['200' => $this->spec->pdf(), '404' => $this->spec->errorResponse('Not found or not owned')],
                ]),
            ],
            '/support-tickets' => [
                'get' => $customer('Support', 'Support tickets of the signed-in customer', 'tickets.read', [
                    'parameters' => [$this->spec->ref('page')],
                    'responses' => ['200' => $this->spec->paginated('Paginated tickets')],
                ]),
                'post' => $customer('Support', 'Open a support ticket', 'tickets.create', [
                    'requestBody' => $this->spec->jsonBody([
                        'subject' => ['type' => 'string', 'maxLength' => 255],
                        'body' => ['type' => 'string', 'maxLength' => 20000],
                        'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high']],
                        'order_id' => ['type' => 'integer', 'nullable' => true, 'description' => 'Must be an order of the customer.'],
                    ], ['subject', 'body']),
                    'responses' => ['201' => ['description' => 'Ticket with messages'], '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/support-tickets/{ticket}' => [
                'get' => $customer('Support', 'Support ticket detail with public messages', 'tickets.read', [
                    'parameters' => [$this->spec->pathParam('ticket')],
                    'responses' => ['200' => ['description' => 'Ticket with messages'], '404' => $this->spec->errorResponse('Not found or not owned')],
                ]),
            ],
            '/support-tickets/{ticket}/messages' => [
                'post' => $customer('Support', 'Reply to a support ticket', 'tickets.reply', [
                    'parameters' => [$this->spec->pathParam('ticket')],
                    'requestBody' => $this->spec->jsonBody(['body' => ['type' => 'string', 'maxLength' => 20000]], ['body']),
                    'responses' => ['201' => ['description' => 'Ticket with messages'], '404' => $this->spec->errorResponse('Not found or not owned'), '422' => $this->spec->errorResponse('Validation error')],
                ]),
            ],
            '/subscriptions' => [
                'get' => $customer('Commerce', 'Subscriptions (when the recurring capability is available)', 'subscriptions.read', [
                    'responses' => ['200' => $this->spec->paginated('Paginated subscriptions'), '404' => $this->spec->errorResponse('Capability unavailable')],
                ]),
            ],
            '/subscriptions/{subscription}' => [
                'get' => $customer('Commerce', 'Subscription detail (when the recurring capability is available)', 'subscriptions.read', [
                    'parameters' => [$this->spec->pathParam('subscription')],
                    'responses' => ['200' => ['description' => 'Subscription'], '404' => $this->spec->errorResponse('Capability unavailable or not owned')],
                ]),
            ],
            '/services' => [
                'get' => $customer('Commerce', 'Provisioned services (when the Provisioning module is enabled)', 'services.read', [
                    'responses' => ['200' => $this->spec->paginated('Paginated services'), '404' => $this->spec->errorResponse('Capability unavailable')],
                ]),
            ],
            '/services/{instance}' => [
                'get' => $customer('Commerce', 'Service detail (when the Provisioning module is enabled)', 'services.read', [
                    'parameters' => [$this->spec->pathParam('instance')],
                    'responses' => ['200' => ['description' => 'Service'], '404' => $this->spec->errorResponse('Capability unavailable or not owned')],
                ]),
            ],
            '/downloads' => [
                'get' => $customer('Commerce', 'Download entitlements (when the Downloads module is enabled)', 'downloads.read', [
                    'responses' => ['200' => $this->spec->paginated('Paginated downloads'), '404' => $this->spec->errorResponse('Capability unavailable')],
                ]),
            ],
            '/downloads/{token}' => [
                'get' => $customer('Commerce', 'Download file (when the Downloads module is enabled)', 'downloads.read', [
                    'parameters' => [$this->spec->pathParam('token', 'string')],
                    'responses' => ['200' => ['description' => 'File download'], '404' => $this->spec->errorResponse('Capability unavailable or not owned')],
                ]),
            ],
            '/digital-secrets' => [
                'get' => $customer('Commerce', 'Digital deliveries (when the Digital Delivery module is enabled)', 'digital_secrets.read', [
                    'responses' => ['200' => $this->spec->paginated('Paginated owner-scoped secret deliveries (plaintext only for the authenticated customer)'), '404' => $this->spec->errorResponse('Capability unavailable')],
                ]),
            ],
            '/event-tickets' => [
                'get' => $customer('Commerce', 'Event tickets (when the Events module is enabled)', 'event_tickets.read', [
                    'responses' => ['200' => $this->spec->paginated('Paginated tickets'), '404' => $this->spec->errorResponse('Capability unavailable')],
                ]),
            ],
            '/event-tickets/{token}' => [
                'get' => $customer('Commerce', 'Event ticket detail (when the Events module is enabled)', 'event_tickets.read', [
                    'parameters' => [$this->spec->pathParam('token', 'string')],
                    'responses' => ['200' => ['description' => 'Event ticket'], '404' => $this->spec->errorResponse('Capability unavailable or not owned')],
                ]),
            ],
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
}
