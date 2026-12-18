<?php

declare(strict_types=1);

use App\Livewire\Admin\Webhooks\Index;
use App\Models\AuditLog;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

// A Discord webhook URL is itself the credential: whoever has it can post to the channel.
const SECRET_DISCORD_URL = 'https://discord.com/api/webhooks/123456789/test-only-token-AbCd';

function webhookUrlMigration(): object
{
    return require database_path('migrations/2026_12_18_100000_encrypt_webhook_endpoint_urls.php');
}

it('stores webhook URLs encrypted and reads them back for delivery', function (): void {
    $endpoint = WebhookEndpoint::query()->create([
        'name' => 'Discord', 'destination' => 'discord', 'url' => SECRET_DISCORD_URL,
        'secret' => 's', 'events' => ['order.paid'], 'active' => true,
    ]);

    $raw = (string) DB::table('webhook_endpoints')->where('id', $endpoint->id)->value('url');
    expect($raw)->not->toContain('discord.com')
        ->and($raw)->not->toContain('test-only-token')
        ->and(Crypt::decryptString($raw))->toBe(SECRET_DISCORD_URL)
        ->and($endpoint->fresh()?->url)->toBe(SECRET_DISCORD_URL)
        ->and($endpoint->maskedUrl())->toBe('https://discord.com/…AbCd');
});

it('encrypts the plain URLs of existing webhooks once, and the down migration puts them back', function (): void {
    $now = now();
    $id = DB::table('webhook_endpoints')->insertGetId([
        'name' => 'Before the upgrade', 'destination' => 'discord', 'url' => SECRET_DISCORD_URL,
        'secret' => Crypt::encryptString('s'), 'events' => json_encode(['order.paid']), 'active' => true,
        'created_at' => $now, 'updated_at' => $now,
    ]);

    webhookUrlMigration()->up();
    $once = (string) DB::table('webhook_endpoints')->where('id', $id)->value('url');
    webhookUrlMigration()->up();

    expect($once)->not->toContain('test-only-token')
        ->and(DB::table('webhook_endpoints')->where('id', $id)->value('url'))->toBe($once)
        ->and(WebhookEndpoint::query()->findOrFail($id)->url)->toBe(SECRET_DISCORD_URL);

    webhookUrlMigration()->down();
    expect(DB::table('webhook_endpoints')->where('id', $id)->value('url'))->toBe(SECRET_DISCORD_URL);
    webhookUrlMigration()->up();
});

it('never sends the stored URL to the browser and keeps it when the edit leaves the field empty', function (): void {
    $manager = $this->createStaff([], ['webhooks.view', 'webhooks.manage']);
    $endpoint = WebhookEndpoint::query()->create([
        'name' => 'Discord', 'destination' => 'discord', 'url' => SECRET_DISCORD_URL,
        'secret' => 's', 'events' => ['order.paid'], 'active' => true,
    ]);

    Livewire::actingAs($manager)->test(Index::class)
        ->call('edit', $endpoint->id)
        ->assertSet('url', '')
        ->assertSee('https://discord.com/…AbCd')
        ->assertDontSee('test-only-token')
        ->set('name', 'Discord renamed')
        ->call('save')
        ->assertHasNoErrors();

    expect($endpoint->fresh()?->name)->toBe('Discord renamed')
        ->and($endpoint->fresh()?->url)->toBe(SECRET_DISCORD_URL);

    Livewire::actingAs($manager)->test(Index::class)
        ->call('edit', $endpoint->id)
        ->set('url', 'https://discord.com/api/webhooks/987/replaced-token')
        ->call('save')
        ->assertHasNoErrors();
    expect($endpoint->fresh()?->url)->toBe('https://discord.com/api/webhooks/987/replaced-token');

    $http = WebhookEndpoint::query()->create([
        'name' => 'HTTP', 'destination' => 'http', 'url' => 'https://hooks.example.com/agovena',
        'secret' => 's', 'events' => ['order.paid'], 'active' => true,
    ]);
    Livewire::actingAs($manager)->test(Index::class)
        ->call('edit', $http->id)
        ->set('destination', 'discord')
        ->call('save')
        ->assertHasErrors(['url']);
    expect($http->fresh()?->destination)->toBe('http');
});

it('leaves the URL out of API responses and API audit entries', function (): void {
    $staff = $this->createStaff([], ['webhooks.view', 'webhooks.manage']);
    $token = $staff->createToken('Webhooks', ['*'])->plainTextToken;

    $created = $this->asToken($token)->postJson('/api/v1/admin/webhooks', [
        'name' => 'Discord', 'destination' => 'discord', 'url' => SECRET_DISCORD_URL, 'events' => ['order.paid'],
    ])->assertCreated()
        ->assertJsonMissingPath('data.url')
        ->assertJsonPath('data.url_masked', 'https://discord.com/…AbCd')
        ->json('data');

    $this->asToken($token)->getJson('/api/v1/admin/webhooks')->assertOk()->assertJsonMissingPath('data.0.url');
    $this->asToken($token)->getJson('/api/v1/admin/webhooks/'.$created['id'])->assertOk()->assertJsonMissingPath('data.url');
    $this->asToken($token)->patchJson('/api/v1/admin/webhooks/'.$created['id'], ['name' => 'Renamed'])
        ->assertOk()->assertJsonMissingPath('data.url');

    expect(json_encode(AuditLog::query()->where('action', 'like', 'webhook.endpoint_%')->pluck('properties')))
        ->not->toContain('test-only-token');
});
