<?php

declare(strict_types=1);

use App\Agovena\Webhooks\CoreWebhookEvents;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Agovena\Webhooks\WebhookEventDefinition;
use App\Agovena\Webhooks\WebhookEventPublisher;
use App\Agovena\Webhooks\WebhookField;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Queue;

/*
 * Data-minimal webhooks: a payload carries only what its event declares. Never full invoices,
 * secrets, passwords, payment details or tokens; names and email addresses only for webhooks
 * that opt in to customer details.
 */

const FORBIDDEN_PAYLOAD_EXTRAS = [
    'password' => 'hunter2-password',
    'password_hash' => '$2y$12$abcdefghijklmnopqrstuv',
    'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    'api_token' => 'agv_live_token_value',
    'access_token' => 'oauth-access-token-value',
    'secret' => 'endpoint-signing-secret',
    'card_number' => '4111111111111111',
    'cvc' => '123',
    'iban' => 'NL91ABNA0417164300',
    'license_key' => 'XXXX-YYYY-ZZZZ-SECRET',
    'billing_line1' => 'Secret Street 1',
    'billing_phone' => '+32 470 00 00 00',
    'items' => [['label' => 'Full invoice line', 'unit_amount' => 999]],
    'message_body' => 'The full ticket message text',
];

function personalValues(): array
{
    return ['customer_name' => 'Private Person', 'customer_email' => 'private@example.com', 'subject' => 'Private subject text'];
}

function fullSample(WebhookEventDefinition $definition): array
{
    $data = [];
    foreach ($definition->fields as $field) {
        $data[$field->name] = match ($field->type) {
            'integer', 'money' => 5,
            'currency' => 'EUR',
            'boolean' => false,
            'datetime' => '2026-12-17T10:00:00+00:00',
            'date' => '2026-12-31',
            'email' => 'private@example.com',
            'enum' => 'open',
            default => 'value',
        };
    }

    return [...$data, ...personalValues(), ...FORBIDDEN_PAYLOAD_EXTRAS];
}

beforeEach(fn () => Queue::fake());

it('sends only declared fields and never secrets, payment data or full documents', function (bool $personal): void {
    $endpoint = WebhookEndpoint::query()->create([
        'name' => 'Everything', 'url' => 'https://example.com/hook', 'secret' => 's',
        'events' => ['*'], 'include_personal_data' => $personal, 'active' => true,
    ]);
    $catalog = app(WebhookEventCatalog::class);

    foreach ($catalog->definitions() as $definition) {
        app(WebhookEventPublisher::class)->publish($definition->name, fullSample($definition));
    }
    app(WebhookEventPublisher::class)->sendTest($endpoint);

    $deliveries = WebhookDelivery::query()->get();
    expect($deliveries)->toHaveCount(count($catalog->all()) + 1);

    foreach ($deliveries as $delivery) {
        $definition = $catalog->find($delivery->event_type);
        $declared = array_map(static fn (WebhookField $field): string => $field->name, array_filter(
            $definition->fields,
            static fn (WebhookField $field): bool => $personal || ! $field->personal,
        ));

        expect(array_keys($delivery->payload['data']))->toBe(array_values($declared), $delivery->event_type)
            ->and(array_keys($delivery->payload))->toBe(['id', 'type', 'version', 'created_at', 'data', 'links']);

        $encoded = json_encode($delivery->payload);
        foreach (FORBIDDEN_PAYLOAD_EXTRAS as $key => $value) {
            expect($delivery->payload['data'])->not->toHaveKey($key);
            foreach ((array) $value as $part) {
                if (is_string($part)) {
                    expect($encoded)->not->toContain($part, $delivery->event_type.' leaks '.$key);
                }
            }
        }
        foreach ($delivery->payload['data'] as $value) {
            expect(is_scalar($value) || $value === null)->toBeTrue($delivery->event_type.' sends a nested value');
        }
        if (! $personal) {
            foreach (personalValues() as $value) {
                expect($encoded)->not->toContain($value, $delivery->event_type.' leaks personal data');
            }
        }
    }
})->with(['without customer details' => false, 'with customer details' => true]);

it('declares no field that looks like a secret, and personal fields are marked personal', function (): void {
    foreach (app(WebhookEventCatalog::class)->definitions(includeUnsubscribable: true) as $definition) {
        foreach ($definition->fields as $field) {
            expect(WebhookField::isForbiddenName($field->name))->toBeFalse($definition->name.'.'.$field->name);
            if (in_array($field->name, ['customer_name', 'customer_email', 'subject'], true) || $field->type === 'email') {
                expect($field->personal)->toBeTrue($definition->name.'.'.$field->name.' must be personal');
            }
        }
    }
});

it('redacts a declared text field that carries a credential', function (): void {
    WebhookEndpoint::query()->create([
        'name' => 'Support', 'url' => 'https://example.com/hook', 'secret' => 's',
        'events' => ['ticket.created'], 'include_personal_data' => true, 'active' => true,
    ]);

    app(WebhookEventPublisher::class)->publish('ticket.created', [
        'ticket_id' => 1, 'ticket_number' => 'TKT-1', 'status' => 'open', 'priority' => 'normal', 'customer_id' => 2,
        'subject' => 'my login is password=hunter2 please help',
    ]);

    expect(WebhookDelivery::query()->sole()->payload['data']['subject'])->toBe('[REDACTED]');
});

it('keeps the test message free of store data', function (): void {
    $endpoint = WebhookEndpoint::query()->create([
        'name' => 'Ops', 'url' => 'https://example.com/hook', 'secret' => 's', 'events' => ['order.paid'], 'active' => false,
    ]);

    $delivery = app(WebhookEventPublisher::class)->sendTest($endpoint);

    expect($delivery->event_type)->toBe(CoreWebhookEvents::TEST_EVENT)
        ->and(array_keys($delivery->payload['data']))->toBe(['message', 'webhook_name']);
});
