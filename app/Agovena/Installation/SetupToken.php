<?php

declare(strict_types=1);

namespace App\Agovena\Installation;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * One-time setup link for the web installer.
 *
 * The server installer (or `php artisan agovena:setup-link`) creates a random token and keeps only
 * its SHA-256 hash in storage/app/agovena/setup-token.json, never in .env, the database or a log.
 * While that file exists, /install only opens for a browser session that claimed the token: the
 * first valid visit binds the token to that session (a random claim key in the session, its hash in
 * the file), so the same link no longer opens the installer anywhere else. Completing the
 * installation deletes the file.
 *
 * Without the file (manual or upload installation) /install keeps working without a token.
 */
final class SetupToken
{
    public const DEFAULT_HOURS = 24;

    public const MAX_HOURS = 168;

    public const SESSION_KEY = 'agovena.setup_claim';

    /**
     * Creates a new token, replacing any earlier one (and its claim). Returns the plain token, which
     * is shown once and never stored.
     */
    public function create(int $hours = self::DEFAULT_HOURS): string
    {
        $hours = max(1, min(self::MAX_HOURS, $hours));
        $token = bin2hex(random_bytes(24));
        $now = CarbonImmutable::now();

        $this->write([
            'token_hash' => $this->hash($token),
            'created_at' => $now->toIso8601String(),
            'expires_at' => $now->addHours($hours)->toIso8601String(),
            'claim_hash' => null,
            'claimed_at' => null,
        ]);

        return $token;
    }

    /**
     * True while a setup link guards the installer. An unreadable or damaged file also counts, so
     * the installer stays closed until a new link is made.
     */
    public function active(): bool
    {
        return is_file($this->path());
    }

    public function expiresAt(): ?CarbonImmutable
    {
        $record = $this->read();
        if ($record === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($record['expires_at']);
        } catch (Throwable) {
            return null;
        }
    }

    public function claimed(): bool
    {
        return ($this->read()['claim_hash'] ?? null) !== null;
    }

    /**
     * Opens the installer for this session with the token from the link.
     */
    public function claim(string $token, Session $session): SetupTokenResult
    {
        $record = $this->read();
        if ($record === null) {
            return SetupTokenResult::Invalid;
        }

        if ($token === '' || ! hash_equals($record['token_hash'], $this->hash($token))) {
            return SetupTokenResult::Invalid;
        }

        if ($record['claim_hash'] !== null) {
            return $this->sessionHoldsClaim($record, $session)
                ? SetupTokenResult::Valid
                : SetupTokenResult::Claimed;
        }

        $expiresAt = $this->expiresAt();
        if ($expiresAt === null || $expiresAt->isPast()) {
            return SetupTokenResult::Expired;
        }

        $claimKey = bin2hex(random_bytes(32));
        $record['claim_hash'] = $this->hash($claimKey);
        $record['claimed_at'] = CarbonImmutable::now()->toIso8601String();
        $this->write($record);

        $session->put(self::SESSION_KEY, $claimKey);

        return SetupTokenResult::Valid;
    }

    /**
     * Whether this session may use the installer: always without a setup link, otherwise only the
     * session that claimed it.
     */
    public function allows(Session $session): bool
    {
        if (! $this->active()) {
            return true;
        }

        $record = $this->read();

        return $record !== null && $this->sessionHoldsClaim($record, $session);
    }

    public function forget(): void
    {
        $path = $this->path();
        if (is_file($path)) {
            File::delete($path);
        }
    }

    public function path(): string
    {
        return storage_path('app/agovena/setup-token.json');
    }

    /**
     * @param  array{token_hash: string, created_at: string, expires_at: string, claim_hash: string|null, claimed_at: string|null}  $record
     */
    private function sessionHoldsClaim(array $record, Session $session): bool
    {
        $claimKey = $session->get(self::SESSION_KEY);

        return $record['claim_hash'] !== null
            && is_string($claimKey)
            && $claimKey !== ''
            && hash_equals($record['claim_hash'], $this->hash($claimKey));
    }

    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    /**
     * @return array{token_hash: string, created_at: string, expires_at: string, claim_hash: string|null, claimed_at: string|null}|null
     */
    private function read(): ?array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return null;
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        $tokenHash = $decoded['token_hash'] ?? null;
        $createdAt = $decoded['created_at'] ?? null;
        $expiresAt = $decoded['expires_at'] ?? null;
        $claimHash = $decoded['claim_hash'] ?? null;
        $claimedAt = $decoded['claimed_at'] ?? null;

        if (! is_string($tokenHash) || strlen($tokenHash) !== 64 || ! is_string($createdAt) || ! is_string($expiresAt)) {
            return null;
        }

        return [
            'token_hash' => $tokenHash,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'claim_hash' => is_string($claimHash) && strlen($claimHash) === 64 ? $claimHash : null,
            'claimed_at' => is_string($claimedAt) ? $claimedAt : null,
        ];
    }

    /**
     * Writes through a temporary file and a rename, readable by the application user only.
     *
     * @param  array<string, string|null>  $record
     */
    private function write(array $record): void
    {
        $path = $this->path();
        File::ensureDirectoryExists(dirname($path));

        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        File::put($temporary, json_encode($record, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
        @chmod($temporary, 0600);
        File::move($temporary, $path);
    }
}
