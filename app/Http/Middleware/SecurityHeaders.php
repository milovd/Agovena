<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agovena\Security\ContentSecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('agovena.security.headers.enabled', true)) {
            return $next($request);
        }

        // Before the response renders, so views print this request's nonce and packages can add sources.
        $policy = app(ContentSecurityPolicy::class);
        $nonce = $policy->beginRequest();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // The customizer frames its own draft preview; nothing else may be framed.
        $framedPreview = $request->attributes->get(ApplyThemePreview::ATTRIBUTE) === true;
        $response->headers->set('X-Frame-Options', $framedPreview ? 'SAMEORIGIN' : (string) config('agovena.security.headers.frame', 'DENY'));
        $response->headers->set('Referrer-Policy', (string) config('agovena.security.headers.referrer', 'strict-origin-when-cross-origin'));
        $paymentPolicy = $request->routeIs('paddle.checkout')
            ? 'payment=(self "https://buy.paddle.com" "https://sandbox-buy.paddle.com")'
            : 'payment=()';
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), '.$paymentPolicy);
        $response->headers->set('X-DNS-Prefetch-Control', 'off');
        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($request, $policy, $nonce));

        if ((bool) config('agovena.security.headers.hsts', true) && $request->isSecure()) {
            $maxAge = max(0, (int) config('agovena.security.headers.hsts_max_age', 31536000));
            $response->headers->set('Strict-Transport-Security', 'max-age='.$maxAge.'; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request, ContentSecurityPolicy $policy, string $nonce): string
    {
        $override = config('agovena.security.headers.csp');
        if (is_string($override) && $override !== '') {
            // An operator policy can opt in to the nonce of the response with a {nonce} placeholder.
            return str_replace('{nonce}', $nonce, $override);
        }

        // Scripts run by nonce: an injected inline script or on* attribute has none and is blocked.
        // 'unsafe-inline' stays out, because browsers that know nonces ignore it anyway and older
        // ones would run any injected script. The opt out exists for Themes not yet updated.
        $script = (bool) config('agovena.security.headers.csp_script_nonce', true)
            ? "'self' 'nonce-{$nonce}'"
            : "'self' 'unsafe-inline'";
        // Styles keep 'unsafe-inline': Livewire, Alpine (x-show, x-transition), the editors and
        // many views set style attributes, which a nonce cannot cover, and a nonce in style-src
        // would make browsers ignore 'unsafe-inline'. Inline styles cannot run code.
        $style = "'self' 'unsafe-inline' https://fonts.googleapis.com";
        $font = "'self' https://fonts.gstatic.com data:";
        $img = "'self' data: blob: https:";
        $connect = "'self'";
        $paddleCheckout = $request->routeIs('paddle.checkout');

        if ($paddleCheckout) {
            $script .= ' https://cdn.paddle.com';
            $connect .= ' https://*.paddle.com';
        }

        if (app()->environment('local') && (bool) config('app.debug')) {
            $vite = $this->viteDevOrigins();
            $script .= ' '.$vite;
            $style .= ' '.$vite;
            // In dev the theme fonts are served by Vite, not by the app origin.
            $font .= ' '.$vite;
            $connect .= ' '.$vite;
        }

        $frame = $paddleCheckout ? ['https://*.paddle.com'] : [];

        $script .= $this->extraSources($policy, 'script-src');
        $style .= $this->extraSources($policy, 'style-src');
        $font .= $this->extraSources($policy, 'font-src');
        $img .= $this->extraSources($policy, 'img-src');
        $connect .= $this->extraSources($policy, 'connect-src');
        $frame = array_values(array_unique([...$frame, ...$policy->sources('frame-src')]));

        $directives = [
            "default-src 'self'",
            'script-src '.$script,
            'style-src '.$style,
            'font-src '.$font,
            'img-src '.$img,
            'connect-src '.$connect,
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            $request->attributes->get(ApplyThemePreview::ATTRIBUTE) === true ? "frame-ancestors 'self'" : "frame-ancestors 'none'",
        ];

        if ($frame !== []) {
            // Same-origin frames (Customizer preview, invoice preview) keep working next to the provider's.
            $directives[] = "frame-src 'self' ".implode(' ', $frame);
        }

        if ($request->isSecure()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    private function extraSources(ContentSecurityPolicy $policy, string $directive): string
    {
        $sources = $policy->sources($directive);

        return $sources === [] ? '' : ' '.implode(' ', $sources);
    }

    private function viteDevOrigins(): string
    {
        // CSP host-source grammar has no IPv6 literals, so "[::1]" is left out: browsers reject it.
        $origins = [
            'http://localhost:5173',
            'http://127.0.0.1:5173',
            'ws://localhost:5173',
            'ws://127.0.0.1:5173',
        ];

        $hot = public_path('hot');
        if (is_file($hot)) {
            $origin = $this->cspOrigin(trim((string) file_get_contents($hot)));
            if ($origin !== null) {
                $origins[] = $origin;
                $origins[] = (string) preg_replace('#^http#i', 'ws', $origin);
            }
        }

        return implode(' ', array_unique($origins));
    }

    /** Reduces a dev server URL to a CSP-valid "scheme://host[:port]", or null when it cannot be one. */
    private function cspOrigin(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || preg_match('/\A[A-Za-z0-9.-]+\z/', $host) !== 1) {
            return null;
        }

        return $scheme.'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
