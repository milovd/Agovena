<?php

declare(strict_types=1);

namespace App\Agovena\Auth\OAuth;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Validation\ValidationException;

final class OAuthStateStore
{
    private const TTL_SECONDS = 600;

    /** @var list<string> */
    private const PROVIDERS = ['google', 'discord'];

    public function __construct(
        private readonly Repository $cache,
    ) {}

    /** @return array{state: string, nonce: string} */
    public function issueWithNonce(string $provider, string $redirect, string $sessionId): array
    {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, self::PROVIDERS, true)) {
            throw ValidationException::withMessages(['provider' => 'The OAuth provider is not supported.']);
        }

        if (! $this->isSafeRedirect($redirect)) {
            throw ValidationException::withMessages(['redirect' => 'The OAuth redirect is not allowed.']);
        }

        if (trim($sessionId) === '') {
            throw ValidationException::withMessages(['provider' => 'The OAuth session is invalid.']);
        }

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $this->cache->put($this->key($provider, $state), [
            'redirect' => $redirect,
            'nonce' => $nonce,
            'session_hash' => hash('sha256', $sessionId),
        ], self::TTL_SECONDS);

        return ['state' => $state, 'nonce' => $nonce];
    }

    public function issue(string $provider, string $redirect, string $sessionId): string
    {
        return $this->issueWithNonce($provider, $redirect, $sessionId)['state'];
    }

    /** @return array{redirect: string, nonce: string}|null */
    public function consumePayload(string $provider, string $state, string $sessionId): ?array
    {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, self::PROVIDERS, true) || ! preg_match('/^[a-f0-9]{64}$/', $state) || trim($sessionId) === '') {
            return null;
        }

        $payload = $this->cache->get($this->key($provider, $state));

        if (! is_array($payload)
            || ! is_string($payload['redirect'] ?? null)
            || ! is_string($payload['nonce'] ?? null)
            || ! is_string($payload['session_hash'] ?? null)
        ) {
            return null;
        }

        if (! $this->isSafeRedirect($payload['redirect']) || ! hash_equals($payload['session_hash'], hash('sha256', $sessionId))) {
            return null;
        }

        $this->cache->forget($this->key($provider, $state));

        return ['redirect' => $payload['redirect'], 'nonce' => $payload['nonce']];
    }

    public function consume(string $provider, string $state, string $sessionId): ?string
    {
        return $this->consumePayload($provider, $state, $sessionId)['redirect'] ?? null;
    }

    private function key(string $provider, string $state): string
    {
        return 'agovena.oauth.state.'.hash('sha256', $provider.':'.$state);
    }

    private function isSafeRedirect(string $redirect): bool
    {
        return str_starts_with($redirect, '/')
            && ! str_starts_with($redirect, '//')
            && ! str_contains($redirect, '\\')
            && ! str_contains($redirect, '%')
            && preg_match('/[\x00-\x1F\x7F]/', $redirect) !== 1;
    }
}
