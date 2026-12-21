<?php

namespace App\Providers;

use App\Agovena\Auth\PasswordPolicy;
use App\Agovena\Database\SqliteConnection;
use App\Agovena\Security\ContentSecurityPolicy;
use App\Agovena\Security\TrustedProxyList;
use App\Agovena\Theme\LivewireScripts;
use App\Agovena\Theme\LivewireScriptsHook;
use App\Agovena\Theme\ViteTags;
use App\Http\Middleware\EnforceAbusePolicy;
use App\Http\Middleware\EnforceStorefrontMaintenance;
use App\Http\Middleware\EnsureCanAccessAdmin;
use App\Http\Middleware\EnsureCustomerEmailIsVerified;
use App\Http\Middleware\EnsurePrivilegedTwoFactor;
use App\Models\PersonalAccessToken;
use Composer\CaBundle\CaBundle;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        $this->app->scoped(ContentSecurityPolicy::class);
        $this->app->scoped(LivewireScripts::class);
        // Before Livewire boots: it wires component hooks once, in its own boot().
        Livewire::componentHook(LivewireScriptsHook::class);

        // SQLite transactions in the configured transaction_mode on PHP 8.3 as well (see SqliteConnection).
        Connection::resolverFor('sqlite', static fn ($connection, string $database, string $prefix, array $config): SqliteConnection => new SqliteConnection($connection, $database, $prefix, $config));
    }

    public function boot(): void
    {
        config(['livewire.csp_safe' => true]);

        // `<script @cspNonce>`: the script nonce of the response, for Themes, Modules and Extensions.
        Blade::directive('cspNonce', static fn (): string => '<?php echo \\'.ContentSecurityPolicy::class.'::nonceAttribute(); ?>');

        // Livewire's script (with Alpine) only on pages that need it, else the Alpine bundle (see LivewireScripts).
        Blade::directive('livewireScriptsWhenNeeded', static fn (): string => '<?php echo app(\\'.LivewireScripts::class.'::class)->render(); ?>');
        Blade::directive('withoutLivewireScripts', static fn (): string => '<?php app(\\'.LivewireScripts::class.'::class)->markStatic($__livewire ?? null); ?>');
        Blade::directive('requireLivewireScripts', static fn (): string => '<?php app(\\'.LivewireScripts::class.'::class)->require(); ?>');

        // After the environment and config are loaded, so TRUSTED_PROXIES in .env or a cached config counts.
        TrustedProxyList::apply();

        ViteTags::withoutStylePreload();

        // One password policy for every place that sets a password (see PasswordPolicy).
        Password::defaults(static fn (): Password => PasswordPolicy::rule());

        // Livewire update requests only re-run route middleware listed here. Without
        // these, a suspended account, revoked Admin access, a lapsed privileged 2FA
        // session or an unverified customer email would not stop components that are
        // already open in a browser tab.
        Livewire::addPersistentMiddleware([
            EnforceAbusePolicy::class,
            EnsureCanAccessAdmin::class,
            EnsurePrivilegedTwoFactor::class,
            EnsureCustomerEmailIsVerified::class,
            EnforceStorefrontMaintenance::class,
        ]);

        // WinGet/XAMPP PHP often ships without curl.cainfo; Composer's Mozilla
        // CA bundle keeps outbound HTTPS (Frankfurter, vatnode, etc.) verifiable.
        if (! $this->app->runningUnitTests()) {
            Http::globalOptions([
                'verify' => CaBundle::getSystemCaRootBundlePath(),
            ]);
        }

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('api-catalog', function (Request $request) {
            return Limit::perMinute(120)->by((string) $request->ip());
        });

        RateLimiter::for('api-auth', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by($request->ip().'|'.$email);
        });

        RateLimiter::for('api-admin', function (Request $request) {
            return Limit::perMinute(240)->by('admin|'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('api-sensitive', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('checkout', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('agovena.security.checkout_page_limit_per_minute', 10)))
                ->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('oauth', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->ip());
        });
    }
}
