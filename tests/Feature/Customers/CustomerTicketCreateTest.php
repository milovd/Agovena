<?php

declare(strict_types=1);

use App\Livewire\Customer\Account\TicketCreate;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessageAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

test('customer creates a ticket with an attachment', function () {
    $customer = Customer::factory()->create();

    Livewire::actingAs($customer->user)
        ->test(TicketCreate::class)
        ->set('subject', 'Printer on fire')
        ->set('body', 'It is smoking.')
        ->set('attachments', [UploadedFile::fake()->image('smoke.png', 40, 40)])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Ticket::query()->where('customer_id', $customer->id)->count())->toBe(1)
        ->and(TicketMessageAttachment::query()->count())->toBe(1);
});

test('submitting the same ticket form twice creates one ticket and keeps the attachment', function () {
    $customer = Customer::factory()->create();

    $component = Livewire::actingAs($customer->user)
        ->test(TicketCreate::class)
        ->set('subject', 'Printer on fire')
        ->set('body', 'It is smoking.')
        ->set('attachments', [UploadedFile::fake()->image('smoke.png', 40, 40)])
        ->call('save')
        ->assertRedirect();

    $first = Ticket::query()->where('customer_id', $customer->id)->firstOrFail();

    $component->call('save')->assertRedirect(route('customer.tickets.show', $first));

    expect(Ticket::query()->where('customer_id', $customer->id)->count())->toBe(1)
        ->and($first->messages()->first()->attachments()->count())->toBe(1);
});

test('a fresh ticket form can create another ticket with the same text', function () {
    $customer = Customer::factory()->create();

    foreach ([1, 2] as $attempt) {
        Livewire::actingAs($customer->user)
            ->test(TicketCreate::class)
            ->set('subject', 'Same question')
            ->set('body', 'Asked again on purpose.')
            ->call('save')
            ->assertRedirect();
    }

    expect(Ticket::query()->where('customer_id', $customer->id)->count())->toBe(2);
});

test('a failed validation does not use up the form token', function () {
    $customer = Customer::factory()->create();

    Livewire::actingAs($customer->user)
        ->test(TicketCreate::class)
        ->set('subject', '')
        ->set('body', 'No subject yet.')
        ->call('save')
        ->assertHasErrors(['subject' => 'required'])
        ->set('subject', 'Now with subject')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Ticket::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

test('the form token cannot be chosen by the browser', function () {
    $customer = Customer::factory()->create();

    Livewire::actingAs($customer->user)
        ->test(TicketCreate::class)
        ->set('submissionToken', 'forged');
})->throws(CannotUpdateLockedPropertyException::class);
