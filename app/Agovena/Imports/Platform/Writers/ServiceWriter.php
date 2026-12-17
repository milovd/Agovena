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
 * Services belong to the Module that owns them (Provisioning's service instances), so this
 * writer hands them to that Module's ImportTarget. Without the Module the services are skipped
 * and reported. A service keeps its status and the reference its source used for the remote
 * server; the import never provisions or contacts a provider.
 */
final class ServiceWriter implements RecordWriter
{
    public function __construct(
        private readonly ImportTargets $targets,
        private readonly ImportReferences $references,
        private readonly ModuleManager $modules,
    ) {}

    public function entity(): string
    {
        return 'service';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $target = $this->targets->forEntity('service');
        if ($target === null || ! $this->modules->isEnabled($target->moduleId())) {
            throw new SkippedRecord('service_module_unavailable');
        }

        $data = $record->data;
        $meta = RecordValues::map($data, 'meta');
        $payload = [
            'customer_external_id' => $this->reference($data, 'customer'),
            'order_external_id' => $this->reference($data, 'order'),
            'product_external_id' => $this->reference($data, 'product'),
            'subscription_external_id' => $this->reference($data, 'subscription'),
            'number' => RecordValues::string($data, 'number', 'Service number', 64),
            'status' => RecordValues::string($data, 'status', 'Service status', 32),
            'provider_key' => null,
            'external_ref' => RecordValues::optionalString($data, 'external_ref'),
            'meta_json' => $meta === [] ? null : json_encode($meta, JSON_THROW_ON_ERROR),
            'created_at' => RecordValues::optionalString($data, 'created_at', 64),
            'activated_at' => RecordValues::optionalString($data, 'activated_at', 64),
            'suspended_at' => RecordValues::optionalString($data, 'suspended_at', 64),
            'terminated_at' => RecordValues::optionalString($data, 'terminated_at', 64),
        ];

        try {
            [$modelType, $modelId] = $target->create(
                new ImportCandidate('service', $context->externalId($record->id), $payload),
                $this->references,
            );
        } catch (InvalidArgumentException $exception) {
            if (str_contains($exception->getMessage(), 'number already exists')) {
                throw new ImportConflict('service_number', $exception->getMessage());
            }

            throw $exception;
        }

        return new WrittenRecord($modelType, $modelId);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $target = $this->targets->forModelType($modelType);
        if ($target === null) {
            throw new RuntimeException('The Module that owns imported services is not available, so they cannot be rolled back.');
        }
        if ($target instanceof RollsBackSourceImports) {
            $target->rollbackSourceImport($modelType, $modelId, $importedAt);

            return;
        }

        $target->rollback($modelType, $modelId);
    }

    /**
     * A reference in the namespaced form ImportReferences resolves for Module targets.
     *
     * @param  array<string, mixed>  $data
     */
    private function reference(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
