<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nested category URLs: every category stores its full storefront path (`parent/child`), and
 * paths a category used before (after a rename or a move) keep answering with a 301.
 *
 * The path column is a cache of the parent chain; App\Agovena\Catalog\CategoryPaths keeps it
 * current. Self-contained on purpose: the backfill does not use application classes, so later
 * changes to them cannot change what this migration does.
 */
return new class extends Migration
{
    /** Longest chain the backfill follows; deeper (or cyclic) data keeps the path found so far. */
    private const MAX_WALK = 16;

    public function up(): void
    {
        if (! Schema::hasColumn('categories', 'path')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->text('path')->nullable()->after('slug');
            });
        }

        if (! Schema::hasTable('category_redirects')) {
            Schema::create('category_redirects', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
                // sha256 of the path: a unique index on the path itself would exceed index limits.
                $table->char('path_hash', 64)->unique();
                $table->text('path');
                $table->timestamps();
            });
        }

        $rows = DB::table('categories')->get(['id', 'parent_id', 'slug']);
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row->id] = ['parent_id' => $row->parent_id === null ? null : (int) $row->parent_id, 'slug' => (string) $row->slug];
        }

        foreach ($byId as $id => $row) {
            $segments = [$row['slug']];
            $seen = [$id => true];
            $parentId = $row['parent_id'];
            while ($parentId !== null && isset($byId[$parentId]) && ! isset($seen[$parentId]) && count($segments) < self::MAX_WALK) {
                array_unshift($segments, $byId[$parentId]['slug']);
                $seen[$parentId] = true;
                $parentId = $byId[$parentId]['parent_id'];
            }

            DB::table('categories')->where('id', $id)->update(['path' => implode('/', $segments)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('category_redirects');

        if (Schema::hasColumn('categories', 'path')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropColumn('path');
            });
        }
    }
};
