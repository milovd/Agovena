<?php

declare(strict_types=1);

namespace App\Agovena\Audit;

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Enums\PackageKind;
use Illuminate\Database\Eloquent\Model;

/**
 * One shape for every package lifecycle audit entry (package.installed, package.enabled, ...), so
 * the audit log can be searched by package id, kind and version whichever screen or command acted.
 */
final class PackageAuditTrail
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ModuleManager $modules,
        private readonly ExtensionManager $extensions,
    ) {}

    /**
     * @param  array<string, mixed>  $properties
     * @param  string|null  $version  Defaults to the version of the package manifest on disk.
     */
    public function record(
        string $action,
        PackageKind $kind,
        string $packageId,
        ?Model $subject = null,
        array $properties = [],
        ?string $version = null,
    ): void {
        $this->audit->log($action, $subject, [
            'package' => $packageId,
            'kind' => $kind->value,
            'version' => $version ?? $this->manifestVersion($kind, $packageId),
            ...$properties,
        ]);
    }

    private function manifestVersion(PackageKind $kind, string $packageId): ?string
    {
        return $kind === PackageKind::Module
            ? $this->modules->manifest($packageId)?->version
            : $this->extensions->manifest($packageId)?->version;
    }
}
