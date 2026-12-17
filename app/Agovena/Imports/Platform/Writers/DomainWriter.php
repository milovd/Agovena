<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Imports\Contracts\RollsBackSourceImports;
use App\Agovena\Imports\ImportCandidate;
use App\Agovena\Imports\ImportReferences;
use App\Agovena\Imports\ImportTargets;
use App\Agovena\Imports\Platform\ImportConflict;
use App\Agovena\Imports\Platform\SkippedRecord;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Agovena\Modules\ModuleManager;
use DateTimeInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Domains belong to the Module that owns domain registrations, so this writer hands them to
 * that Module's ImportTarget, like services. Without the Module (or with a Domains version that
 * has no import target) the domains are skipped and reported. A domain keeps its status and
 * dates; the import never contacts a registrar and links no registrar to it.
 */
final class DomainWriter implements RecordWriter
{
    public function __construct(
        private readonly ImportTargets $targets,
        private readonly ImportReferences $references,
        private readonly ModuleManager $modules,
    ) {}

    public function entity(): string
    {
        return 'domain';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $target = $this->targets->forEntity('domain');
        if ($target === null || ! $this->modules->isEnabled($target->moduleId())) {
            throw new SkippedRecord('domain_module_unavailable');
        }

        $data = $record->data;
        $meta = RecordValues::map($data, 'meta');
        $autoRenew = RecordValues::bool($data, 'auto_renew', false);
        $payload = [
            'customer_external_id' => $this->reference($data, 'customer'),
            'order_external_id' => $this->reference($data, 'order'),
            'product_external_id' => $this->reference($data, 'product'),
            'number' => RecordValues::string($data, 'number', 'Domain number', 32),
            'domain_name' => strtolower(RecordValues::string($data, 'domain', 'Domain name', 253)),
            'status' => RecordValues::string($data, 'status', 'Domain status', 32),
            'auto_renew' => $autoRenew ? '1' : '0',
            'meta_json' => $meta === [] ? null : json_encode($meta, JSON_THROW_ON_ERROR),
            'registered_at' => RecordValues::optionalString($data, 'registered_at', 64),
            'expires_at' => RecordValues::optionalString($data, 'expires_at', 64),
            'created_at' => RecordValues::optionalString($data, 'created_at', 64),
        ];

        try {
            [$modelType, $modelId] = $target->create(
                new ImportCandidate('domain', $context->externalId($record->id), $payload),
                $this->references,
            );
        } catch (InvalidArgumentException $exception) {
            if (str_contains($exception->getMessage(), 'number already exists')) {
                throw new ImportConflict('domain_number', $exception->getMessage());
            }
            if (str_contains($exception->getMessage(), 'domain already exists')) {
                throw new ImportConflict('domain_name', $exception->getMessage());
            }

            throw $exception;
        }

        return new WrittenRecord($modelType, $modelId);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $target = $this->targets->forModelType($modelType);
        if (! $target instanceof RollsBackSourceImports) {
            throw new RuntimeException('The Module that owns imported domains is not available, so they cannot be rolled back.');
        }

        $target->rollbackSourceImport($modelType, $modelId, $importedAt);
    }

    /** @param  array<string, mixed>  $data */
    private function reference(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
