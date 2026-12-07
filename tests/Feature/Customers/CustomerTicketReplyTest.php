<?php

declare(strict_types=1);

use App\Agovena\Support\CreateTicket;
use App\Enums\TicketStatus;
use App\Livewire\Customer\Account\TicketShow;
use App\Models\Customer;
use App\Models\TicketMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

test('customer ticket page submits the reply form to an action that is not a property', function () {
    $customer = Customer::factory()->create();
    $ticket = app(CreateTicket::class)->handle($customer, 'Need help', 'First message.');

    $html = Livewire::actingAs($customer->user)
        ->test(TicketShow::class, ['ticket' => $ticket])
        ->html();

    preg_match('/wire:submit="([^"]+)"/', $html, $submit);
    $action = $submit[1] ?? '';

    expect($action)->not->toBe('')
        ->and(method_exists(TicketShow::class, $action))->toBeTrue()
        ->and(property_exists(TicketShow::class, $action))->toBeFalse();
});

test('customer replies to a ticket with an attachment', function () {
    $customer = Customer::factory()->create();
    $ticket = app(CreateTicket::class)->handle($customer, 'Need help', 'First message.');

    Livewire::actingAs($customer->user)
        ->test(TicketShow::class, ['ticket' => $ticket])
        ->set('reply', 'Here is a screenshot.')
        ->set('attachments', [UploadedFile::fake()->image('shot.png', 40, 40)])
        ->call('sendReply')
        ->assertHasNoErrors()
        ->assertSet('reply', '')
        ->assertSet('attachments', [])
        ->assertSee('Here is a screenshot.')
        ->assertSee('shot.png');

    $message = TicketMessage::query()->where('body', 'Here is a screenshot.')->firstOrFail();
    expect($message->attachments)->toHaveCount(1);
});

test('customer cannot send an empty reply', function () {
    $customer = Customer::factory()->create();
    $ticket = app(CreateTicket::class)->handle($customer, 'Need help', 'First message.');

    Livewire::actingAs($customer->user)
        ->test(TicketShow::class, ['ticket' => $ticket])
        ->set('reply', '')
        ->call('sendReply')
        ->assertHasErrors(['reply' => 'required']);

    expect(TicketMessage::query()->where('ticket_id', $ticket->id)->count())->toBe(1);
});

test('customer cannot reply on a closed ticket', function () {
    $customer = Customer::factory()->create();
    $ticket = app(CreateTicket::class)->handle($customer, 'Need help', 'First message.');
    $ticket->forceFill(['status' => TicketStatus::Closed])->save();

    Livewire::actingAs($customer->user)
        ->test(TicketShow::class, ['ticket' => $ticket])
        ->set('reply', 'Too late.')
        ->call('sendReply')
        ->assertStatus(422);
});
