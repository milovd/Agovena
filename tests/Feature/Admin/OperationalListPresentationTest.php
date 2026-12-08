<?php

declare(strict_types=1);

use App\Agovena\Physical\Http\Livewire\Admin\MethodsIndex;
use App\Agovena\Physical\Http\Livewire\Admin\ZonesIndex;
use App\Enums\TicketStatus;
use App\Livewire\Admin\Content\PagesIndex;
use App\Livewire\Admin\Currencies\Index as CurrenciesIndex;
use App\Livewire\Admin\PlanChanges\Index as PlanChangesIndex;
use App\Livewire\Admin\Referrals\Index as ReferralsIndex;
use App\Livewire\Admin\System\FailedJobs;
use App\Livewire\Admin\Tickets\Index as TicketsIndex;
use App\Livewire\Admin\Webhooks\Index as WebhooksIndex;
use App\Models\Customer;
use App\Models\Ticket;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('operational lists share the Admin list surface and page header', function (string $component): void {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)->test($component)
        ->assertSee('ag-list-page', false)
        ->assertSee('admin-page__heading', false);
})->with([
    WebhooksIndex::class,
    ReferralsIndex::class,
    FailedJobs::class,
    CurrenciesIndex::class,
    TicketsIndex::class,
    PagesIndex::class,
    PlanChangesIndex::class,
    MethodsIndex::class,
    ZonesIndex::class,
]);

test('filtered operational lists use the shared table toolbar', function (string $component): void {
    Livewire::actingAs($this->createStaff())->test($component)
        ->assertSee('ag-toolbar ag-toolbar--filters', false);
})->with([[TicketsIndex::class], [PagesIndex::class]]);

test('shipping header actions toggle the existing create form without inventing edit', function (string $component, string $target): void {
    Livewire::actingAs($this->createStaff())->test($component)
        ->assertSee("wire:click=\"\$toggle('showForm')\"", false)
        ->assertDontSee('id="'.$target.'"', false)
        ->toggle('showForm')
        ->assertSee('id="'.$target.'"', false)
        ->assertDontSee('wire:click="edit(', false);
})->with([
    [MethodsIndex::class, 'shipping-method-form'],
    [ZonesIndex::class, 'shipping-zone-form'],
]);

test('webhook create action toggles the form and delivery actions stay permission scoped', function (): void {
    Livewire::actingAs($this->createStaff())->test(WebhooksIndex::class)
        ->assertSee('wire:click="toggleForm"', false)
        ->assertDontSee('href="#webhook-form"', false)
        ->assertDontSee('id="webhook-form"', false)
        ->call('toggleForm')
        ->assertSee('id="webhook-form"', false)
        ->assertSee('wire:submit="save"', false);

    Livewire::actingAs($this->createStaff(permissions: ['webhooks.view']))->test(WebhooksIndex::class)
        ->assertDontSee('wire:click="toggleForm"', false)
        ->assertDontSee('wire:submit="save"', false);
});

test('plan changes link to their create form only for managers, without an edit action', function (): void {
    Livewire::actingAs($this->createStaff())->test(PlanChangesIndex::class)
        ->assertSee('href="#plan-change-form"', false)
        ->assertSee('id="plan-change-form"', false)
        ->assertDontSee('wire:click="edit(', false);

    Livewire::actingAs($this->createStaff(permissions: ['plan-changes.view']))->test(PlanChangesIndex::class)
        ->assertDontSee('href="#plan-change-form"', false)
        ->assertDontSee('wire:submit="save"', false);
});

test('read only ticket list exposes a labelled detail action without create or delete', function (): void {
    $customer = Customer::factory()->create();
    $ticket = Ticket::query()->create([
        'number' => 'TKT-VIEW',
        'customer_id' => $customer->id,
        'subject' => 'View this request',
        'status' => TicketStatus::Open,
    ]);

    Livewire::actingAs($this->createStaff(permissions: ['tickets.view']))->test(TicketsIndex::class)
        ->assertSee('href="'.route('admin.tickets.show', $ticket).'"', false)
        ->assertSee('title="'.__('common.view').'"', false)
        ->assertSee('aria-label="'.__('common.view').': View this request"', false)
        ->assertDontSee('wire:click="delete', false)
        ->assertDontSee('wire:click="create', false);
});

test('empty referral sections show content-area feedback instead of a table row', function (): void {
    Livewire::actingAs($this->createStaff(permissions: ['referrals.view']))->test(ReferralsIndex::class)
        ->assertSee(__('admin.referrals.codes_empty'))
        ->assertSee(__('admin.referrals.empty'))
        ->assertSee('class="ag-empty__title"', false)
        ->assertDontSee('<td colspan=', false);
});
