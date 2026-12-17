<?php

declare(strict_types=1);

use App\Livewire\Admin\Webhooks\Index as WebhooksIndex;
use App\Models\WebhookEndpoint;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FormToggleHtml;

uses(CreatesStaff::class);

test('the webhook form stays closed until the header button opens it and has a single cancel', function (): void {
    $manager = $this->createStaff();

    $component = Livewire::actingAs($manager)->test(WebhooksIndex::class);
    $closed = $component->html();
    expect(FormToggleHtml::header($closed))->toContain('wire:click="toggleForm"')->toContain('aria-expanded="false"')
        ->not->toContain('href="#webhook-form"')
        ->and($closed)->not->toContain('id="webhook-form"');

    $open = $component->call('toggleForm')->assertSet('showForm', true)->html();
    expect($open)->toContain('id="webhook-form"')
        ->and(FormToggleHtml::header($open))->toContain('aria-expanded="true"')->not->toContain(__('common.cancel'))
        ->and(substr_count($open, 'wire:click="cancelEdit"'))->toBe(1)
        ->and(FormToggleHtml::footer($open))->toContain('wire:click="cancelEdit"');

    $component->call('toggleForm')->assertSet('showForm', false);
});

test('editing an endpoint opens the webhook form and cancel or toggle close it', function (): void {
    $manager = $this->createStaff();
    $endpoint = WebhookEndpoint::query()->create(['name' => 'Edit me', 'url' => 'https://example.com/hook', 'secret' => 'test-only-placeholder', 'events' => ['order.created'], 'active' => true]);

    Livewire::actingAs($manager)->test(WebhooksIndex::class)
        ->call('edit', $endpoint->id)
        ->assertSet('showForm', true)
        ->call('cancelEdit')
        ->assertSet('showForm', false)
        ->call('edit', $endpoint->id)
        ->call('toggleForm')
        ->assertSet('showForm', false)
        ->assertSet('editingId', null);
});

test('a saved webhook closes the form again', function (): void {
    $manager = $this->createStaff();

    Livewire::actingAs($manager)->test(WebhooksIndex::class)
        ->call('toggleForm')
        ->set('name', 'Saved')
        ->set('url', 'https://example.com/saved')
        ->set('secret', 'test-only-placeholder')
        ->set('events', ['order.created'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false);
});

test('view-only webhook staff get neither the toggle nor a forged toggle action', function (): void {
    $viewer = $this->createStaff(permissions: ['webhooks.view']);

    $component = Livewire::actingAs($viewer)->test(WebhooksIndex::class);
    expect($component->html())->not->toContain('wire:click="toggleForm"')->not->toContain('id="webhook-form"');
    $component->call('toggleForm')->assertForbidden();
});

test('both webhook lists are list sections with a toolbar and no card in a card', function (): void {
    $manager = $this->createStaff();
    $endpoint = WebhookEndpoint::query()->create(['name' => 'Listed', 'url' => 'https://example.com/listed', 'secret' => 'test-only-placeholder', 'events' => ['order.created'], 'active' => true]);
    $endpoint->deliveries()->create(['delivery_id' => 'delivery-list', 'event_type' => 'order.created', 'payload' => ['type' => 'order.created'], 'status' => 'failed', 'attempt_count' => 1]);

    $html = Livewire::actingAs($manager)->test(WebhooksIndex::class)->html();

    expect(substr_count($html, '<section class="ag-list-section"'))->toBe(2)
        ->and(substr_count($html, 'ag-table--mobile-cards'))->toBeGreaterThanOrEqual(2)
        ->and($html)->toMatch('/ag-list-section__header[^>]*>\s*<span[^>]*class="ag-icon-tile"/')
        ->and($html)->not->toContain('class="ag-card');
});

test('empty webhook lists use the page level empty box with a title and text', function (string $locale): void {
    app()->setLocale($locale);
    $manager = $this->createStaff();

    $html = Livewire::actingAs($manager)->test(WebhooksIndex::class)->html();

    expect($html)->not->toContain('ag-empty--soft')
        ->and(substr_count($html, 'class="ag-empty"'))->toBe(2)
        ->and($html)->toContain(__('admin.webhooks.empty'))
        ->toContain(__('admin.webhooks.no_deliveries'))
        ->toContain(__('admin.webhooks.empty_text'))
        ->toContain(__('admin.webhooks.no_deliveries_text'));
})->with(['en', 'nl']);

test('webhook event choices are grouped like the role permissions', function (): void {
    $manager = $this->createStaff();

    $html = Livewire::actingAs($manager)->test(WebhooksIndex::class)->call('toggleForm')->html();

    expect($html)->toContain('class="ag-fieldset ag-role-group"')
        ->toContain('data-webhook-group="orders"')
        ->toContain('data-webhook-group="support"')
        ->toContain('x-data="agPermissionGroup"')
        ->toContain('class="ag-role-permissions"')
        ->toContain(__('admin.webhooks.catalog.order_paid'));
});

test('an unsafe endpoint keeps the form open with its error', function (): void {
    $manager = $this->createStaff();

    Livewire::actingAs($manager)->test(WebhooksIndex::class)
        ->call('toggleForm')
        ->set('name', 'Unsafe')
        ->set('url', 'https://127.0.0.1/hook')
        ->set('secret', 'test-only-placeholder')
        ->set('events', ['order.created'])
        ->call('save')
        ->assertHasErrors(['url'])
        ->assertSet('showForm', true)
        ->assertSee(__('admin.webhooks.validation_url'));

    expect(WebhookEndpoint::query()->count())->toBe(0);
});
