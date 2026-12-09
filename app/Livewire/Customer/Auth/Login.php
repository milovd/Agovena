<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Auth;

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Auth\LoginAudit;
use App\Agovena\Auth\LoginThrottle;
use App\Agovena\Auth\OAuth\OAuthProviderAvailability;
use App\Agovena\Auth\OAuth\OAuthProviderRegistry;
use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Customer\CustomerRegistration;
use App\Agovena\Theme\ThemeManager;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function mount(): void
    {
        if (session()->has(TotpTwoFactor::SESSION_PENDING_ID)) {
            $this->redirect(route('two-factor.challenge'), navigate: true);

            return;
        }

        if (Auth::check()) {
            $this->redirect($this->destination(Auth::user()), navigate: false);
        }
    }

    public function login(): void
    {
        $credentials = $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $throttle = app(LoginThrottle::class);
        $ip = request()->ip();
        $wait = $throttle->availableIn($credentials['email'], $ip);
        if ($wait !== null) {
            throw ValidationException::withMessages([
                'email' => __('customer.auth.throttle', ['seconds' => $wait]),
            ]);
        }

        if (! Auth::attempt(
            ['email' => $credentials['email'], 'password' => $credentials['password']],
            $credentials['remember'],
        )) {
            $audit = app(LoginAudit::class);
            $audit->failed($credentials['email'], 'web');
            $tripped = $throttle->failed($credentials['email'], $ip);
            if ($tripped !== []) {
                $audit->lockedOut($credentials['email'], 'web', $tripped);
            }

            throw ValidationException::withMessages([
                'email' => __('customer.auth.failed'),
            ]);
        }

        $throttle->succeeded($credentials['email'], $ip);
        app(ConfirmsRecentPassword::class)->forget();
        session()->regenerate();

        $user = Auth::user();
        session([
            TotpTwoFactor::SESSION_PRIVILEGED_AT_LOGIN => $user instanceof User && $user->canAccessAdmin(),
        ]);

        if ($user instanceof User && $user->hasTwoFactorEnabled()) {
            $intended = (string) (session()->pull('url.intended') ?: '');
            app(ConfirmsRecentPassword::class)->forget();
            Auth::logout();
            session([
                TotpTwoFactor::SESSION_PENDING_ID => $user->id,
                TotpTwoFactor::SESSION_PENDING_REMEMBER => $this->remember,
                TotpTwoFactor::SESSION_PENDING_INTENDED => $intended,
            ]);
            $this->redirect(route('two-factor.challenge'), navigate: true);

            return;
        }

        if ($user instanceof User) {
            app(LoginAudit::class)->succeeded($user, 'password');
        }

        // Authentication can cross from the storefront layout into Admin; reload its assets.
        $this->redirect($this->destination($user), navigate: false);
    }

    public function render(
        ThemeManager $themes,
        CustomerRegistration $registration,
        OAuthProviderRegistry $providers,
        OAuthProviderAvailability $availability,
    ): View {
        $theme = $themes->active();
        $oauthProviders = array_values(array_filter(
            $providers->all(),
            static function ($provider) use ($availability): bool {
                $config = config('services.oauth.'.$provider->id, []);

                return $availability->enabled($provider)
                    && is_array($config)
                    && (string) ($config['client_id'] ?? '') !== '';
            },
        ));

        return view($theme->view('account.auth.login'), [
            'theme' => $theme,
            'registrationEnabled' => $registration->allowsRegistration(),
            'oauthProviders' => $oauthProviders,
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.auth.login_title'),
            'theme' => $theme,
        ]);
    }

    private function destination(mixed $user): string
    {
        $default = route('customer.account');
        $intended = (string) (session()->pull('url.intended') ?: $default);

        if (! $user instanceof User) {
            return $default;
        }

        if ($this->isAdminUrl($intended)) {
            return $user->canAccessAdmin() ? $intended : $default;
        }

        return $intended !== '' ? $intended : $default;
    }

    private function isAdminUrl(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH) ?? $url;

        return is_string($path) && (str_starts_with($path, '/admin') || str_contains($path, '/admin/'));
    }
}
