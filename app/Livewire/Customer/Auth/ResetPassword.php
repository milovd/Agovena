<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Auth;

use App\Agovena\Auth\ManageUserSessions;
use App\Agovena\Auth\RevokeApiTokens;
use App\Agovena\Theme\ThemeManager;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class ResetPassword extends Component
{
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        if (Auth::check()) {
            $this->redirect(route('customer.account'), navigate: true);

            return;
        }

        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function resetPassword(RevokeApiTokens $tokens, ManageUserSessions $sessions): void
    {
        $this->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker('users')->reset(
            [
                'email' => $this->email,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user, string $password) use ($tokens, $sessions): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();
                // A reset often means the old password was lost or leaked, so every token
                // and session of the account ends: sessions on every driver through the new
                // password hash, and here also as rows when they live in the database.
                $tokens->afterPasswordChange($user);
                $sessions->revokeAll($user);

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => __($status),
            ]);
        }

        session()->flash('status', __($status));

        $this->redirect(route('login'), navigate: true);
    }

    public function render(ThemeManager $themes): View
    {
        $theme = $themes->active();

        return view($theme->view('account.auth.reset-password'), [
            'theme' => $theme,
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.auth.reset_title'),
            'theme' => $theme,
        ]);
    }
}
