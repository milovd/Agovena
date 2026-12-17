<?php

declare(strict_types=1);

namespace App\Models;

use App\Agovena\Settings\SettingsRepository;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['group', 'key', 'value'])]
class Setting extends Model
{
    /**
     * Settings are remembered per request (SettingsRepository). A write through the model, also
     * one that bypasses the repository, is visible to the next read in the same request.
     * Query builder writes skip model events; the next request or job reads them.
     */
    protected static function booted(): void
    {
        $flush = static fn () => app(SettingsRepository::class)->flush();

        static::saved($flush);
        static::deleted($flush);
    }
}
