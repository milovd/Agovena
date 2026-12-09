<?php

declare(strict_types=1);

use App\Agovena\Support\CreateTicket;
use App\Enums\CustomerPropertyType;
use App\Livewire\Customer\Account\Addresses;
use App\Livewire\Customer\Account\Profile;
use App\Livewire\Customer\Account\TicketCreate;
use App\Livewire\Customer\Account\TicketShow;
use App\Livewire\Customer\Auth\Register;
use App\Livewire\Customer\Referrals\Index as ReferralsIndex;
use App\Models\Customer;
use App\Models\CustomerPropertyDefinition;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

function expectNoRawFieldName(string $message): void
{
    foreach (['property values', 'propertyvalues', 'attachments.0', 'new code', 'newcode'] as $raw) {
        expect(mb_strtolower($message))->not->toContain($raw);
    }
}

test('register names the property label when a required property is missing', function () {
    $label = CustomerPropertyDefinition::query()->where('key', 'phone')->firstOrFail()->label;

    $message = Livewire::test(Register::class)
        ->set('name', 'Ada')
        ->set('email', 'ada-labels@example.com')
        ->set('password', 'Agovena-Pass-2026!')
        ->set('password_confirmation', 'Agovena-Pass-2026!')
        ->call('register')
        ->assertHasErrors(['propertyValues.phone'])
        ->errors()->first('propertyValues.phone');

    expect($message)->toContain($label);
    expectNoRawFieldName($message);
});

test('register uses the translated field labels in Dutch', function () {
    App::setLocale('nl');

    $errors = Livewire::test(Register::class)->call('register')->errors();

    expect($errors->first('name'))->toContain(trans('customer.auth.name', [], 'nl'))
        ->and($errors->first('email'))->toContain(trans('customer.auth.email', [], 'nl'))
        ->and($errors->first('password'))->toContain(trans('customer.auth.password', [], 'nl'));
});

test('profile names the property label when a required property is cleared', function () {
    $customer = Customer::factory()->create();
    $definition = CustomerPropertyDefinition::query()->create([
        'key' => 'vat_number',
        'label' => 'VAT number',
        'type' => CustomerPropertyType::Text,
        'is_required' => true,
        'constraints' => ['max_length' => 32],
        'options' => [],
        'sort' => 90,
        'is_active' => true,
        'show_on_account' => true,
        'customer_editable' => true,
        'staff_editable' => true,
    ]);

    $component = Livewire::actingAs($customer->user)->test(Profile::class)->set('propertyValues.vat_number', '')->call('saveProfile');
    $message = $component->errors()->first('propertyValues.vat_number');

    expect($message)->toContain($definition->label);
    expectNoRawFieldName($message);
});

test('address form names the property label when a required property is missing', function () {
    $customer = Customer::factory()->create();
    $label = CustomerPropertyDefinition::query()->where('key', 'address')->firstOrFail()->label;

    $errors = Livewire::actingAs($customer->user)->test(Addresses::class)->call('save')->errors();
    $message = $errors->first('propertyValues.address') ?: $errors->first('line1');

    expect($message)->toContain($label);
    expectNoRawFieldName($message);
});

test('ticket form names the attachment instead of its array index', function () {
    $customer = Customer::factory()->create();

    $component = Livewire::actingAs($customer->user)
        ->test(TicketCreate::class)
        ->set('subject', 'Bad file')
        ->set('body', 'This one is not allowed.')
        ->set('attachments', [UploadedFile::fake()->create('notes.txt', 4, 'text/plain')])
        ->call('save')
        ->assertHasErrors(['attachments.0']);

    $message = $component->errors()->first('attachments.0');

    expect($message)->toContain(__('customer.tickets.attachment'));
    expectNoRawFieldName($message);
});

test('ticket form uses Dutch labels for its fields', function () {
    App::setLocale('nl');
    $customer = Customer::factory()->create();

    $errors = Livewire::actingAs($customer->user)->test(TicketCreate::class)->set('subject', '')->set('body', '')->call('save')->errors();

    expect($errors->first('subject'))->toContain(trans('customer.tickets.subject', [], 'nl'))
        ->and($errors->first('body'))->toContain(trans('customer.tickets.message', [], 'nl'));
});

test('ticket reply names the reply and attachment with their translated labels', function () {
    App::setLocale('nl');
    $customer = Customer::factory()->create();
    $ticket = app(CreateTicket::class)->handle($customer, 'Need help', 'First message.');

    $component = Livewire::actingAs($customer->user)
        ->test(TicketShow::class, ['ticket' => $ticket])
        ->set('reply', '')
        ->set('attachments', [UploadedFile::fake()->create('notes.txt', 4, 'text/plain')])
        ->call('sendReply');

    expect($component->errors()->first('reply'))->toContain(trans('customer.tickets.reply', [], 'nl'))
        ->and($component->errors()->first('attachments.0'))->toContain(trans('customer.tickets.attachment', [], 'nl'));
});

test('referral code form names the code with its translated label', function () {
    App::setLocale('nl');
    $customer = Customer::factory()->create();

    $message = Livewire::actingAs($customer->user)->test(ReferralsIndex::class)->set('newCode', '')->call('createCode')->errors()->first('newCode');

    expect($message)->toContain(trans('customer.referrals.code', [], 'nl'));
    expectNoRawFieldName($message);
});
