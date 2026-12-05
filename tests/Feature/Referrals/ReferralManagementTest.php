<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\Referrals\Index as AdminReferrals;
use App\Livewire\Admin\Settings\Hub;
use App\Livewire\Customer\Referrals\Index as CustomerReferrals;
use App\Models\Customer;
use App\Models\ReferralCode;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

it('lets a customer create and view a referral code', function (): void {
    $customer = Customer::factory()->create();

    Livewire::actingAs($customer->user)
        ->test(CustomerReferrals::class)
        ->set('newCode', 'MILO-REF')
        ->call('createCode')
        ->assertHasNoErrors();

    expect(ReferralCode::query()->where('customer_id', $customer->id)->value('code'))->toBe('MILO-REF');
});

it('makes customer referrals discoverable from the account navigation', function (): void {
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)
        ->get(route('customer.account'))
        ->assertOk()
        ->assertSee(route('customer.referrals'), false)
        ->assertSee(__('customer.account.nav_referrals'), false)
        ->assertSeeInOrder([route('customer.referrals'), route('customer.credits')], false);
});

it('keeps the referral action on its dedicated account page', function (): void {
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)
        ->get(route('customer.account'))
        ->assertOk()
        ->assertDontSee(__('customer.account.referral_card_heading'), false)
        ->assertDontSee('store-account-dashboard__referral-card', false);
});

it('keeps referral review actions behind staff permissions', function (): void {
    $staff = $this->createStaff([], ['referrals.view']);

    Livewire::actingAs($staff)
        ->test(AdminReferrals::class)
        ->assertStatus(200);
});

it('presents referral management with the shared admin card and stats primitives', function (): void {
    $staff = $this->createStaff([], ['referrals.view', 'referrals.manage']);
    $customer = Customer::factory()->create();
    ReferralCode::query()->create([
        'customer_id' => $customer->id,
        'code' => 'DESIGN-REF',
        'uses_count' => 0,
        'is_active' => true,
    ]);

    $this->actingAs($staff)
        ->get(route('admin.referrals.index'))
        ->assertOk()
        ->assertSee('referrals-overview', false)
        ->assertSee('ag-metric', false)
        ->assertSee('class="ag-list-section"', false)
        ->assertSee('ag-table-wrap--mobile-cards', false)
        ->assertSee('ag-table--referrals', false)
        ->assertSee('data-label="'.__('admin.referrals.customer').'"', false)
        ->assertSee('aria-labelledby="referral-attributions-heading"', false)
        ->assertDontSee('admin.referrals.order', false)
        ->assertSee('ag-badge', false)
        ->assertSee('class="ag-icon-btn" wire:click="editCode(', false)
        ->assertSee('wire:click="deactivateCode(', false)
        ->assertSee('aria-label="'.__('admin.referrals.edit').': DESIGN-REF"', false);
});

it('lets referral managers disable and re-enable a referral code', function (): void {
    $staff = $this->createStaff([], ['referrals.view', 'referrals.manage']);
    $customer = Customer::factory()->create();
    $code = ReferralCode::query()->create([
        'customer_id' => $customer->id,
        'code' => 'ADMIN-REF',
        'uses_count' => 0,
        'is_active' => true,
    ]);

    $component = Livewire::actingAs($staff)->test(AdminReferrals::class)
        ->call('deactivateCode', $code->id)
        ->assertHasNoErrors();
    expect($code->fresh()->is_active)->toBeFalse();

    $component->call('activateCode', $code->id)->assertHasNoErrors();
    expect($code->fresh()->is_active)->toBeTrue();
});

it('lets referral managers create a referral code for a customer', function (): void {
    $staff = $this->createStaff([], ['referrals.view', 'referrals.manage']);
    $customer = Customer::factory()->create(['name' => 'Milo Vandaele']);

    Livewire::actingAs($staff)
        ->test(AdminReferrals::class)
        ->call('createCode')
        ->assertSee('class="ag-card ag-form" id="referral-code-form" aria-labelledby="new-referral-code-heading"', false)
        ->set('customerSearch', 'Milo')
        ->call('selectCustomer', $customer->id)
        ->assertSet('customerId', $customer->id)
        ->set('newCode', 'admin-ref')
        ->set('maxUses', 25)
        ->set('expiresAt', '2030-01-15T12:00')
        ->set('rewardPercentage', 15)
        ->call('saveCode')
        ->assertHasNoErrors()
        ->assertSet('showCodeForm', false);

    $code = ReferralCode::query()->where('code', 'ADMIN-REF')->firstOrFail();

    expect($code->customer_id)->toBe($customer->id)
        ->and($code->max_uses)->toBe(25)
        ->and($code->expires_at?->format('Y-m-d H:i'))->toBe('2030-01-15 12:00')
        ->and($code->reward_percentage)->toBe(15)
        ->and($code->is_active)->toBeTrue();
});

it('lets referral managers change the reward percentage for an existing code', function (): void {
    $staff = $this->createStaff([], ['referrals.view', 'referrals.manage']);
    $customer = Customer::factory()->create();
    $code = ReferralCode::query()->create([
        'customer_id' => $customer->id,
        'code' => 'EDIT-REF',
        'uses_count' => 0,
        'is_active' => true,
        'reward_percentage' => null,
    ]);

    Livewire::actingAs($staff)
        ->test(AdminReferrals::class)
        ->call('editCode', $code->id)
        ->assertSet('editingCodeId', $code->id)
        ->set('rewardPercentage', 25)
        ->call('saveCode')
        ->assertHasNoErrors();

    expect($code->fresh()->reward_percentage)->toBe(25);
});

it('lets referral managers remove an existing use limit', function (): void {
    $staff = $this->createStaff([], ['referrals.view', 'referrals.manage']);
    $customer = Customer::factory()->create();
    $code = ReferralCode::query()->create([
        'customer_id' => $customer->id,
        'code' => 'LIMIT-REF',
        'uses_count' => 0,
        'is_active' => true,
        'max_uses' => 5,
    ]);

    Livewire::actingAs($staff)
        ->test(AdminReferrals::class)
        ->call('editCode', $code->id)
        ->set('maxUses', null)
        ->call('saveCode')
        ->assertHasNoErrors();

    expect($code->fresh()->max_uses)->toBeNull();
});

it('lets store managers configure the default referral reward percentage', function (): void {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(Hub::class)
        ->set('tab', 'store')
        ->set('values.referral_reward_percentage', 15)
        ->call('save')
        ->assertHasNoErrors();

    expect((int) app(SettingsRepository::class)->get('store', 'referral_reward_percentage'))->toBe(15);
});

it('keeps referral code creation behind the manage permission', function (): void {
    $staff = $this->createStaff([], ['referrals.view']);

    Livewire::actingAs($staff)
        ->test(AdminReferrals::class)
        ->assertDontSee(__('admin.referrals.add_code'))
        ->call('createCode')
        ->assertForbidden();
});

it('does not expose the referral customer search by changing public form state as a viewer', function (): void {
    $viewer = $this->createStaff([], ['referrals.view']);
    Customer::factory()->create(['name' => 'Unique Referral Contact', 'email' => 'private@example.test']);

    Livewire::actingAs($viewer)
        ->test(AdminReferrals::class)
        ->set('showCodeForm', true)
        ->set('customerSearch', 'Unique Referral')
        ->assertDontSee('private@example.test')
        ->assertDontSee('referral-customer-options', false)
        ->assertDontSee('wire:submit="saveCode"', false);
});

it('keeps customer search and selection inside one customer field', function (): void {
    $staff = $this->createStaff([], ['referrals.view', 'referrals.manage']);
    Customer::factory()->create(['name' => 'Milo Vandaele']);

    Livewire::actingAs($staff)
        ->test(AdminReferrals::class)
        ->call('createCode')
        ->set('customerSearch', 'Milo')
        ->assertSee('role="combobox"', false)
        ->assertSee('ag-combobox__control', false)
        ->assertSee('referral-customer-options', false)
        ->assertDontSee('referral-customer-search', false);
});

it('shows referral lists as page sections with a toolbar and centered empty boxes instead of nested cards', function (): void {
    $html = Livewire::actingAs($this->createStaff([], ['referrals.view']))
        ->test(AdminReferrals::class)
        ->html();

    expect($html)->not->toContain('admin-page__eyebrow')
        ->not->toContain('>Sales<')
        ->not->toContain('ag-card--flush')
        ->not->toContain('ag-empty--soft')
        ->not->toContain('admin-dashboard')
        ->and(substr_count($html, 'class="ag-list-section"'))->toBe(2)
        ->and(substr_count($html, 'class="ag-toolbar ag-toolbar--filters"'))->toBe(2)
        ->and(substr_count($html, 'class="ag-empty" role="status"'))->toBe(2)
        ->and($html)->toContain(__('admin.referrals.codes_empty'))
        ->toContain(__('admin.referrals.codes_empty_text'))
        ->toContain(__('admin.referrals.empty'))
        ->toContain(__('admin.referrals.attributions_empty_text'))
        ->toContain('class="ag-metrics ag-referrals__metrics" role="list"')
        ->and(substr_count($html, 'class="ag-metric"'))->toBe(6);
});

it('offers a clear search action in the empty box when a referral search has no matches', function (string $property): void {
    Livewire::actingAs($this->createStaff([], ['referrals.view']))
        ->test(AdminReferrals::class)
        ->set($property, 'unfindable')
        ->assertSee(__('common.no_matching_results'))
        ->assertSee('<p class="ag-empty__actions"><button type="button" class="ag-btn ag-btn--secondary" wire:click="$set(\''.$property.'\', \'\')">', false)
        ->call('$set', $property, '')
        ->assertDontSee(__('common.no_matching_results'));
})->with(['codeSearch', 'attributionSearch']);

it('lets the header add button open and close the new referral code form', function (): void {
    Livewire::actingAs($this->createStaff([], ['referrals.view', 'referrals.manage']))
        ->test(AdminReferrals::class)
        ->assertSee('wire:click="createCode" aria-expanded="false" aria-controls="referral-code-form"', false)
        ->assertDontSee('wire:submit="saveCode"', false)
        ->call('createCode')
        ->assertSee('wire:click="cancelCode" aria-expanded="true" aria-controls="referral-code-form"', false)
        ->assertSee('id="referral-code-form"', false)
        ->assertSee('class="ag-card__footer"', false)
        ->call('cancelCode')
        ->assertDontSee('wire:submit="saveCode"', false);
});
