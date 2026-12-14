<?php

declare(strict_types=1);

use Agovena\Modules\Domains\Enums\DomainRegistrationStatus;
use Agovena\Modules\Domains\Models\DomainRegistration;
use App\Models\User;

beforeEach(function (): void {
    installAndEnableModules(['domains']);
    skipWhenModuleOlderThan('domains', '1.1.6', 'customer status labels');
});

function customerWithDomain(string $status = 'active'): array
{
    $user = User::factory()->create();
    $registration = DomainRegistration::query()->create([
        'number' => 'DOM-LIST-'.uniqid(),
        'customer_id' => $user->ensureCustomer()->id,
        'domain_name' => 'listed.example.test',
        'status' => $status,
        'expires_at' => now()->addYear(),
    ]);

    return [$user, $registration];
}

it('shows a readable status instead of a translation key on the domain list and detail', function (string $status, string $label): void {
    [$user, $registration] = customerWithDomain($status);

    $list = $this->actingAs($user)->get(route('customer.domains'))->assertOk();
    $detail = $this->actingAs($user)->get(route('customer.domains.show', $registration))->assertOk();

    foreach ([$list->getContent(), $detail->getContent()] as $html) {
        expect($html)->not->toMatch('/\b[a-z][a-z-]*::[a-z_]+\.[a-z_.]+/')->and($html)->toContain($label);
    }
})->with([
    ['active', 'Active'],
    ['renewal_due', 'Renewal due'],
    ['transfer_pending', 'Transfer pending'],
]);

it('labels every domain status in English and Dutch for customers', function (): void {
    foreach (['en', 'nl'] as $locale) {
        foreach (DomainRegistrationStatus::cases() as $case) {
            $key = 'domains::customer.statuses.'.$case->value;
            expect(trans()->has($key, $locale))->toBeTrue("{$key} missing in {$locale}");
            expect(trans($key, [], $locale))->not->toBe($key);
        }
    }
});

it('lists a domain as an entry card with a chevron to its page like the other account lists', function (): void {
    [$user, $registration] = customerWithDomain();

    $this->actingAs($user)->get(route('customer.domains'))
        ->assertOk()
        ->assertSee('store-account-entry', false)
        ->assertSee(route('customer.domains.show', $registration), false)
        ->assertDontSee('store-order-items__row', false);
});
