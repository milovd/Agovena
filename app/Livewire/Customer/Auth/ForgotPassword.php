<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Auth;

use App\Agovena\Security\ClientAddress;
use App\Agovena\Theme\ThemeManager;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class ForgotPassword extends Component
{
    public string $email = '';

    public ?string $status = null;

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirect(route('customer.account'), navigate: true);
        }
    }

    public function sendResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'email'],
        ]);

        // Per client address across email addresses: a short burst limit and an hourly one
        // (AGOVENA_PASSWORD_RESET_IP_LIMIT_PER_HOUR). The broker already limits one mail per address per minute.
        $address = ClientAddress::limiterKey(request()->ip());
        $limits = ['forgot-password:'.$address => [5, 60]];
        $hourly = (int) config('agovena.security.auth_ip_limits.password_resets_per_hour', 20);
        if ($hourly > 0) {
            $limits['forgot-password-hour:'.$address] = [$hourly, 3600];
        }
        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'email' => __('customer.auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        }
        foreach ($limits as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }

        Password::broker('users')->sendResetLink([
            'email' => $this->email,
        ]);

        // The same answer whether or not an account exists, so the form does not reveal who has one.
        $this->status = __('customer.auth.reset_link_sent_generic');
    }

    public function render(ThemeManager $themes): View
    {
        $theme = $themes->active();

        return view($theme->view('account.auth.forgot-password'), [
            'theme' => $theme,
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.auth.forgot_title'),
            'theme' => $theme,
        ]);
    }
}
