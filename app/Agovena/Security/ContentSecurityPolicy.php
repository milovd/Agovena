<?php

declare(strict_types=1);

namespace App\Agovena\Security;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * The Content-Security-Policy of the current response: its script nonce and the extra sources
 * a Module or Extension needs for the page it renders (a payment provider's SDK, for example).
 *
 * SecurityHeaders starts a fresh policy for every web and API request and writes the header
 * after the response is built, so sources added while rendering count for that response only.
 *
 * Contract for Themes, Modules and Extensions:
 * - every inline or external <script> prints the nonce: `<script @cspNonce>` in Blade, or
 *   `nonce="{{ Vite::cspNonce() }}"` in packages that also support Core releases before 0.1.0;
 * - inline event handlers (onclick, onchange and other on* attributes) cannot carry a nonce and
 *   are blocked: bind the event in a script or an Alpine directive instead;
 * - a page that needs a third-party origin calls allow() while it renders.
 */
final class ContentSecurityPolicy
{
    /** Directives a package may extend. default-src, frame-ancestors, form-action and base-uri stay Core's. */
    public const EXTENSIBLE_DIRECTIVES = ['script-src', 'connect-src', 'frame-src', 'img-src', 'style-src', 'font-src'];

    /** @var array<string, list<string>> */
    private array $sources = [];

    /** Start the policy of a new request: a fresh nonce and no extra sources. */
    public function beginRequest(): string
    {
        $this->sources = [];

        return Vite::useCspNonce();
    }

    /** The script nonce of the current response, or null outside a request that sends the header. */
    public function nonce(): ?string
    {
        return Vite::cspNonce();
    }

    /** The nonce attribute for a script tag, or nothing when this response has no nonce. */
    public static function nonceAttribute(): HtmlString
    {
        $nonce = Vite::cspNonce();

        return new HtmlString($nonce === null ? '' : 'nonce="'.e($nonce).'"');
    }

    /**
     * Allow https origins for one directive of the current response.
     *
     * Only https host sources are accepted (an optional "*." label and port, and a path), so a
     * package cannot add keywords such as 'unsafe-inline', schemes such as data:, or a wildcard.
     *
     * @throws InvalidArgumentException for an unknown directive or a source outside that grammar
     */
    public function allow(string $directive, string ...$sources): void
    {
        if (! in_array($directive, self::EXTENSIBLE_DIRECTIVES, true)) {
            throw new InvalidArgumentException("The {$directive} directive cannot be extended.");
        }

        foreach ($sources as $source) {
            if (preg_match('#\Ahttps://(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+(:[0-9]{1,5})?(/[A-Za-z0-9._~/-]*)?\z#i', $source) !== 1) {
                throw new InvalidArgumentException('A Content-Security-Policy source must be an https origin.');
            }

            if (! in_array($source, $this->sources[$directive] ?? [], true)) {
                $this->sources[$directive][] = $source;
            }
        }
    }

    /** @return list<string> */
    public function sources(string $directive): array
    {
        return $this->sources[$directive] ?? [];
    }
}
