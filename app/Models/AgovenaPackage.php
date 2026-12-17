<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PackageKind;
use App\Enums\PackageLockBasis;
use App\Enums\PackageSourceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Merchant-installed Module or Extension package (Composer/VCS/path). Bundled first-party packages may have no row.
 *
 * @property int $id
 * @property PackageKind $kind
 * @property string $agovena_id
 * @property string|null $composer_name
 * @property PackageSourceType $source_type
 * @property string|null $source_locator
 * @property string $version_constraint
 * @property string|null $installed_version
 * @property string|null $available_version
 * @property string|null $install_path
 * @property bool $is_bundled
 * @property PackageLockBasis|null $lock_basis what the package lock was recorded from
 * @property string|null $source_commit package repository commit the installed files came from
 * @property string|null $tree_sha256 sha256 over the installed file tree (PackageTreeHash)
 * @property Carbon|null $locked_at
 */
#[Fillable([
    'kind',
    'agovena_id',
    'composer_name',
    'source_type',
    'source_locator',
    'version_constraint',
    'installed_version',
    'available_version',
    'install_path',
    'is_bundled',
    'lock_basis',
    'source_commit',
    'tree_sha256',
    'locked_at',
])]
class AgovenaPackage extends Model
{
    protected $table = 'agovena_packages';

    protected function casts(): array
    {
        return [
            'kind' => PackageKind::class,
            'source_type' => PackageSourceType::class,
            'is_bundled' => 'boolean',
            'lock_basis' => PackageLockBasis::class,
            'locked_at' => 'datetime',
        ];
    }
}
