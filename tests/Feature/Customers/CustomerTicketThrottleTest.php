<?php

declare(strict_types=1);

use App\Agovena\Support\CreateTicket;
use App\Livewire\Customer\Account\TicketCreate;
use App\Livewire\Customer\Account\TicketShow;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

test('a customer can open five tickets in ten minutes and the sixth is refused', function () {
    $customer = Customer::factory()->create();

    foreach (range(1, 5) as $attempt) {
        Livewire::actingAs($customer->user)
            ->test(TicketCreate::class)
            ->set('subject', 'Question '.$attempt)
            ->set('body', 'Please help.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();
    }

    Livewire::actingAs($customer->user)
        ->test(TicketCreate::class)
        ->set('subject', 'Question 6')
        ->set('body', 'Please help.')
        ->call('save')
        ->assertHasErrors('body')
        ->assertNoRedirect()
        ->assertSee('Too many attempts.');

    expect(Ticket::query()->where('customer_id', $customer->id)->count())->toBe(5);
});

test('the ticket limit of one customer does not affect another customer', function () {
    $first = Customer::factory()->create();
    $second = Customer::factory()->create();

    foreach (range(1, 5) as $attempt) {
        Livewire::actingAs($first->user)->test(TicketCreate::class)
            ->set('subject', 'Question '.$attempt)->set('body', 'Please help.')->call('save');
    }

    Livewire::actingAs($second->user)->test(TicketCreate::class)
        ->set('subject', 'Question')->set('body', 'Please help.')->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();
});

test('a customer can send ten ticket replies in ten minutes and the eleventh is refused', function () {
    $customer = Customer::factory()->create();
    $ticket = app(CreateTicket::class)->handle($customer, 'Need help', 'First message.');
    $component = Livewire::actingAs($customer->user)->test(TicketShow::class, ['ticket' => $ticket]);

    foreach (range(1, 10) as $attempt) {
        $component->set('reply', 'Reply '.$attempt)->call('sendReply')->assertHasNoErrors();
    }

    $component->set('reply', 'Reply 11')
        ->call('sendReply')
        ->assertHasErrors('reply')
        ->assertSee('Too many attempts.');

    expect(TicketMessage::query()->where('body', 'Reply 11')->exists())->toBeFalse();
});
