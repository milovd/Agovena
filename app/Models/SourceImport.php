<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An import from another platform, from entering the connection to the report and rollback.
 *
 * @property array<string, string>|null $connection_details
 * @property Carbon|null $connection_expires_at
 * @property Carbon|null $previewed_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $rolled_back_at
 * @property array<string, mixed>|null $options
 * @property array<string, mixed>|null $preview
 * @property array<string, mixed>|null $progress
 * @property array<string, mixed>|null $result
 */
#[Fillable([
    'source', 'status', 'connection_details', 'connection_expires_at', 'options', 'preview', 'progress',
    'result', 'error', 'created_by', 'previewed_at', 'started_at', 'completed_at', 'rolled_back_at',
])]
#[Hidden(['connection_details'])]
class SourceImport extends Model
{
    public const DRAFT = 'draft';

    public const PREVIEWING = 'previewing';

    public const PREVIEWED = 'previewed';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const ROLLING_BACK = 'rolling_back';

    public const ROLLED_BACK = 'rolled_back';

    /** Statuses in which a queued job owns the session. */
    public const BUSY = [self::PREVIEWING, self::RUNNING, self::ROLLING_BACK];

    protected function casts(): array
    {
        return [
            'connection_details' => 'encrypted:array',
            'connection_expires_at' => 'datetime',
            'options' => 'array',
            'preview' => 'array',
            'progress' => 'array',
            'result' => 'array',
            'previewed_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'rolled_back_at' => 'datetime',
        ];
    }

    /** @return HasMany<ImportRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(ImportRun::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isBusy(): bool
    {
        return in_array($this->status, self::BUSY, true);
    }

    public function hasConnection(): bool
    {
        return is_array($this->connection_details) && $this->connection_details !== []
            && ($this->connection_expires_at === null || $this->connection_expires_at->isFuture());
    }

    /** Remove the stored connection details. */
    public function forgetConnection(): void
    {
        $this->forceFill(['connection_details' => null, 'connection_expires_at' => null])->save();
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return ($this->options ?? [])[$key] ?? $default;
    }
}
