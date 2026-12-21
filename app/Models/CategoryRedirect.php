<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A storefront path a category used before a rename or a move; it answers with a 301 to the
 * category's current path. Removed with the category.
 */
#[Fillable(['category_id', 'path_hash', 'path'])]
class CategoryRedirect extends Model
{
    public static function hash(string $path): string
    {
        return hash('sha256', $path);
    }

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
