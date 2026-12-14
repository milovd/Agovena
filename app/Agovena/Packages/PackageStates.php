<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use App\Models\AgovenaExtension;
use App\Models\AgovenaModule;

/**
 * Install state of every Module or every Extension, read with one query. For screens that
 * check many packages at once; a snapshot, so take a new one after installing, enabling or
 * disabling a package.
 *
 * @template TRecord of AgovenaModule|AgovenaExtension
 */
final readonly class PackageStates
{
    /**
     * @param  array<string, TRecord>  $records  Keyed by package id.
     */
    public function __construct(private array $records) {}

    public function isInstalled(string $id): bool
    {
        return isset($this->records[$id]);
    }

    public function isEnabled(string $id): bool
    {
        return ($this->records[$id] ?? null)?->enabled === true;
    }

    /**
     * @return TRecord|null
     */
    public function record(string $id): AgovenaModule|AgovenaExtension|null
    {
        return $this->records[$id] ?? null;
    }
}
