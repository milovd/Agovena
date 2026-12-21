<?php

declare(strict_types=1);

use App\Agovena\Installation\InstallationState;
use App\Models\Category;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A v0.1.0 store has categories without a stored path: every page lived at /categories/{slug}.
 * The v0.1.1 migration fills in the full paths from the parent chain, also for older imported
 * data deeper than Admin allows, and the old flat URLs answer with a 301.
 */

const CATEGORY_PATHS_MIGRATION = '2026_12_21_100000_add_paths_to_categories';

function removeCategoryPathsSchema(): void
{
    Schema::dropIfExists('category_redirects');
    Schema::table('categories', function ($table): void {
        $table->dropColumn('path');
    });
    DB::table('migrations')->where('migration', CATEGORY_PATHS_MIGRATION)->delete();
}

test('the v0.1.1 migration gives existing categories their full paths and keeps flat links working', function (): void {
    removeCategoryPathsSchema();
    expect(Schema::hasColumn('categories', 'path'))->toBeFalse()
        ->and(Schema::hasTable('category_redirects'))->toBeFalse();

    // Rows as v0.1.0 wrote them, including an imported chain deeper than Admin allows.
    $now = now();
    $row = fn (string $name, string $slug, ?int $parent, bool $active = true): int => DB::table('categories')->insertGetId([
        'name' => $name, 'slug' => $slug, 'parent_id' => $parent, 'is_active' => $active, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $hosting = $row('Hosting', 'hosting', null);
    $games = $row('Game hosting', 'game-hosting', $hosting);
    $minecraft = $row('Minecraft', 'minecraft', $games);
    $merch = $row('Merch', 'merch', null);
    $hidden = $row('Hidden', 'hidden', $merch, false);
    $before = DB::table('categories')->orderBy('id')->get(['id', 'name', 'slug', 'parent_id', 'is_active'])->map(fn ($r) => (array) $r)->all();

    Artisan::call('migrate', ['--force' => true]);

    expect(Schema::hasColumn('categories', 'path'))->toBeTrue()
        ->and(Schema::hasTable('category_redirects'))->toBeTrue()
        ->and(DB::table('categories')->orderBy('id')->pluck('path', 'id')->all())->toBe([
            $hosting => 'hosting',
            $games => 'hosting/game-hosting',
            $minecraft => 'hosting/game-hosting/minecraft',
            $merch => 'merch',
            $hidden => 'merch/hidden',
        ])
        // Nothing else changed.
        ->and(DB::table('categories')->orderBy('id')->get(['id', 'name', 'slug', 'parent_id', 'is_active'])->map(fn ($r) => (array) $r)->all())->toBe($before)
        ->and(DB::table('category_redirects')->count())->toBe(0);

    app(InstallationState::class)->markInstalled();
    $this->get('/categories/hosting')->assertOk();
    $this->get('/categories/hosting/game-hosting')->assertOk();
    $this->get('/categories/game-hosting')->assertStatus(301)->assertRedirect(url('/categories/hosting/game-hosting'));
    $this->get('/categories/minecraft')->assertStatus(301)->assertRedirect(url('/categories/hosting/game-hosting/minecraft'));
    $this->get('/categories/hosting/game-hosting/minecraft')->assertOk();
    $this->get('/categories/hidden')->assertNotFound();

    // After the upgrade a rename keeps the flat v0.1.0 link working too.
    Category::query()->findOrFail($games)->update(['slug' => 'games']);
    $this->get('/categories/game-hosting')->assertStatus(301)->assertRedirect(url('/categories/hosting/games'));
    $this->get('/categories/hosting/game-hosting/minecraft')->assertStatus(301)->assertRedirect(url('/categories/hosting/games/minecraft'));
});

test('the migration can be rolled back and run again', function (): void {
    Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);

    Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);
    expect(Schema::hasColumn('categories', 'path'))->toBeFalse()
        ->and(Schema::hasTable('category_redirects'))->toBeFalse();

    Artisan::call('migrate', ['--force' => true]);
    expect(DB::table('categories')->where('slug', 'tea')->value('path'))->toBe('tea');
});
