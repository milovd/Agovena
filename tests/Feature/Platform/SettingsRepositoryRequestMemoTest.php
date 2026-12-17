<?php

declare(strict_types=1);

use App\Agovena\Modules\ModuleManager;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Setting;
use Illuminate\Database\Events\DatabaseRefreshed;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Support\Facades\DB;

/**
 * Count queries on the settings table while $work runs. Matches both identifier quotings
 * (SQLite "settings", MariaDB `settings`).
 */
function settingsQueries(Closure $work): int
{
    $count = 0;
    DB::listen(function ($query) use (&$count): void {
        if (preg_match('/["`]settings["`]/', $query->sql) === 1) {
            $count++;
        }
    });

    $work();

    return $count;
}

test('a request reads every setting with one query however many keys it asks for', function (): void {
    Setting::query()->create(['group' => 'qa', 'key' => 'saved', 'value' => 'value']);
    app()->forgetScopedInstances();
    $settings = app(SettingsRepository::class);

    $queries = settingsQueries(function () use ($settings): void {
        expect($settings->get('qa', 'saved'))->toBe('value');
        for ($i = 0; $i < 20; $i++) {
            expect($settings->get('qa', 'never_saved_'.$i, 'fallback'))->toBe('fallback');
        }
        expect($settings->get('qa', 'saved'))->toBe('value');
    });

    expect($queries)->toBe(1);
});

test('reading settings does not touch the cache store', function (): void {
    config(['cache.default' => 'database']);
    app()->forgetScopedInstances();
    $cache = 0;
    DB::listen(function ($query) use (&$cache): void {
        if (preg_match('/["`]cache["`]/', $query->sql) === 1) {
            $cache++;
        }
    });

    app(SettingsRepository::class)->get('qa', 'anything', 'fallback');

    expect($cache)->toBe(0);
});

test('a new request scope reads the database again so queue workers never serve stale settings', function (): void {
    // Long-lived services hold on to the repository, so the reset must not depend on re-resolving it.
    $held = app(SettingsRepository::class);
    $held->set('qa', 'scoped', 'first');
    expect($held->get('qa', 'scoped'))->toBe('first');

    // Another process changes the value behind this one's back (no model events here).
    DB::table('settings')->where('group', 'qa')->where('key', 'scoped')->update(['value' => 'second']);
    expect($held->get('qa', 'scoped'))->toBe('first');

    // Queue workers and Octane call this between jobs and requests.
    app()->forgetScopedInstances();

    expect($held->get('qa', 'scoped'))->toBe('second');
});

test('saving a setting replaces the remembered value immediately', function (): void {
    $settings = app(SettingsRepository::class);
    $settings->set('qa', 'write', 'old');
    expect($settings->get('qa', 'write'))->toBe('old');

    $settings->set('qa', 'write', 'new');

    expect($settings->get('qa', 'write'))->toBe('new');
});

test('saving a setting that was remembered as missing is visible on the next read', function (): void {
    $settings = app(SettingsRepository::class);
    expect($settings->get('qa', 'later', 'fallback'))->toBe('fallback');

    $settings->set('qa', 'later', 'saved');

    expect($settings->get('qa', 'later', 'fallback'))->toBe('saved');
});

test('saving a secret and clearing it is visible through the remembered value', function (): void {
    $settings = app(SettingsRepository::class);
    $settings->setSecret('qa', 'token', 'abc');
    expect($settings->getSecret('qa', 'token'))->toBe('abc');

    $settings->setSecret('qa', 'token', null);

    expect($settings->getSecret('qa', 'token'))->toBeNull();
});

test('a write through the Setting model is visible on the next read in the same request', function (): void {
    $settings = app(SettingsRepository::class);
    expect($settings->get('qa', 'direct', 'fallback'))->toBe('fallback');

    $row = Setting::query()->create(['group' => 'qa', 'key' => 'direct', 'value' => 'from-model']);
    expect($settings->get('qa', 'direct', 'fallback'))->toBe('from-model');

    $row->delete();
    expect($settings->get('qa', 'direct', 'fallback'))->toBe('fallback');
});

test('forget drops the remembered values so a query builder change is picked up', function (): void {
    $settings = app(SettingsRepository::class);
    expect($settings->get('qa', 'builder', 'fallback'))->toBe('fallback');

    DB::table('settings')->insert(['group' => 'qa', 'key' => 'builder', 'value' => 'from-database', 'created_at' => now(), 'updated_at' => now()]);
    expect($settings->get('qa', 'builder', 'fallback'))->toBe('fallback');

    $settings->forget('qa', 'builder');

    expect($settings->get('qa', 'builder', 'fallback'))->toBe('from-database');
});

test('a setting saved as empty stays distinct from a missing setting', function (): void {
    $settings = app(SettingsRepository::class);
    $settings->set('qa', 'cleared', null);

    expect($settings->get('qa', 'never_saved', 'fallback'))->toBe('fallback')
        ->and($settings->get('qa', 'never_saved', 'other'))->toBe('other')
        ->and($settings->get('qa', 'cleared', 'fallback'))->toBeNull();

    app()->forgetScopedInstances();

    expect($settings->get('qa', 'cleared', 'fallback'))->toBeNull();
});

test('group and key boundaries stay exact', function (): void {
    $settings = app(SettingsRepository::class);
    $settings->set('qa.a', 'b', 'first');
    $settings->set('qa', 'a.b', 'second');
    $settings->set('qa', 'json', ['x' => 1]);

    expect($settings->get('qa.a', 'b'))->toBe('first')
        ->and($settings->get('qa', 'a.b'))->toBe('second')
        ->and($settings->allInGroup('qa'))->toBe(['a.b' => 'second', 'json' => ['x' => 1]])
        ->and($settings->allInGroup('qa.a'))->toBe(['b' => 'first']);
});

test('migrations and a fresh database drop everything the request remembered', function (object $event): void {
    // migrate:fresh replaces the data under values a process read earlier, for example while booting.
    $settings = app(SettingsRepository::class);
    $modules = app(ModuleManager::class);
    $moduleId = $modules->discover()[0]->id;
    expect($settings->get('qa', 'refreshed', 'fallback'))->toBe('fallback')
        ->and($modules->isEnabled($moduleId))->toBeFalse();

    DB::table('settings')->insert(['group' => 'qa', 'key' => 'refreshed', 'value' => 'after', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('agovena_modules')->insert(['module_id' => $moduleId, 'version' => '1.0.0', 'enabled' => true, 'installed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

    event($event);

    expect($settings->get('qa', 'refreshed', 'fallback'))->toBe('after')
        ->and($modules->isEnabled($moduleId))->toBeTrue();
})->with([
    'migrations ended' => fn () => new MigrationsEnded('up'),
    'database refreshed' => fn () => new DatabaseRefreshed,
]);
