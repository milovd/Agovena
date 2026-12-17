<?php

declare(strict_types=1);

use Agovena\Extensions\Stripe\SdkStripeApi;
use Agovena\Extensions\Stripe\StripeProviderException;
use App\Agovena\Extensions\ExtensionManager;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Tests\Support\RecordingStripeHttpClient;

/*
 * The Stripe Extension's SDK adapter against the stripe-php version Core installs, with a
 * recording transport instead of the network. FakeStripeApi in the other Stripe tests never
 * reaches the SDK, so a stripe-php update is only proven here.
 */

beforeEach(function () {
    app(ExtensionManager::class)->discover();
    skipWhenExtensionOlderThan('stripe', '1.0.3', 'the pinned Stripe API version');
    $this->stripeHttp = new RecordingStripeHttpClient;
    ApiRequestor::setHttpClient($this->stripeHttp);
});

afterEach(function () {
    ApiRequestor::setHttpClient(null);
});

function stripeSdk(): SdkStripeApi
{
    return new SdkStripeApi('sk_test_adapter0000000000000000');
}

test('the adapter creates a Checkout Session on its own pinned API version with the idempotency key', function () {
    $this->stripeHttp->queue(200, [
        'id' => 'cs_test_a1', 'object' => 'checkout.session', 'mode' => 'payment', 'status' => 'open',
        'url' => 'https://checkout.stripe.com/c/pay/cs_test_a1', 'payment_intent' => null,
        'metadata' => ['order_id' => '1001'],
    ]);

    $session = stripeSdk()->createCheckoutSession([
        'mode' => 'payment',
        'payment_method_types' => ['card', 'ideal'],
        'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'eur', 'unit_amount' => 2500, 'product_data' => ['name' => 'Order 1001']]]],
        'metadata' => ['order_id' => '1001'],
    ], 'agovena-attempt-7');

    expect($session)->toMatchArray([
        'id' => 'cs_test_a1',
        'url' => 'https://checkout.stripe.com/c/pay/cs_test_a1',
        'metadata' => ['order_id' => '1001'],
    ]);

    $request = $this->stripeHttp->requests[0];
    expect($request['method'])->toBe('post')
        ->and($request['url'])->toEndWith('/v1/checkout/sessions')
        ->and($request['headers']['stripe-version'])->toBe(SdkStripeApi::API_VERSION)
        ->and(SdkStripeApi::API_VERSION)->toBe('2025-03-31.basil')
        ->and($request['headers']['idempotency-key'])->toBe('agovena-attempt-7')
        ->and($request['params']['payment_method_types'])->toBe(['card', 'ideal'])
        ->and($request['params']['line_items'][0]['price_data']['unit_amount'])->toBe(2500);
});

test('the adapter reads lists, expanded objects and refunds from the SDK as plain arrays', function () {
    $this->stripeHttp
        ->queue(200, ['object' => 'list', 'has_more' => false, 'url' => '/v1/payment_method_configurations', 'data' => [
            ['id' => 'pmc_1', 'object' => 'payment_method_configuration', 'active' => true, 'card' => ['available' => true, 'display_preference' => ['value' => 'on']]],
        ]])
        ->queue(200, [
            'id' => 'cs_test_a1', 'object' => 'checkout.session', 'status' => 'complete', 'payment_status' => 'paid',
            'payment_intent' => ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded', 'amount' => 2500, 'currency' => 'eur'],
        ])
        ->queue(200, ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'amount' => 500, 'payment_intent' => 'pi_1'])
        ->queue(200, ['object' => 'balance', 'livemode' => false, 'available' => [['amount' => 0, 'currency' => 'eur']]]);

    $api = stripeSdk();

    $configurations = $api->listPaymentMethodConfigurations();
    $session = $api->retrieveCheckoutSession('cs_test_a1');
    $refund = $api->refundPaymentIntent('pi_1', ['amount' => 500], 'agovena-refund-3');
    $balance = $api->retrieveBalance();

    expect($configurations)->toHaveCount(1)
        ->and($configurations[0]['id'])->toBe('pmc_1')
        ->and($configurations[0]['card']['available'])->toBeTrue()
        ->and($session['payment_intent'])->toBeArray()
        ->and($session['payment_intent']['status'])->toBe('succeeded')
        ->and($refund)->toMatchArray(['id' => 're_1', 'status' => 'succeeded'])
        ->and($balance['livemode'])->toBeFalse();

    [$list, $retrieve, $refundRequest] = $this->stripeHttp->requests;
    expect($list['method'])->toBe('get')
        ->and($retrieve['url'])->toEndWith('/v1/checkout/sessions/cs_test_a1')
        ->and($retrieve['params']['expand'])->toBe(['payment_intent'])
        ->and($refundRequest['params'])->toMatchArray(['amount' => 500, 'payment_intent' => 'pi_1'])
        ->and($refundRequest['headers']['idempotency-key'])->toBe('agovena-refund-3');

    foreach ($this->stripeHttp->requests as $request) {
        expect($request['headers']['stripe-version'])->toBe('2025-03-31.basil');
    }
});

test('provider errors fail safely and a lost connection on a write keeps the outcome unknown', function () {
    $this->stripeHttp
        ->queue(401, ['error' => ['type' => 'invalid_request_error', 'message' => 'Invalid API Key provided']])
        ->queueFailure(ApiConnectionException::factory('Could not connect to Stripe'))
        ->queueFailure(ApiConnectionException::factory('Could not connect to Stripe'));

    $api = stripeSdk();
    $outcome = static function (callable $call): ?bool {
        try {
            $call();
        } catch (StripeProviderException $exception) {
            return $exception->unknownOutcome;
        }

        return null;
    };

    expect($outcome(fn () => $api->createPaymentIntent(['amount' => 2500, 'currency' => 'eur'])))->toBeFalse()
        ->and($outcome(fn () => $api->createPaymentIntent(['amount' => 2500, 'currency' => 'eur'])))->toBeTrue()
        ->and($outcome(fn () => $api->retrievePaymentIntent('pi_1')))->toBeFalse();
});

test('webhook payloads are verified with the SDK and tampered ones are refused', function () {
    $secret = 'whsec_adapter_test_secret';
    $payload = (string) json_encode([
        'id' => 'evt_1', 'object' => 'event', 'type' => 'checkout.session.completed', 'api_version' => '2025-03-31.basil',
        'created' => time(), 'livemode' => false,
        'data' => ['object' => ['id' => 'cs_test_a1', 'object' => 'checkout.session', 'metadata' => ['order_id' => '1001']]],
    ]);
    $timestamp = time();
    $header = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

    $event = stripeSdk()->constructEvent($payload, $header, $secret);

    expect($event['id'])->toBe('evt_1')
        ->and($event['type'])->toBe('checkout.session.completed')
        ->and($event['data']['object']['metadata']['order_id'])->toBe('1001');

    expect(fn () => stripeSdk()->constructEvent(str_replace('1001', '9999', $payload), $header, $secret))
        ->toThrow(StripeProviderException::class);
    expect($this->stripeHttp->requests)->toBe([]);
});
