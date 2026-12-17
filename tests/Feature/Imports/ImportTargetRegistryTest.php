<?php

declare(strict_types=1);

use App\Agovena\Imports\Contracts\ImportTarget;
use App\Agovena\Imports\ImportAdapterRegistry;
use App\Agovena\Imports\ImportCandidate;
use App\Agovena\Imports\ImportExecutor;
use App\Agovena\Imports\ImportReferences;
use App\Agovena\Imports\ImportRollback;
use App\Agovena\Imports\ImportTargets;
use App\Agovena\Modules\Compatibility\LegacyModuleContributions;
use App\Models\ImportRun;
use App\Models\User;

/**
 * A target that records what Core asks of it. create() resolves the candidate's customer
 * through the references, so the test sees the shared mapping rules at work.
 */
final class RecordingImportTarget implements ImportTarget
{
    /** @var list<string> */
    public array $created = [];

    /** @var list<int> */
    public array $rolledBack = [];

    /** @param list<string> $entities */
    public function __construct(
        private readonly string $moduleId,
        private readonly array $entities,
        private readonly string $modelType = 'Acme\\Records\\Record',
    ) {}

    public function moduleId(): string
    {
        return $this->moduleId;
    }

    public function entities(): array
    {
        return $this->entities;
    }

    public function create(ImportCandidate $candidate, ImportReferences $references): array
    {
        $customer = $references->customer($candidate);
        $this->created[] = $candidate->externalId.' for '.$customer->email;

        /** @var class-string $type */
        $type = $this->modelType;

        return [$type, 4200 + count($this->created)];
    }

    public function rollsBack(string $modelType): bool
    {
        return $modelType === $this->modelType;
    }

    public function rollback(string $modelType, int $id): void
    {
        $this->rolledBack[] = $id;
    }
}

function importWithTargets(ImportTargets $targets, string $entity, string $csv): ImportRun
{
    app()->instance(ImportTargets::class, $targets);
    $path = tempnam(sys_get_temp_dir(), 'agovena-import-target-');
    file_put_contents($path, $csv);
    try {
        return app(ImportExecutor::class)->run($path, app(ImportAdapterRegistry::class)->for('csv', $entity), 'csv');
    } finally {
        unlink($path);
    }
}

test('a fallback target answers only until a target for its Module registers', function () {
    $targets = new ImportTargets;
    $fallback = new RecordingImportTarget('provisioning', ['service_instance', 'service'], 'Legacy\\Service');
    $targets->registerFallback($fallback);

    expect($targets->forEntity('service'))->toBe($fallback)
        ->and($targets->forModelType('Legacy\\Service'))->toBe($fallback)
        ->and($targets->hasTargetFor('provisioning'))->toBeFalse();

    $native = new RecordingImportTarget('provisioning', ['service_instance', 'service'], 'Native\\Service');
    $targets->register($native);

    expect($targets->hasTargetFor('provisioning'))->toBeTrue()
        ->and($targets->forEntity('service_instance'))->toBe($native)
        ->and($targets->forEntity('service'))->toBe($native)
        ->and($targets->forModelType('Native\\Service'))->toBe($native)
        ->and($targets->forModelType('Legacy\\Service'))->toBeNull()
        ->and($targets->forEntity('domain'))->toBeNull();
});

test('the first registered target wins an entity, ahead of fallbacks of other Modules', function () {
    $targets = new ImportTargets;
    $fallback = new RecordingImportTarget('provisioning', ['service']);
    $first = new RecordingImportTarget('acme', ['service']);
    $second = new RecordingImportTarget('other', ['service']);
    $targets->registerFallback($fallback);
    $targets->register($first);
    $targets->register($second);

    expect($targets->forEntity('service'))->toBe($first)
        ->and($targets->forModelType('Acme\\Records\\Record'))->toBe($first);
});

test('a registered target imports and rolls back its entity with the shared reference rules', function () {
    $customers = importWithTargets(new ImportTargets, 'customer', "external_id,email,name\nC-TARGET,target@example.test,Target Customer\n");
    $targets = new ImportTargets;
    $target = new RecordingImportTarget('acme', ['service_instance', 'service']);
    $targets->register($target);

    $run = importWithTargets($targets, 'service_instance', "external_id,customer_external_id\nS-1,C-TARGET\nS-2,C-MISSING\nS-3,other:C-TARGET\n");

    expect($customers->errors)->toBe(0)
        ->and($target->created)->toBe(['csv:S-1 for target@example.test'])
        ->and($run->errors)->toBe(2)
        ->and($run->rows()->where('status', 'failed')->pluck('error')->all())->toBe([
            'Imported dependency mapping is unavailable.',
            'Imported dependency source does not match the current import.',
        ])
        ->and($run->rows()->where('status', 'imported')->first(['imported_model_type', 'imported_model_id'])?->toArray())
        ->toBe(['imported_model_type' => 'Acme\\Records\\Record', 'imported_model_id' => 4201]);

    $rolledBack = app(ImportRollback::class)->handle($run);

    expect($rolledBack->status)->toBe('rolled_back')
        ->and($target->rolledBack)->toBe([4201]);
});

test('a target cannot take over a Core entity', function () {
    $targets = new ImportTargets;
    $target = new RecordingImportTarget('acme', ['customer']);
    $targets->register($target);

    $run = importWithTargets($targets, 'customer', "external_id,email,name\nC-CORE,core@example.test,Core Customer\n");

    expect($run->errors)->toBe(0)
        ->and($target->created)->toBe([])
        ->and(User::query()->where('email', 'core@example.test')->exists())->toBeTrue();
});

test('an entity without a target is refused and a model type without one is not rolled back', function () {
    importWithTargets(new ImportTargets, 'customer', "external_id,email,name\nC-NONE,none@example.test,No Target\n");
    $run = importWithTargets(new ImportTargets, 'service_instance', "external_id,customer_external_id\nS-NONE,C-NONE\n");

    expect($run->errors)->toBe(1)
        ->and($run->rows()->where('status', 'failed')->value('error'))->toBe('This entity requires a dedicated dependency mapping.');

    $targets = new ImportTargets;
    $targets->register(new RecordingImportTarget('acme', ['service_instance']));
    $imported = importWithTargets($targets, 'service_instance', "external_id,customer_external_id\nS-ORPHAN,C-NONE\n");
    app()->instance(ImportTargets::class, new ImportTargets);

    expect(fn () => app(ImportRollback::class)->handle($imported))
        ->toThrow(RuntimeException::class, 'Import rollback encountered an unsupported model type.');
});

test('core registers the legacy provisioning import target as a fallback', function () {
    $targets = new ImportTargets;
    LegacyModuleContributions::registerImportTargets($targets);

    expect($targets->hasTargetFor('provisioning'))->toBeFalse()
        ->and($targets->forEntity('service_instance')?->moduleId())->toBe('provisioning')
        ->and($targets->forEntity('service')?->moduleId())->toBe('provisioning');
});

test('provisioning registers its own import target and the fallback steps aside', function () {
    skipWhenModuleOlderThan('provisioning', '1.1.6', 'native import target');
    installAndEnableModules(['provisioning']);

    $targets = app(ImportTargets::class);
    // From Provisioning 1.3.0 the target can also roll back imports from other platforms.
    $nativeClass = moduleIsAtLeast('provisioning', '1.3.0')
        ? 'Agovena\\Modules\\Provisioning\\Contributions\\ProvisioningSourceImportTarget'
        : 'Agovena\\Modules\\Provisioning\\Contributions\\ProvisioningImportTarget';

    expect($targets->hasTargetFor('provisioning'))->toBeTrue()
        ->and($targets->forEntity('service_instance'))->toBeInstanceOf($nativeClass)
        ->and($targets->forEntity('service'))->toBeInstanceOf($nativeClass)
        ->and($targets->forModelType('Agovena\\Modules\\Provisioning\\Models\\ServiceInstance'))->toBeInstanceOf($nativeClass);
});
