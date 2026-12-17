<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Auth;

use App\Agovena\Customer\CustomerRegistration;
use App\Agovena\Customer\Properties\CustomerPropertyService;
use App\Agovena\Customer\RegisterCustomer;
use App\Agovena\Security\ClientAddress;
use App\Agovena\Theme\ThemeManager;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** @var array<string, mixed> */
    public array $propertyValues = [];

    public function mount(CustomerRegistration $registration, CustomerPropertyService $properties): void
    {
        if (Auth::check()) {
            $this->redirect(route('customer.account'), navigate: true);

            return;
        }

        if (! $registration->allowsRegistration()) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        $this->propertyValues = $properties->emptyValues($properties->definitionsFor('registration'));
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
            'password' => __('customer.auth.password'),
            'password_confirmation' => __('customer.auth.password_confirmation'),
            ...$properties->validationAttributes($properties->definitionsFor('registration')),
        ];
    }

    public function register(RegisterCustomer $registerCustomer, CustomerPropertyService $properties): void
    {
        $definitions = $properties->definitionsFor('registration');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            ...$properties->livewireRules($definitions),
        ]);

        // Every registration sends a verification mail to an address of the visitor's choosing,
        // so one client address gets AGOVENA_REGISTER_IP_LIMIT_PER_HOUR across all email addresses.
        $key = 'register:'.ClientAddress::limiterKey(request()->ip());
        $max = (int) config('agovena.security.auth_ip_limits.registrations_per_hour', 10);
        if ($max > 0 && RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages([
                'email' => __('customer.auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }
        if ($max > 0) {
            RateLimiter::hit($key, 3600);
        }

        $user = $registerCustomer->handle([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'properties' => $data['propertyValues'] ?? $this->propertyValues,
        ]);

        Auth::login($user);
        session()->regenerate();

        $this->redirect(route('customer.verification.notice'), navigate: true);
    }

    public function render(ThemeManager $themes, CustomerPropertyService $properties): View
    {
        $theme = $themes->active();

        return view($theme->view('account.auth.register'), [
            'theme' => $theme,
            'propertyDefinitions' => $properties->definitionsFor('registration'),
            'actor' => 'customer',
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.auth.register_title'),
            'theme' => $theme,
        ]);
    }
}
