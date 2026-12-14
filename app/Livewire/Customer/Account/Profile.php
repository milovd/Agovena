<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Account;

use App\Agovena\Auth\ManageUserSessions;
use App\Agovena\Auth\ThrottledPasswordCheck;
use App\Agovena\Customer\ChangeCustomerPassword;
use App\Agovena\Customer\Properties\CustomerPropertyService;
use App\Agovena\Customer\UpdateCustomerProfile;
use App\Agovena\Privacy\ExportCustomerData;
use App\Agovena\Privacy\RequestAccountDeletion;
use App\Agovena\Theme\ThemeManager;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class Profile extends Component
{
    public string $name = '';

    public string $email = '';

    /** Current password, only asked when the email address changes. */
    public string $email_password = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * Confirmation shown in the password card. A session flash would not show: the layout
     * that renders flashes is not part of a Livewire update.
     */
    #[Locked]
    public string $passwordStatus = '';

    /** @var array<string, mixed> */
    public array $propertyValues = [];

    public function mount(CustomerPropertyService $properties): void
    {
        /** @var Customer $customer */
        $customer = authenticated_customer();
        $this->name = $customer->name;
        $this->email = $customer->email;
        $this->propertyValues = $properties->emptyValues($properties->definitionsFor('account'), $customer);
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        $properties = app(CustomerPropertyService::class);

        return [
            'name' => __('customer.auth.name'),
            'email' => __('customer.auth.email'),
            'email_password' => __('customer.profile.current_password'),
            'current_password' => __('customer.profile.current_password'),
            'password' => __('customer.profile.new_password'),
            'password_confirmation' => __('customer.auth.password_confirmation'),
            ...$properties->validationAttributes($properties->nonAddressDefinitionsFor('account')),
        ];
    }

    public function saveProfile(UpdateCustomerProfile $update, CustomerPropertyService $properties, ThrottledPasswordCheck $passwords): void
    {
        /** @var Customer $customer */
        $customer = authenticated_customer();
        $user = $customer->user;
        $emailChanged = $user instanceof User && mb_strtolower($user->email) !== mb_strtolower($this->email);

        $definitions = $properties->nonAddressDefinitionsFor('account');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'email_password' => $emailChanged ? ['required', 'string'] : ['nullable', 'string'],
            ...$properties->livewireRules($definitions),
        ], [
            'email_password.required' => __('customer.profile.email_password_required'),
        ]);

        // A short-lived session must not be enough to move the account to another inbox
        // and then take it over with a password reset.
        $password = $this->email_password;
        $this->email_password = '';
        if ($emailChanged) {
            $passwords->verify($user, $password, 'email_password', __('customer.profile.current_password_invalid'));
        }

        $update->handle($customer, ['name' => $data['name'], 'email' => $data['email']]);
        $properties->save($customer, $definitions, $data['propertyValues'] ?? $this->propertyValues, 'customer');

        session()->flash('status', __('customer.profile.saved'));

        if (! $customer->fresh()?->hasVerifiedEmail()) {
            $this->redirect(route('customer.verification.notice'), navigate: true);
        }
    }

    public function changePassword(ChangeCustomerPassword $changePassword, ManageUserSessions $sessions): void
    {
        $this->passwordStatus = '';
        $data = $this->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        /** @var Customer $customer */
        $customer = authenticated_customer();
        $revokedTokens = $changePassword->handle($customer, $data['current_password'], $data['password']);
        $user = $customer->user?->fresh();
        if ($user instanceof User) {
            $sessions->keepCurrentAfterPasswordChange($user);
        }

        $this->reset(['current_password', 'password', 'password_confirmation']);

        $this->passwordStatus = $revokedTokens > 0
            ? trans_choice('customer.profile.password_changed_tokens_revoked', $revokedTokens, ['count' => $revokedTokens])
            : __('customer.profile.password_changed');
    }

    public function exportData(ExportCustomerData $export): StreamedResponse
    {
        /** @var Customer $customer */
        $customer = authenticated_customer();
        $json = json_encode($export->handle($customer), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return response()->streamDownload(
            static function () use ($json): void {
                echo $json;
            },
            'agovena-customer-data.json',
            ['Content-Type' => 'application/json'],
        );
    }

    public function requestDeletion(RequestAccountDeletion $requestDeletion): void
    {
        /** @var Customer $customer */
        $customer = authenticated_customer();
        $requestDeletion->handle($customer);
        session()->flash('status', __('customer.privacy.deletion_requested'));
    }

    public function render(ThemeManager $themes, CustomerPropertyService $properties): View
    {
        $theme = $themes->active();
        $customer = authenticated_customer();

        return view($theme->view('account.profile'), [
            'theme' => $theme,
            'emailVerified' => $customer->hasVerifiedEmail(),
            'deletionRequested' => $customer->deletion_requested_at !== null,
            'accountSection' => 'profile',
            'propertyDefinitions' => $properties->nonAddressDefinitionsFor('account'),
            'actor' => 'customer',
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.account.profile_title'),
            'theme' => $theme,
        ]);
    }
}
