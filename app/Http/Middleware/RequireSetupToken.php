<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agovena\Installation\SetupToken;
use App\Agovena\Installation\SetupTokenResult;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Keeps /install closed while a setup link exists (see SetupToken): only the browser session that
 * opened the link may run the installer. Without a setup link the installer stays open, as on a
 * manual or upload installation.
 */
final class RequireSetupToken
{
    /** Wrong, expired or already used tokens per IP address before the page answers 429. */
    public const MAX_ATTEMPTS = 10;

    public const DECAY_SECONDS = 900;

    public function __construct(private readonly SetupToken $token) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->token->active()) {
            return $next($request);
        }

        $session = $request->session();
        $plain = $request->query('token');

        if ($this->token->allows($session)) {
            // Drop the token from the address bar, history and Referer once the session holds it.
            return is_string($plain) ? redirect()->route('install') : $next($request);
        }

        if (! is_string($plain) || $plain === '') {
            return $this->refuse(SetupTokenResult::Missing);
        }

        $key = 'agovena-setup-link:'.($request->ip() ?? 'unknown');
        if ($this->tooManyAttempts($key)) {
            return $this->refuse(SetupTokenResult::Throttled);
        }

        $result = $this->token->claim($plain, $session);
        if ($result === SetupTokenResult::Valid) {
            $session->regenerate();

            return redirect()->route('install');
        }

        $this->hit($key);

        return $this->refuse($result);
    }

    private function refuse(SetupTokenResult $reason): Response
    {
        $content = view('installer.setup-link-required', [
            'reason' => $reason->value,
        ])->render();

        $page = view('layouts.installer', [
            'slot' => new HtmlString($content),
            'title' => __('installer.setup_link.title'),
        ])->render();

        $status = $reason === SetupTokenResult::Throttled ? 429 : 403;

        return response($page, $status, [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function tooManyAttempts(string $key): bool
    {
        try {
            return RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS);
        } catch (Throwable $e) {
            // The cache may not be ready this early (no cache table yet). The token itself has 192
            // random bits, so the limit is defence in depth and must not break the page.
            report($e);

            return false;
        }
    }

    private function hit(string $key): void
    {
        try {
            RateLimiter::hit($key, self::DECAY_SECONDS);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
