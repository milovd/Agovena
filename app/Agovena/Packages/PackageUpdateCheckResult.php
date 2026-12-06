<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use Carbon\CarbonImmutable;

/**
 * Outcome of one "check for updates" run for a package kind (or for all kinds).
 */
final readonly class PackageUpdateCheckResult
{
    /**
     * @param  list<string>  $checked  Agovena ids whose source answered
     * @param  list<string>  $failed  Agovena ids whose source could not be reached or read
     * @param  array<string, string>  $updates  Agovena id => newer available version
     */
    public function __construct(
        public CarbonImmutable $checkedAt,
        public array $checked,
        public array $failed,
        public array $updates,
    ) {}

    /** Every checkable package failed, which usually means the server is offline. */
    public function unreachable(): bool
    {
        return $this->failed !== [] && $this->checked === [];
    }

    public function partiallyFailed(): bool
    {
        return $this->failed !== [] && $this->checked !== [];
    }

    /**
     * @return array{checked_at: string, checked: int, failed: int, updates: int}
     */
    public function summary(): array
    {
        return [
            'checked_at' => $this->checkedAt->toIso8601String(),
            'checked' => count($this->checked),
            'failed' => count($this->failed),
            'updates' => count($this->updates),
        ];
    }
}
