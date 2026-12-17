<?php

declare(strict_types=1);

use Agovena\Extensions\Mollie\MollieProviderException;
use Agovena\Extensions\Mollie\SdkMollieApi;
use App\Agovena\Extensions\ExtensionManager;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/*
 * The Mollie Extension's SDK adapter against the mollie/mollie-api-php version Core installs,
 * with a mocked Guzzle transport instead of the network. FakeMollieApi in the other Mollie tests
 * never reaches the SDK, so an SDK update is only proven here.
 */

beforeEach(function () {
    app(ExtensionManager::class)->discover();
    skipWhenExtensionOlderThan('mollie', '1.0.4', 'the Mollie SDK 3 and 4 adapter');
    $this->mollieHistory = [];
});

/**
 * @param  list<array<string, mixed>|array{status: int, body: array<string, mixed>}>  $responses
 */
function mollieSdk(array $responses, array &$history): SdkMollieApi
{
    $queue = array_map(static function (array $response): Response {
        $status = isset($response['status'], $response['body']) ? (int) $response['status'] : 200;
        $body = isset($response['status'], $response['body']) ? $response['body'] : $response;

        return new Response($status, ['Content-Type' => 'application/hal+json'], (string) json_encode($body));
    }, $responses);
    $stack = HandlerStack::create(new MockHandler($queue));
    $stack->push(Middleware::history($history));

    return new SdkMollieApi('test_abcdefghijklmnopqrstuvwxyz123456', new Client(['handler' => $stack]));
}

/** @return array<string, mixed> */
function molliePaymentResponse(array $overrides = []): array
{
    return array_replace([
        'resource' => 'payment',
        'id' => 'tr_7UhSN1zuXS',
        'mode' => 'test',
        'createdAt' => '2026-12-17T10:00:00+00:00',
        'amount' => ['value' => '25.00', 'currency' => 'EUR'],
        'description' => 'Order 1001',
        'method' => null,
        'metadata' => ['order_id' => '1001', 'attempt_id' => '7'],
        'status' => 'open',
        'isCancelable' => false,
        'expiresAt' => '2026-12-17T10:15:00+00:00',
        'profileId' => 'pfl_QkEhN94Ba',
        'sequenceType' => 'oneoff',
        'redirectUrl' => 'https://shop.example.test/payments/return',
        'webhookUrl' => 'https://shop.example.test/webhooks/payments/mollie',
        '_links' => [
            'self' => ['href' => 'https://api.mollie.com/v2/payments/tr_7UhSN1zuXS', 'type' => 'application/hal+json'],
            'checkout' => ['href' => 'https://www.mollie.com/checkout/select-method/7UhSN1zuXS', 'type' => 'text/html'],
        ],
    ], $overrides);
}

/** @param  array<int, array{request: RequestInterface}>  $history */
function mollieRequest(array $history, int $index): RequestInterface
{
    return $history[$index]['request'];
}

test('the adapter creates a payment with the idempotency key and maps statuses and types to strings', function () {
    $api = mollieSdk([molliePaymentResponse()], $this->mollieHistory);

    $payment = $api->createPayment([
        'amount' => ['currency' => 'EUR', 'value' => '25.00'],
        'description' => 'Order 1001',
        'redirectUrl' => 'https://shop.example.test/payments/return',
        'webhookUrl' => 'https://shop.example.test/webhooks/payments/mollie',
        'metadata' => ['order_id' => '1001', 'attempt_id' => '7'],
    ], 'agovena-attempt-7');

    expect($payment)->toBe([
        'id' => 'tr_7UhSN1zuXS',
        'status' => 'open',
        'mode' => 'test',
        'checkout_url' => 'https://www.mollie.com/checkout/select-method/7UhSN1zuXS',
        'is_cancelable' => false,
        'sequence_type' => 'oneoff',
        'customer_id' => null,
        'mandate_id' => null,
        'amount' => ['value' => '25.00', 'currency' => 'EUR'],
        'amount_refunded' => null,
        'metadata' => ['order_id' => '1001', 'attempt_id' => '7'],
    ]);

    $request = mollieRequest($this->mollieHistory, 0);
    $body = json_decode((string) $request->getBody(), true);
    expect($request->getMethod())->toBe('POST')
        ->and((string) $request->getUri())->toBe('https://api.mollie.com/v2/payments')
        ->and($request->getHeaderLine('Idempotency-Key'))->toBe('agovena-attempt-7')
        ->and($request->getHeaderLine('Authorization'))->toStartWith('Bearer test_')
        ->and($body['amount'])->toBe(['currency' => 'EUR', 'value' => '25.00'])
        ->and($body['metadata'])->toBe(['order_id' => '1001', 'attempt_id' => '7']);
});

test('a paid recurring payment keeps its customer, mandate and refunded amount', function () {
    $api = mollieSdk([molliePaymentResponse([
        'status' => 'paid',
        'paidAt' => '2026-12-17T10:02:00+00:00',
        'sequenceType' => 'first',
        'customerId' => 'cst_8wmqcHMN4U',
        'mandateId' => 'mdt_h3gAaD5zP',
        'amountRefunded' => ['value' => '5.00', 'currency' => 'EUR'],
        'amountRemaining' => ['value' => '20.00', 'currency' => 'EUR'],
        'isCancelable' => false,
        '_links' => ['self' => ['href' => 'https://api.mollie.com/v2/payments/tr_7UhSN1zuXS', 'type' => 'application/hal+json']],
    ])], $this->mollieHistory);

    $payment = $api->getPayment('tr_7UhSN1zuXS');

    expect($payment)->toMatchArray([
        'status' => 'paid',
        'sequence_type' => 'first',
        'customer_id' => 'cst_8wmqcHMN4U',
        'mandate_id' => 'mdt_h3gAaD5zP',
        'checkout_url' => null,
        'amount_refunded' => ['value' => '5.00', 'currency' => 'EUR'],
    ])->and(mollieRequest($this->mollieHistory, 0)->getMethod())->toBe('GET');
});

test('fields a response leaves out and statuses the SDK does not know yet do not break the mapping', function () {
    $response = molliePaymentResponse(['status' => 'a-future-status']);
    unset($response['isCancelable'], $response['sequenceType'], $response['metadata'], $response['_links']['checkout']);

    $payment = mollieSdk([$response], $this->mollieHistory)->getPayment('tr_7UhSN1zuXS');

    expect($payment)->toMatchArray([
        'status' => 'a-future-status',
        'is_cancelable' => false,
        'sequence_type' => '',
        'checkout_url' => null,
        'metadata' => [],
    ]);
});

test('cancel, refund, enabled methods and customers go through the SDK', function () {
    $api = mollieSdk([
        molliePaymentResponse(['status' => 'canceled', 'canceledAt' => '2026-12-17T10:05:00+00:00']),
        ['resource' => 'refund', 'id' => 're_4qqhO89gsT', 'mode' => 'test', 'amount' => ['currency' => 'EUR', 'value' => '5.00'],
            'status' => 'pending', 'createdAt' => '2026-12-17T10:06:00+00:00', 'description' => 'Order 1001', 'paymentId' => 'tr_7UhSN1zuXS',
            '_links' => ['self' => ['href' => 'https://api.mollie.com/v2/payments/tr_7UhSN1zuXS/refunds/re_4qqhO89gsT', 'type' => 'application/hal+json']]],
        ['count' => 2, '_embedded' => ['methods' => [
            ['resource' => 'method', 'id' => 'ideal', 'description' => 'iDEAL', 'status' => 'activated',
                'minimumAmount' => ['value' => '0.01', 'currency' => 'EUR'], 'maximumAmount' => ['value' => '50000.00', 'currency' => 'EUR'],
                'image' => ['size1x' => 'https://www.mollie.com/external/icons/payment-methods/ideal.png', 'size2x' => 'https://www.mollie.com/external/icons/payment-methods/ideal%402x.png', 'svg' => 'https://www.mollie.com/external/icons/payment-methods/ideal.svg'],
                '_links' => ['self' => ['href' => 'https://api.mollie.com/v2/methods/ideal', 'type' => 'application/hal+json']]],
            ['resource' => 'method', 'id' => 'creditcard', 'description' => 'Card', 'status' => 'activated',
                'minimumAmount' => ['value' => '0.01', 'currency' => 'EUR'], 'maximumAmount' => ['value' => '10000.00', 'currency' => 'EUR'],
                'image' => ['size1x' => 'https://cdn.example.test/card.png', 'size2x' => 'https://cdn.example.test/card@2x.png', 'svg' => 'https://cdn.example.test/card.svg'],
                '_links' => ['self' => ['href' => 'https://api.mollie.com/v2/methods/creditcard', 'type' => 'application/hal+json']]],
        ]], '_links' => ['self' => ['href' => 'https://api.mollie.com/v2/methods', 'type' => 'application/hal+json']]],
        ['resource' => 'customer', 'id' => 'cst_8wmqcHMN4U', 'mode' => 'test', 'name' => 'Mollie Buyer', 'email' => 'mollie-buyer@example.test',
            'locale' => null, 'metadata' => null, 'createdAt' => '2026-12-17T10:07:00+00:00',
            '_links' => ['self' => ['href' => 'https://api.mollie.com/v2/customers/cst_8wmqcHMN4U', 'type' => 'application/hal+json']]],
    ], $this->mollieHistory);

    $canceled = $api->cancelPayment('tr_7UhSN1zuXS');
    $refund = $api->refundPayment('tr_7UhSN1zuXS', ['amount' => ['currency' => 'EUR', 'value' => '5.00']], 'agovena-refund-3');
    $methods = $api->listEnabledMethods();
    $customer = $api->createCustomer(['name' => 'Mollie Buyer', 'email' => 'mollie-buyer@example.test']);

    expect($canceled['status'])->toBe('canceled')
        ->and($refund)->toBe(['id' => 're_4qqhO89gsT', 'status' => 'pending', 'payment_id' => 'tr_7UhSN1zuXS'])
        ->and($methods)->toBe([
            ['id' => 'ideal', 'description' => 'iDEAL', 'icon' => 'https://www.mollie.com/external/icons/payment-methods/ideal.svg'],
            ['id' => 'creditcard', 'description' => 'Card', 'icon' => null],
        ])
        ->and($customer)->toBe(['id' => 'cst_8wmqcHMN4U', 'name' => 'Mollie Buyer', 'email' => 'mollie-buyer@example.test']);

    expect(mollieRequest($this->mollieHistory, 0)->getMethod())->toBe('DELETE')
        ->and((string) mollieRequest($this->mollieHistory, 1)->getUri())->toBe('https://api.mollie.com/v2/payments/tr_7UhSN1zuXS/refunds')
        ->and(mollieRequest($this->mollieHistory, 1)->getHeaderLine('Idempotency-Key'))->toBe('agovena-refund-3')
        ->and(mollieRequest($this->mollieHistory, 2)->getUri()->getPath())->toBe('/v2/methods')
        ->and(mollieRequest($this->mollieHistory, 3)->getMethod())->toBe('POST');
});

test('provider errors become a failed attempt with a translated message', function (int $status, string $title) {
    $api = mollieSdk([
        ['status' => $status, 'body' => ['status' => $status, 'title' => $title, 'detail' => 'Rejected by the test transport',
            '_links' => ['documentation' => ['href' => 'https://docs.mollie.com/overview/handling-errors', 'type' => 'text/html']]]],
    ], $this->mollieHistory);

    try {
        $api->createPayment(['amount' => ['currency' => 'EUR', 'value' => '25.00'], 'description' => 'Order 1001']);
        $this->fail('The adapter accepted an error response.');
    } catch (MollieProviderException $exception) {
        expect($exception->unknownOutcome)->toBeFalse()
            ->and($exception->getMessage())->toBe(__('mollie::messages.errors.create_failed'))
            ->and($exception->getMessage())->not->toContain('test_abcdefghijklmnopqrstuvwxyz123456');
    }
})->with([
    'invalid key' => [401, 'Unauthorized Request'],
    'invalid payload' => [422, 'Unprocessable Entity'],
]);
