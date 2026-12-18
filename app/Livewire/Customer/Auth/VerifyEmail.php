<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Auth;

use App\Agovena\Theme\ThemeManager;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class VerifyEmail extends Component
{
    /**
     * Confirmation after a resend, shown inside the component: a session flash would only appear on
     * the next full page load, so the visitor got no answer to the button.
     */
    #[Locked]
    public ?string $status = null;

    public function mount(): void
    {
        $user = Auth::user();

        if ($user instanceof User && $user->hasVerifiedEmail()) {
            $this->redirect(route('customer.account'), navigate: true);
        }
    }

    public function resend(): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        if ($user->hasVerifiedEmail()) {
            $this->redirect(route('customer.account'), navigate: true);

            return;
        }

        // Each resend mails the address on the account, which the holder can change: cap it.
        $key = 'verify-email-resend:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages([
                'email' => __('customer.auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }
        RateLimiter::hit($key, 600);

        $user->sendEmailVerificationNotification();

        session()->flash('status', __('customer.auth.verification_sent'));
        $this->status = __('customer.auth.verification_sent');
    }

    public function render(ThemeManager $themes): View
    {
        $theme = $themes->active();

        return view($theme->view('account.auth.verify-email'), [
            'theme' => $theme,
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.auth.verify_title'),
            'theme' => $theme,
        ]);
    }
}
