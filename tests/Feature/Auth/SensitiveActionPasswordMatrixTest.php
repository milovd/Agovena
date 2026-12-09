<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Cart\CartService;
use App\Agovena\Checkout\PlaceOrder;
use App\Agovena\Customer\AddressData;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Maintenance\MaintenanceMode;
use App\Agovena\Payments\RecordManualPayment;
use App\Livewire\Admin\CreditNotes\Create as AdminCreditNoteCreate;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Livewire\Admin\Extensions\Index as AdminExtensionsIndex;
use App\Livewire\Admin\Modules\Index as AdminModulesIndex;
use App\Livewire\Admin\System\ApiTokens as AdminApiTokens;
use App\Livewire\Admin\System\Maintenance as AdminMaintenance;
use App\Models\AgovenaPackage;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\ExtensionSetting;
use App\Models\Invoice;
use App\Models\Product;
use App\Notifications\EmailAddressChanged;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * Sensitive-action recent-password matrix (v0.1):
 *
 * REQUIRES recent password:
 * - refund, invoice void, record manual payment, order delete
 * - credit note issue
 * - service terminate, activate, retry provisioning, suspend and unsuspend
 * - subscription cancel now, mark past due and manual renewal
 * - setting the base currency
 * - domain register and renew
 * - revealing and revoking a delivered digital secret
 * - package install (monorepo, ZIP upload, Composer/VCS) and package purge
 * - create/update users, roles/permissions delete
 * - disable/regenerate 2FA
 * - extension secret credential saves (Mollie/Stripe/PostNL/Pterodactyl keys)
 * - admin API token create/revoke
 * - backup delete (single and bulk) and restore
 * - customer anonymize/delete, store credit adjustments, other users' password/2FA
 * - changing a customer's sign-in email address (a name-only change does not)
 *
 * Does NOT require recent password:
 * - ordinary product/CMS/theme customize edits
 * - module/extension enable/disable without secret mutation
 * - non-secret extension settings
 * - customer self-service API tokens (account holder already authenticated)
 * - reversible operations: storefront maintenance mode on/off, unpaid-order cancel,
 *   order customer reassignment, marking a customer email verified/unverified
 */
test('issuing a credit note from admin requires a recent password', function () {
    $staff = $this->createStaff();
    $product = Product::factory()->active()->create(['price_amount' => 2000]);
    app(CartService::class)->add($product->id, 1);
    $customer = Customer::factory()->create();
    $order = app(PlaceOrder::class)->handle([
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'customer_id' => $customer->id,
        'billing' => AddressData::fromArray([
            'name' => $customer->name,
            'line1' => 'Street 1',
            'city' => 'Amsterdam',
            'postal_code' => '1000 AA',
            'country' => 'NL',
        ]),
    ]);
    app(RecordManualPayment::class)->handle($order, $staff, 'CN-PW');
    $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();

    Livewire::actingAs($staff)
        ->test(AdminCreditNoteCreate::class, ['invoice' => $invoice])
        ->set('reason', 'Customer return')
        ->call('startConfirm')
        ->call('issue')
        ->assertSet('showingPasswordConfirmation', true);

    expect($invoice->fresh()->remainingCreditable())->toBe($invoice->total_amount);

    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);

    Livewire::actingAs($staff)
        ->test(AdminCreditNoteCreate::class, ['invoice' => $invoice])
        ->set('reason', 'Customer return')
        ->call('startConfirm')
        ->call('issue')
        ->assertHasNoErrors()
        ->assertRedirect();
});

test('saving extension secret credentials requires a recent password', function () {
    $staff = $this->createStaff();
    installAndEnableExtension('mollie');

    $settings = app(ExtensionSettingsRepository::class);
    $settings->forget('mollie', 'api_key');
    // Ensure env override cannot make isConfigured() true during this gate test.
    putenv('AGOVENA_EXT_MOLLIE_API_KEY');
    unset($_ENV['AGOVENA_EXT_MOLLIE_API_KEY'], $_SERVER['AGOVENA_EXT_MOLLIE_API_KEY']);

    Livewire::actingAs($staff)
        ->test(AdminExtensionsIndex::class)
        ->call('openSettings', 'mollie')
        ->set('settingsForm.api_key', 'test_dummy_key_for_password_gate')
        ->call('saveSettings')
        ->assertSet('showingPasswordConfirmation', true);

    expect(
        ExtensionSetting::query()
            ->where('extension_id', 'mollie')
            ->where('key', 'api_key')
            ->exists()
    )->toBeFalse();

    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);

    Livewire::actingAs($staff)
        ->test(AdminExtensionsIndex::class)
        ->call('openSettings', 'mollie')
        ->set('settingsForm.api_key', 'test_dummy_key_for_password_gate')
        ->call('saveSettings')
        ->assertSet('showingPasswordConfirmation', false);

    expect(
        ExtensionSetting::query()
            ->where('extension_id', 'mollie')
            ->where('key', 'api_key')
            ->exists()
    )->toBeTrue();
});

test('admin API token create requires a recent password', function () {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(AdminApiTokens::class)
        ->set('token_name', 'ops')
        ->call('createToken')
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('plainTextToken', null);

    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);

    Livewire::actingAs($staff)
        ->test(AdminApiTokens::class)
        ->set('token_name', 'ops')
        ->set('selectedAbilities', ['account.read'])
        ->call('createToken')
        ->assertSet('showingPasswordConfirmation', false);

    expect($staff->fresh()->tokens()->count())->toBe(1);
});

test('changing a customer email from admin requires a recent password', function () {
    Notification::fake();
    $staff = $this->createStaff();
    $customer = Customer::factory()->create(['email' => 'matrix-old@example.com']);
    $customer->user?->forceFill(['email' => 'matrix-old@example.com'])->save();

    Livewire::actingAs($staff)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('email', 'matrix-new@example.com')
        ->call('saveProfile')
        ->assertSet('showingPasswordConfirmation', true);

    expect($customer->user?->fresh()?->email)->toBe('matrix-old@example.com');
    Notification::assertNothingSent();

    Livewire::actingAs($staff)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('name', 'Matrix Renamed')
        ->call('saveProfile')
        ->assertSet('showingPasswordConfirmation', false)
        ->assertHasNoErrors();

    expect($customer->user?->fresh()?->name)->toBe('Matrix Renamed');

    Livewire::actingAs($staff)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('email', 'matrix-new@example.com')
        ->call('saveProfile')
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect($customer->user?->fresh()?->email)->toBe('matrix-new@example.com');
    Notification::assertSentOnDemand(
        EmailAddressChanged::class,
        fn (EmailAddressChanged $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'matrix-old@example.com',
    );
    $log = AuditLog::query()->where('action', 'customer.email_changed')->latest('id')->first();
    expect($log?->actor_type)->toBe('staff')
        ->and($log?->actor_id)->toBe($staff->id)
        ->and($log?->subject_id)->toBe($customer->id);
});

test('turning storefront maintenance mode on does not require a recent password', function () {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(AdminMaintenance::class)
        ->call('enable')
        ->assertHasNoErrors();

    expect(app(MaintenanceMode::class)->state()->enabled)->toBeTrue();
});

test('a confirmed password stays valid for three hours by default', function () {
    $staff = $this->createStaff();
    $this->actingAs($staff);
    $confirmations = app(ConfirmsRecentPassword::class);

    expect($confirmations->timeoutSeconds())->toBe(10800);

    session([
        ConfirmsRecentPassword::SESSION_KEY => time() - 10700,
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);
    expect($confirmations->confirmed())->toBeTrue();

    session([ConfirmsRecentPassword::SESSION_KEY => time() - 10801]);
    expect($confirmations->confirmed())->toBeFalse();
});

// Installing a package runs its PHP code (providers, migrations) on the server, so every install
// path asks for the password like purge and update already did.
test('installing a package from a ZIP upload requires a recent password', function (string $component) {
    $staff = $this->createStaff();
    $before = AgovenaPackage::query()->count();

    $zipPath = tempnam(sys_get_temp_dir(), 'sec1zip');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $zip->addFromString('README.md', 'not a package');
    $zip->close();

    Livewire::actingAs($staff)
        ->test($component)
        ->set('packageZip', UploadedFile::fake()->createWithContent('package.zip', (string) file_get_contents($zipPath)))
        ->call('installFromZip')
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', 'installFromZip');

    @unlink($zipPath);
    expect(AgovenaPackage::query()->count())->toBe($before)
        ->and(session('error'))->toBeNull();
})->with([
    'modules' => [AdminModulesIndex::class],
    'extensions' => [AdminExtensionsIndex::class],
]);

test('installing a package from Composer or a VCS repository requires a recent password', function () {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(AdminExtensionsIndex::class)
        ->set('packageName', 'vendor/agovena-extension')
        ->set('repositoryUrl', 'https://github.com/example/agovena-extension')
        ->call('installRemote')
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', 'installRemote');

    expect(session('error'))->toBeNull()->and(session('status'))->toBeNull();
});

test('installing a package from the monorepo requires a recent password', function () {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(AdminModulesIndex::class)
        ->call('installFromMonorepo', 'downloads')
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', 'installFromMonorepo')
        ->assertSet('pendingPasswordArgs', ['packageKey' => 'downloads']);

    expect(session('error'))->toBeNull()->and(session('status'))->toBeNull();
});

test('wrong recent-password attempts are throttled per user', function () {
    $staff = $this->createStaff();
    $component = Livewire::actingAs($staff)
        ->test(AdminApiTokens::class)
        ->set('token_name', 'ops')
        ->call('createToken')
        ->assertSet('showingPasswordConfirmation', true);

    foreach (range(1, 5) as $attempt) {
        $component->set('recentPassword', 'wrong-'.$attempt)
            ->call('confirmRecentPassword')
            ->assertHasErrors('recentPassword');
    }

    // Even the right password is refused once the limit is hit.
    $component->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasErrors('recentPassword');

    expect(app(ConfirmsRecentPassword::class)->confirmed())->toBeFalse()
        ->and($staff->fresh()->tokens()->count())->toBe(0);
});
