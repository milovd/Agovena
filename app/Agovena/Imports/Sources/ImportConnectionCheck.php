<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Sources;

/**
 * The result of testing a source connection. Messages are translated and never contain the
 * connection details.
 */
final readonly class ImportConnectionCheck
{
    /**
     * @param  array<string, int>  $counts  records found per entity
     * @param  list<string>  $warnings  translated warnings, for example a user that may write
     */
    public function __construct(
        public bool $ok,
        public string $message,
        public ?string $sourceVersion = null,
        public array $counts = [],
        public array $warnings = [],
    ) {}

    /** @param  list<string>  $warnings */
    public static function failed(string $message, array $warnings = []): self
    {
        return new self(false, $message, warnings: $warnings);
    }

    /**
     * @return array{ok: bool, message: string, source_version: ?string, counts: array<string, int>, warnings: list<string>}
     */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'message' => $this->message,
            'source_version' => $this->sourceVersion,
            'counts' => $this->counts,
            'warnings' => $this->warnings,
        ];
    }
}
