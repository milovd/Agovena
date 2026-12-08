<?php

declare(strict_types=1);

use App\Livewire\Admin\Referrals\Index as AdminReferrals;
use App\Models\Customer;
use App\Models\ReferralCode;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('referral codes stay on one line and the reward column has a neutral name', function (): void {
    $customer = Customer::factory()->create();
    ReferralCode::query()->create(['customer_id' => $customer->id, 'code' => 'QA-FRIEND10', 'is_active' => true, 'reward_amount' => 500]);
    $html = Livewire::actingAs($this->createStaff())->test(AdminReferrals::class)->html();

    expect($html)->toContain('<strong class="ag-referrals__code">QA-FRIEND10</strong>')
        ->toContain('<th scope="col">'.e(__('admin.referrals.reward')).'</th>')
        ->not->toContain('<th scope="col">'.e(__('admin.referrals.reward_percentage')).'</th>')
        ->toContain(e(__('admin.referrals.legacy_fixed_reward')));

    expect(file_get_contents(resource_path('css/admin/screens/_referrals.css')))
        ->toMatch('/\.ag-referrals__code\s*\{[^}]*white-space:\s*nowrap/');
});

test('the referral form opens below the statistics, not above them', function (): void {
    $html = Livewire::actingAs($this->createStaff())->test(AdminReferrals::class)->call('createCode')->html();

    $metrics = strpos($html, 'ag-referrals__metrics');
    $form = strpos($html, 'id="referral-code-form"');
    $codes = strpos($html, 'aria-labelledby="referral-codes-heading"');

    expect($metrics)->toBeInt()->and($form)->toBeInt()->and($codes)->toBeInt()
        ->and($form)->toBeGreaterThan($metrics)
        ->and($form)->toBeLessThan($codes);
});
