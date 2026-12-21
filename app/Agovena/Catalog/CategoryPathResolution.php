<?php

declare(strict_types=1);

namespace App\Agovena\Catalog;

use App\Models\Category;

/** Outcome of CategoryPaths::resolve(): the category to show, one to redirect to, or nothing. */
final readonly class CategoryPathResolution
{
    private function __construct(
        public ?Category $category,
        public bool $redirect,
    ) {}

    public static function found(Category $category): self
    {
        return new self($category, false);
    }

    /** The request used an older or flat path: answer with a 301 to the category's current URL. */
    public static function redirect(Category $category): self
    {
        return new self($category, true);
    }

    public static function missing(): self
    {
        return new self(null, false);
    }
}
