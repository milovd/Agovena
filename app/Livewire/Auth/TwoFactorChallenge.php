<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Agovena\Auth\LoginAudit;
use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Auth\TwoFactorThrottle;
use App\Agovena\Theme\ThemeManager;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class TwoFactorChallenge extends Component
{
    public string $code = '';

    public bool $recovery = false;

    public string $recovery_code = '';

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirect(route('customer.account'), navigate: true);

            return;
        }

        if (! session()->has(TotpTwoFactor::SESSION_PENDING_ID)) {
            $this->redirect(route('login'), navigate: true);
        }
    }

    public function authenticate(TotpTwoFactor $totp, TwoFactorThrottle $throttle): void
    {
        $user = $this->pendingUser();
        $ip = request()->ip();

        $seconds = $throttle->availableIn($user, $ip);
        if ($seconds !== null) {
            throw ValidationException::withMessages([
                $this->recovery ? 'recovery_code' : 'code' => __('customer.auth.two_factor.throttle', ['seconds' => $seconds]),
            ]);
        }

        $ok = $this->recovery
            ? $this->consumeRecovery($totp, $user)
            : $totp->verify((string) $user->two_factor_secret, $this->code);

        if (! $ok) {
            $throttle->failed($user, $ip);

            throw ValidationException::withMessages([
                $this->recovery ? 'recovery_code' : 'code' => __('customer.auth.two_factor.invalid'),
            ]);
        }

        $throttle->succeeded($user, $ip);

        $remember = (bool) session()->pull(TotpTwoFactor::SESSION_PENDING_REMEMBER, false);
        $intended = (string) session()->pull(TotpTwoFactor::SESSION_PENDING_INTENDED, '');
        session()->forget(TotpTwoFactor::SESSION_PENDING_ID);

        Auth::login($user, $remember);
        session()->regenerate();
        $totp->markVerified($user);
        app(LoginAudit::class)->succeeded($user, 'two_factor', ['factor' => $this->recovery ? 'recovery' : 'totp']);

        // Authentication can cross from the storefront layout into Admin; reload its assets.
        $this->redirect($this->destination($user, $intended), navigate: false);
    }

    public function useRecovery(): void
    {
        $this->recovery = true;
        $this->code = '';
        $this->resetValidation();
    }

    public function useCode(): void
    {
        $this->recovery = false;
        $this->recovery_code = '';
        $this->resetValidation();
    }

    /** "Not you?": drops the pending sign-in so another account can sign in. */
    public function cancel(): void
    {
        session()->forget([
            TotpTwoFactor::SESSION_PENDING_ID,
            TotpTwoFactor::SESSION_PENDING_REMEMBER,
            TotpTwoFactor::SESSION_PENDING_INTENDED,
        ]);

        $this->redirect(route('login'), navigate: true);
    }

    public function render(ThemeManager $themes): View
    {
        $theme = $themes->active();

        return view($theme->view('account.auth.two-factor-challenge'), [
            'theme' => $theme,
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.auth.two_factor.title'),
            'theme' => $theme,
        ]);
    }

    private function pendingUser(): User
    {
        $id = session(TotpTwoFactor::SESSION_PENDING_ID);
        $user = is_numeric($id) ? User::query()->find((int) $id) : null;
        if (! $user instanceof User || ! $user->hasTwoFactorEnabled()) {
            session()->forget([
                TotpTwoFactor::SESSION_PENDING_ID,
                TotpTwoFactor::SESSION_PENDING_REMEMBER,
                TotpTwoFactor::SESSION_PENDING_INTENDED,
            ]);

            $this->redirect(route('login'), navigate: true);
            throw ValidationException::withMessages([
                'code' => __('customer.auth.two_factor.expired'),
            ]);
        }

        return $user;
    }

    private function consumeRecovery(TotpTwoFactor $totp, User $user): bool
    {
        $consumed = false;

        DB::transaction(function () use ($totp, $user, &$consumed): void {
            $lockedUser = User::query()->lockForUpdate()->find($user->id);
            if (! $lockedUser instanceof User) {
                return;
            }

            $remaining = $totp->consumeRecoveryCode(
                is_array($lockedUser->two_factor_recovery_codes) ? array_values($lockedUser->two_factor_recovery_codes) : null,
                $this->recovery_code,
            );
            if ($remaining === null) {
                return;
            }

            $lockedUser->forceFill(['two_factor_recovery_codes' => $remaining])->save();
            $consumed = true;
        });

        return $consumed;
    }

    private function destination(User $user, string $intended): string
    {
        $default = $user->canAccessAdmin() ? route('admin.dashboard') : route('customer.account');
        if ($intended === '') {
            return $default;
        }

        $path = parse_url($intended, PHP_URL_PATH) ?? $intended;
        $isAdmin = is_string($path) && (str_starts_with($path, '/admin') || str_contains($path, '/admin/'));
        if ($isAdmin && ! $user->canAccessAdmin()) {
            return route('customer.account');
        }

        return $intended;
    }
}
