<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Auth;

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

        // Per IP across addresses; the broker already limits one mail per address per minute.
        $key = 'forgot-password:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => __('customer.auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }
        RateLimiter::hit($key, 60);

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
