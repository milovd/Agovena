<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Sources;

use App\Agovena\Extensions\Contracts\ClearsRuntimeRegistry;
use App\Agovena\Imports\Contracts\ImportSource;

/**
 * The import sources enabled Extensions register. Cleared when Extensions are rebuilt, so a
 * disabled importer disappears from Admin.
 */
final class ImportSources implements ClearsRuntimeRegistry
{
    /** @var array<string, ImportSource> */
    private array $sources = [];

    public function register(ImportSource $source): void
    {
        $id = $source->id();
        if (preg_match('/\A[a-z0-9_]{2,32}\z/', $id) !== 1 || $id === 'csv') {
            throw new \InvalidArgumentException('Import source ids are 2 to 32 lowercase letters, digits or underscores.');
        }

        $this->sources[$id] ??= $source;
    }

    public function get(string $id): ?ImportSource
    {
        return $this->sources[$id] ?? null;
    }

    /** @return list<ImportSource> */
    public function all(): array
    {
        return array_values($this->sources);
    }

    public function clear(): void
    {
        $this->sources = [];
    }
}
