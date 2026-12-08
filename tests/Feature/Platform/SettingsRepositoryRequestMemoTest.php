<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Models\Setting;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

/**
 * Count reads of one settings cache key while $work runs.
 */
function settingsCacheReads(string $key, Closure $work): int
{
    $reads = 0;
    $cacheKey = 'agovena.settings.'.$key;
    Event::listen([CacheHit::class, CacheMissed::class], function (object $event) use (&$reads, $cacheKey): void {
        if ($event->key === $cacheKey) {
            $reads++;
        }
    });

    $work();

    return $reads;
}

test('repeated reads of one setting hit the cache store once per request', function (): void {
    $settings = app(SettingsRepository::class);
    $settings->set('qa', 'memo', 'value');

    $reads = settingsCacheReads('qa.memo', function () use ($settings): void {
        for ($i = 0; $i < 5; $i++) {
            expect($settings->get('qa', 'memo'))->toBe('value');
        }
    });

    expect($reads)->toBe(0);
});

test('a new request scope reads the cache store again so queue workers never serve stale settings', function (): void {
    // Long-lived services hold on to the repository, so the reset must not depend on re-resolving it.
    $held = app(SettingsRepository::class);
    $held->set('qa', 'scoped', 'first');
    expect($held->get('qa', 'scoped'))->toBe('first');

    // Another process changes the value behind this one's back.
    Cache::forever('agovena.settings.qa.scoped', 'second');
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

test('saving a secret and clearing it is visible through the remembered value', function (): void {
    $settings = app(SettingsRepository::class);
    $settings->setSecret('qa', 'token', 'abc');
    expect($settings->getSecret('qa', 'token'))->toBe('abc');

    $settings->setSecret('qa', 'token', null);

    expect($settings->getSecret('qa', 'token'))->toBeNull();
});

test('forget drops the remembered value so a direct database change is picked up', function (): void {
    $settings = app(SettingsRepository::class);
    expect($settings->get('qa', 'direct', 'fallback'))->toBe('fallback');

    Setting::query()->create(['group' => 'qa', 'key' => 'direct', 'value' => 'from-database']);
    expect($settings->get('qa', 'direct', 'fallback'))->toBe('fallback');

    $settings->forget('qa', 'direct');

    expect($settings->get('qa', 'direct', 'fallback'))->toBe('from-database');
});

test('a value remembered as missing or empty keeps its meaning', function (): void {
    $settings = app(SettingsRepository::class);
    $settings->set('qa', 'cleared', null);

    expect($settings->get('qa', 'never_saved', 'fallback'))->toBe('fallback')
        ->and($settings->get('qa', 'never_saved', 'other'))->toBe('other')
        ->and($settings->get('qa', 'cleared', 'fallback'))->toBeNull()
        ->and($settings->get('qa', 'cleared', 'fallback'))->toBeNull();
});

test('a storefront page reads each setting from the cache store at most once', function (): void {
    $reads = [];
    Event::listen([CacheHit::class, CacheMissed::class], function (object $event) use (&$reads): void {
        if (str_starts_with($event->key, 'agovena.settings.')) {
            $reads[$event->key] = ($reads[$event->key] ?? 0) + 1;
        }
    });

    $this->get('/login')->assertOk();

    $repeated = array_filter($reads, fn (int $count): bool => $count > 1);

    expect($reads)->not->toBeEmpty()
        ->and($repeated)->toBe([]);
});
