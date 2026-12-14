<?php

declare(strict_types=1);

/*
 * Every translation key a Theme view reads must exist in the lang files of the Core or the Module that
 * owns its namespace, in English and in Dutch. A missing key renders as the raw key ("domains::status.active")
 * on the storefront, so this catches it before a customer does. A dynamic key ('ns::group.prefix.'.$value)
 * must have at least one key under that prefix.
 */

/** @return array<string, string> namespace => lang directory */
function translationNamespaces(): array
{
    $providers = array_merge(
        glob(base_path('app/Agovena/*/*ServiceProvider.php')) ?: [],
        glob(optionalPackagesRoot().'/modules/*/src/*ServiceProvider.php') ?: [],
        glob(optionalPackagesRoot().'/extensions/*/*/src/*ServiceProvider.php') ?: [],
    );
    $namespaces = [];
    foreach ($providers as $provider) {
        $source = (string) file_get_contents($provider);
        if (! preg_match("/loadTranslationsFrom\(([^;]*?),\s*'([\w-]+)'\)/s", $source, $match)) {
            continue;
        }
        $dir = str_contains($match[1], 'resources/lang') ? dirname($provider).'/resources/lang' : dirname($provider).'/../lang';
        if (is_dir($dir)) {
            $namespaces[$match[2]] = (string) realpath($dir);
        }
    }

    return $namespaces;
}

function translationKeyExists(string $dir, string $locale, string $file, string $path, bool $prefixOnly): bool
{
    $source = $dir.'/'.$locale.'/'.$file.'.php';
    if (! is_file($source)) {
        return false;
    }
    $node = require $source;
    if ($path === '') {
        return is_array($node);
    }
    $segments = explode('.', $path);
    // A dynamic key ends in a separator or a partial segment ('status_'): the last segment is a prefix.
    $partial = $prefixOnly && ! str_ends_with($path, '.') ? array_pop($segments) : null;
    foreach (array_filter($segments, fn (string $segment): bool => $segment !== '') as $segment) {
        if (! is_array($node) || ! array_key_exists($segment, $node)) {
            return false;
        }
        $node = $node[$segment];
    }
    if ($partial === null) {
        return $prefixOnly ? is_array($node) : true;
    }

    return is_array($node) && collect(array_keys($node))->contains(fn ($key): bool => str_starts_with((string) $key, $partial));
}

/** @return list<string> */
function missingThemeTranslationKeys(array $skipNamespaces = []): array
{
    $namespaces = translationNamespaces();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('themes/default/views'), FilesystemIterator::SKIP_DOTS));
    $missing = [];
    foreach ($files as $file) {
        if (! str_ends_with((string) $file, '.php')) {
            continue;
        }
        preg_match_all("/(?:__|trans|trans_choice|@lang)\(\s*'([\w-]+::)?(\w+)\.([\w.-]*)'(\s*\.)?/", (string) file_get_contents((string) $file), $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $namespace = rtrim($match[1], ':');
            if (in_array($namespace, $skipNamespaces, true)) {
                continue;
            }
            $dir = $namespace === '' ? base_path('lang') : ($namespaces[$namespace] ?? null);
            foreach (['en', 'nl'] as $locale) {
                if ($dir === null || ! translationKeyExists($dir, $locale, $match[2], $match[3], ! empty($match[4]))) {
                    $missing[] = str_replace(base_path().'/', '', (string) $file)." [{$locale}] ".$match[1].$match[2].'.'.$match[3].(empty($match[4]) ? '' : ' (dynamic)');
                }
            }
        }
    }

    return array_values(array_unique($missing));
}

test('every translation key in the default Theme exists in Core or the owning Module, in English and Dutch', function (): void {
    // CI also runs Core against the released packages; a key a Module only gained later is checked once that Module is current.
    $skip = moduleIsAtLeast('domains', '1.1.6') ? [] : ['domains'];

    expect(missingThemeTranslationKeys($skip))->toBe([]);
});

test('the key scan sees a missing key', function (): void {
    $dir = storage_path('framework/testing/lang-scan-'.uniqid());
    mkdir($dir.'/en', 0777, true);
    file_put_contents($dir.'/en/status.php', "<?php return ['active' => 'Active'];");

    try {
        expect(translationKeyExists($dir, 'en', 'status', 'active', false))->toBeTrue()
            ->and(translationKeyExists($dir, 'en', 'status', 'gone', false))->toBeFalse()
            ->and(translationKeyExists($dir, 'en', 'status', '', true))->toBeTrue()
            ->and(translationKeyExists($dir, 'nl', 'status', 'active', false))->toBeFalse();
    } finally {
        @unlink($dir.'/en/status.php');
        @rmdir($dir.'/en');
        @rmdir($dir);
    }
});
