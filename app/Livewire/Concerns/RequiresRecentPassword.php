<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait RequiresRecentPassword
{
    private const RECENT_PASSWORD_MAX_ATTEMPTS = 5;

    public bool $showingPasswordConfirmation = false;

    public string $recentPassword = '';

    #[Locked]
    public ?string $pendingPasswordAction = null;

    /** @var array<string, mixed> */
    #[Locked]
    public array $pendingPasswordArgs = [];

    /**
     * @param  array<string, mixed>  $args
     */
    protected function requireRecentPassword(string $action, array $args = []): bool
    {
        if (app(ConfirmsRecentPassword::class)->confirmed()) {
            return true;
        }

        $this->pendingPasswordAction = $action;
        $this->pendingPasswordArgs = $args;
        $this->showingPasswordConfirmation = true;
        $this->recentPassword = '';

        return false;
    }

    public function confirmRecentPassword(): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->validate([
            'recentPassword' => ['required', 'string'],
        ]);

        // A hijacked session must not be able to guess the password that unlocks sensitive actions.
        $throttleKey = 'recent-password:'.$user->getAuthIdentifier();
        if (RateLimiter::tooManyAttempts($throttleKey, self::RECENT_PASSWORD_MAX_ATTEMPTS)) {
            $this->recentPassword = '';
            throw ValidationException::withMessages([
                'recentPassword' => __('admin.security.password_throttled', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        if (! app(ConfirmsRecentPassword::class)->confirm($user, $this->recentPassword)) {
            RateLimiter::hit($throttleKey, 300);
            throw ValidationException::withMessages([
                'recentPassword' => __('admin.security.password_invalid'),
            ]);
        }

        RateLimiter::clear($throttleKey);

        $action = $this->pendingPasswordAction;
        $args = $this->pendingPasswordArgs;
        $this->cancelPasswordConfirmation();

        if (is_string($action) && $action !== '' && $action !== 'confirmRecentPassword' && method_exists($this, $action) && is_callable([$this, $action])) {
            app()->call([$this, $action], $args);
        }
    }

    public function cancelPasswordConfirmation(): void
    {
        $this->showingPasswordConfirmation = false;
        $this->recentPassword = '';
        $this->pendingPasswordAction = null;
        $this->pendingPasswordArgs = [];
        $this->resetValidation('recentPassword');
    }
}
