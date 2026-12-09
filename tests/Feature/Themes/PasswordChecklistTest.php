<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Installation\InstallationState;
use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\Customers\Index as AdminCustomerIndex;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Livewire\Customer\Account\Profile;
use App\Livewire\Customer\Auth\Login;
use App\Livewire\Customer\Auth\Register;
use App\Livewire\Customer\Auth\ResetPassword;
use App\Livewire\Installer\Wizard;
use App\Models\Customer;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function passwordChecklistXpath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

/**
 * Asserts one checklist for the password input with this id: a polite live list with
 * the five rules in order, referenced from the input through aria-describedby.
 */
function assertPasswordChecklistFor(string $html, string $inputId): void
{
    $xpath = passwordChecklistXpath($html);
    $lists = $xpath->query('//ul[@data-password-checklist][@data-password-checklist-for="'.$inputId.'"]');
    expect($lists->length)->toBe(1, "Expected one password checklist for #{$inputId}.");

    /** @var DOMElement $list */
    $list = $lists->item(0);
    expect($list->getAttribute('aria-live'))->toBe('polite')
        ->and($list->getAttribute('class'))->toContain('ag-password-checklist')
        ->and($list->getAttribute('data-password-min'))->toBe('10');

    $rules = [];
    foreach ($xpath->query('./li', $list) as $item) {
        /** @var DOMElement $item */
        $rules[] = $item->getAttribute('data-rule');
        expect($item->getAttribute('data-met'))->toBe('false');
    }
    expect($rules)->toBe(['length', 'uppercase', 'lowercase', 'number', 'symbol']);

    $input = $xpath->query('//input[@id="'.$inputId.'"]')->item(0);
    expect($input)->toBeInstanceOf(DOMElement::class);
    /** @var DOMElement $input */
    expect(explode(' ', $input->getAttribute('aria-describedby')))->toContain($list->getAttribute('id'))
        ->and($input->getAttribute('type'))->toBe('password');
}

test('the password checklist component lists the policy requirements as plain text', function () {
    App::setLocale('en');

    $html = Blade::render('<input id="pw" type="password" aria-describedby="pw-requirements"><x-ag.password-checklist for="pw" />');
    assertPasswordChecklistFor($html, 'pw');

    $xpath = passwordChecklistXpath($html);
    $labels = [];
    foreach ($xpath->query('//ul[@data-password-checklist]/li/*[contains(concat(" ", @class, " "), " ag-password-checklist__label ")]') as $label) {
        $labels[] = trim($label->textContent);
    }
    expect($labels)->toBe(['At least 10 characters', 'An uppercase letter', 'A lowercase letter', 'A number', 'A special character']);

    $list = $xpath->query('//ul[@data-password-checklist]')->item(0);
    /** @var DOMElement $list */
    expect($list->getAttribute('aria-label'))->toBe('Password requirements')
        ->and($list->getAttribute('data-met-label'))->toBe('Met')
        ->and($list->getAttribute('data-not-met-label'))->toBe('Not met')
        // The status text is filled in by the script, so a page without JavaScript shows only the requirements.
        ->and($xpath->query('//ul[@data-password-checklist]/li/*[@data-password-checklist-state][normalize-space(.) != ""]')->length)->toBe(0)
        ->and($xpath->query('//ul[@data-password-checklist]/li/*[contains(@class, "ag-password-checklist__icon")][@aria-hidden="true"]')->length)->toBe(5)
        ->and($html)->not->toContain('style=');
});

test('the password checklist component speaks Dutch', function () {
    App::setLocale('nl');

    $xpath = passwordChecklistXpath(Blade::render('<x-ag.password-checklist for="pw" />'));
    $list = $xpath->query('//ul[@data-password-checklist]')->item(0);

    /** @var DOMElement $list */
    expect($list->getAttribute('data-met-label'))->toBe('Voldaan')
        ->and($list->getAttribute('data-not-met-label'))->toBe('Nog niet voldaan')
        ->and(trim($list->textContent))->toContain('Minimaal 10 tekens');
});

test('storefront registration shows the checklist under the password field', function () {
    app(SettingsRepository::class)->set('store', 'customer_registration', 'optional');

    assertPasswordChecklistFor(Livewire::test(Register::class)->html(), 'customer-password');
});

test('the password reset form shows the checklist under the new password field', function () {
    assertPasswordChecklistFor(Livewire::test(ResetPassword::class, ['token' => 'qa-sec2-token'])->html(), 'customer-password');
});

test('the account password change shows the checklist under the new password field', function () {
    $customer = Customer::factory()->create();

    assertPasswordChecklistFor(Livewire::actingAs($customer->user)->test(Profile::class)->html(), 'new-password');
});

test('the Admin new staff account form shows the checklist under the password field', function () {
    $owner = $this->createStaff();
    $this->withSession([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $owner->id,
    ]);

    $html = Livewire::actingAs($owner)->test(AdminCustomerIndex::class)->call('createUser')->html();

    assertPasswordChecklistFor($html, 'customer-user-password');
});

test('the Admin set password form on a customer shows the checklist under the new password field', function () {
    $staff = $this->createStaff([], ['customers.view', 'customers.manage']);
    $customer = Customer::factory()->create();

    $html = Livewire::actingAs($staff)->test(AdminCustomerShow::class, ['customer' => $customer, 'tab' => 'security'])->html();

    assertPasswordChecklistFor($html, 'customer-password');
});

test('the installer owner step shows the checklist under the password field', function () {
    app(InstallationState::class)->reset();

    $html = Livewire::test(Wizard::class)->call('next')->assertSet('step', 'owner')->html();

    assertPasswordChecklistFor($html, 'ownerPassword');
});

test('the sign in form has no password checklist', function () {
    expect(Livewire::test(Login::class)->html())->not->toContain('data-password-checklist');
});
