<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

use Carbon\CarbonImmutable;

/**
 * Everything a writer needs besides the record: the source, the merchant's mapping choices,
 * the store's base currency and the references resolved so far.
 */
final readonly class WriteContext
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $source,
        public array $options,
        public string $baseCurrency,
        public SourceReferences $references,
        public CarbonImmutable $startedAt,
        public bool $dryRun,
    ) {}

    /** The merchant's choice for one mapping option. */
    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }

    /** The source-namespaced identifier stored on import rows. */
    public function externalId(string $id): string
    {
        return $this->source.':'.$id;
    }
}
