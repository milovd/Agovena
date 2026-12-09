<?php

declare(strict_types=1);

namespace App\Agovena\Api\OpenApi;

use App\Agovena\PlanChanges\SavePlanChange;
use App\Http\Requests\Api\V1\Admin\UpdateInvoiceRequest;

/**
 * Commerce write operations: returns, shipments, subscriptions, plan changes,
 * referral codes, customer account actions and invoice edits.
 *
 * @internal Used by OpenApiDocument only.
 */
final class AdminCommercePaths implements PathGroup
{
    public function __construct(private readonly SpecBuilder $spec) {}

    /** @return array<string, mixed> */
    public function paths(): array
    {
        $int = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $nullableString = static fn (int $max): array => ['type' => 'string', 'maxLength' => $max, 'nullable' => true];
        $notFound = $this->spec->errorResponse('Not found');
        $invalid = fn (string $description = 'Validation error'): array => $this->spec->errorResponse($description);
        $inline = static fn (string $description, array $properties, array $meta = []): array => [
            'description' => $description,
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => array_filter([
                'data' => ['type' => 'object', 'properties' => $properties],
                'meta' => $meta === [] ? null : ['type' => 'object', 'properties' => $meta],
            ])]]],
        ];
        $returnOk = $this->spec->resource('Return request', 'AdminReturn');
        $returnAction = fn (string $summary): array => ['post' => $this->spec->adminOp('Admin: Fulfilment', $summary, 'returns.manage', [
            'parameters' => [$this->spec->pathParam('returnRequest')],
            'responses' => ['200' => $returnOk, '404' => $notFound, '422' => $invalid('Transition not allowed from the current status (errors.status)')],
        ])];
        $shipmentOk = $this->spec->resource('Shipment', 'AdminShipment');
        $tracking = [
            'carrier_name' => $nullableString(120),
            'tracking_number' => $nullableString(120),
            'tracking_url' => ['type' => 'string', 'maxLength' => 2048, 'nullable' => true, 'description' => 'http or https only.'],
        ];
        $shipmentAction = fn (string $summary, array $extra = []): array => ['post' => $this->spec->adminOp('Admin: Fulfilment', $summary, 'shipping.manage', array_merge([
            'parameters' => [$this->spec->pathParam('shipment')],
            'responses' => ['200' => $shipmentOk, '404' => $notFound, '422' => $invalid('Transition not allowed from the current status (errors.status)')],
        ], $extra))];
        $subscriptionOk = $this->spec->resource('Subscription', 'AdminSubscription');
        $subscriptionAction = fn (string $summary, array $extra = []): array => ['post' => $this->spec->adminOp('Admin: Subscriptions', $summary, 'subscriptions.manage', array_merge([
            'parameters' => [$this->spec->pathParam('subscription')],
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
        $referralAction = fn (string $summary): array => ['post' => $this->spec->adminOp('Admin: Activity', $summary, 'referrals.manage', [
            'parameters' => [$this->spec->pathParam('referral')],
            'responses' => ['200' => $inline('Referral attribution', $referral), '404' => $notFound, '422' => $invalid('The attribution is not held for review (errors.status)')],
        ])];
        $customerOk = $this->spec->resource('Customer', 'AdminCustomer');
        $customerAction = fn (string $summary, array $responses, array $extra = []): array => ['post' => $this->spec->adminOp('Admin: Customers', $summary, 'customers.manage', array_merge([
            'parameters' => [$this->spec->pathParam('customer')],
            'responses' => array_merge(['404' => $notFound], $responses),
        ], $extra))];

        return [
            '/admin/returns/{returnRequest}' => [
                'patch' => $this->spec->adminOp('Admin: Fulfilment', 'Save the internal staff notes of a return request', 'returns.manage', [
                    'parameters' => [$this->spec->pathParam('returnRequest')],
                    'requestBody' => $this->spec->jsonBody(['staff_notes' => $nullableString(5000)], ['staff_notes']),
                    'responses' => ['200' => $returnOk, '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/returns/{returnRequest}/approve' => $returnAction('Approve a requested return'),
            '/admin/returns/{returnRequest}/reject' => ['post' => $this->spec->adminOp('Admin: Fulfilment', 'Reject a requested return; the reason is stored as staff notes', 'returns.manage', [
                'parameters' => [$this->spec->pathParam('returnRequest')],
                'requestBody' => $this->spec->jsonBody(['reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000]], ['reason']),
                'responses' => ['200' => $returnOk, '404' => $notFound, '422' => $invalid('Missing reason or transition not allowed')],
            ])],
            '/admin/returns/{returnRequest}/receive' => $returnAction('Mark an approved return as received'),
            '/admin/returns/{returnRequest}/restock' => ['post' => $this->spec->adminOp('Admin: Fulfilment', 'Put returned units back in stock (received or completed returns only)', 'returns.manage', [
                'parameters' => [$this->spec->pathParam('returnRequest')],
                'requestBody' => $this->spec->jsonBody(['items' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'object', 'required' => ['id', 'quantity'], 'properties' => [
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
                'requestBody' => $this->spec->jsonBody($tracking),
            ]),
            '/admin/shipments/{shipment}/deliver' => $shipmentAction('Mark a shipped shipment as delivered'),
            '/admin/shipments/{shipment}/cancel' => $shipmentAction('Cancel a shipment that is not delivered (also cancels a carrier shipment)'),
            '/admin/shipments/{shipment}/tracking' => [
                'patch' => $this->spec->adminOp('Admin: Fulfilment', 'Update carrier name, tracking number and tracking URL', 'shipping.manage', [
                    'parameters' => [$this->spec->pathParam('shipment')],
                    'requestBody' => $this->spec->jsonBody($tracking),
                    'responses' => ['200' => $shipmentOk, '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/shipments/{shipment}/carrier-shipment' => $shipmentAction('Create the shipment at a configured carrier extension and store its label (paid orders only)', [
                'requestBody' => $this->spec->jsonBody(['carrier_id' => ['type' => 'string', 'maxLength' => 64]], ['carrier_id']),
                'responses' => ['200' => $shipmentOk, '404' => $notFound, '422' => $invalid('Unknown or unconfigured carrier, order not paid or carrier refusal')],
            ]),
            '/admin/shipments/{shipment}/sync-tracking' => $shipmentAction('Fetch tracking and status from the carrier (no-op without a carrier shipment)'),
            '/admin/subscriptions/{subscription}/cancel' => $subscriptionAction('Cancel a subscription at period end (default) or immediately', [
                'requestBody' => $this->spec->jsonBody(['at_period_end' => ['type' => 'boolean', 'default' => true]]),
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
                'post' => $this->spec->adminOp('Admin: Activity', 'Create or update the plan change path for a product pair', 'plan-changes.manage', [
                    'requestBody' => $this->spec->jsonBody([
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
                'delete' => $this->spec->adminOp('Admin: Activity', 'Delete a plan change path', 'plan-changes.manage', [
                    'parameters' => [$this->spec->pathParam('planChange')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $notFound],
                ]),
            ],
            '/admin/referral-codes' => [
                'post' => $this->spec->adminOp('Admin: Activity', 'Create a referral code for a customer', 'referrals.manage', [
                    'requestBody' => $this->spec->jsonBody(array_merge([
                        'customer_id' => $int,
                        'code' => ['type' => 'string', 'pattern' => '^[A-Z0-9][A-Z0-9_-]{2,63}$', 'description' => 'Upper-cased before validation; unique.'],
                    ], $referralCodeSettings), ['customer_id', 'code']),
                    'responses' => ['201' => $inline('Referral code', $referralCode), '422' => $invalid()],
                ]),
            ],
            '/admin/referral-codes/{referralCode}' => [
                'patch' => $this->spec->adminOp('Admin: Activity', 'Change limits, expiry and reward of a referral code, or disable it', 'referrals.manage', [
                    'parameters' => [$this->spec->pathParam('referralCode')],
                    'requestBody' => $this->spec->jsonBody(array_merge($referralCodeSettings, ['is_active' => $bool])),
                    'responses' => ['200' => $inline('Referral code', $referralCode), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
            '/admin/referrals/{referral}/approve' => $referralAction('Approve a referral held for fraud review and settle its reward'),
            '/admin/referrals/{referral}/reject' => $referralAction('Reject a referral held for fraud review (status void)'),
            '/admin/customers/{customer}' => [
                'delete' => $this->spec->adminOp('Admin: Customers', 'Delete a customer and their account completely (only without orders, invoices, credit or referral records, never a staff account)', 'customers.manage', [
                    'parameters' => [$this->spec->pathParam('customer')],
                    'responses' => ['200' => $this->spec->ok(), '404' => $notFound, '422' => $invalid('Records block full deletion, or an Admin account the token owner may not remove (errors.customer); anonymize instead')],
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
                'requestBody' => $this->spec->jsonBody([
                    'type' => ['type' => 'string', 'enum' => ['credit', 'debit']],
                    'amount' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Minor units.'],
                    'reason' => ['type' => 'string', 'maxLength' => 255],
                ], ['type', 'amount', 'reason']),
            ]),
            '/admin/customers/{customer}/password-reset' => $customerAction('Email the customer a password reset link (no password is set or returned)', [
                '200' => $this->spec->ok(),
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
                'requestBody' => $this->spec->jsonBody(['verified' => $bool], ['verified']),
            ]),
            '/admin/customers/{customer}/anonymize' => $customerAction('Anonymize the customer (GDPR erasure); orders and invoices are kept', [
                '200' => $customerOk,
                '422' => $invalid('An Admin account the token owner may not remove, or the token owner\'s own account (errors.customer)'),
            ]),
            '/admin/invoices/{invoice}' => [
                'patch' => $this->spec->adminOp('Admin: Invoices', 'Edit the contact, billing, merchant and due date snapshot of an invoice', 'invoices.update', [
                    'parameters' => [$this->spec->pathParam('invoice')],
                    'requestBody' => $this->spec->jsonBody([
                        'customer_name' => ['type' => 'string', 'maxLength' => 255],
                        'customer_email' => ['type' => 'string', 'format' => 'email'],
                        'billing' => ['type' => 'object', 'properties' => array_fill_keys(UpdateInvoiceRequest::BILLING_FIELDS, ['type' => 'string', 'nullable' => true])],
                        'merchant_name' => $nullableString(255),
                        'merchant_address' => $nullableString(2000),
                        'due_at' => ['type' => 'string', 'format' => 'date', 'nullable' => true],
                    ]),
                    'responses' => ['200' => $this->spec->resource('Invoice', 'AdminInvoice'), '404' => $notFound, '422' => $invalid()],
                ]),
            ],
        ];
    }
}
