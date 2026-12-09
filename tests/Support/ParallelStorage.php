<?php

/*
 * Gives every parallel test process its own storage directory.
 *
 * Package installs, migration journals, uploads, compiled views and backups
 * all live under storage_path(). With `php artisan test --parallel` the
 * processes would otherwise share those directories and break each other's
 * package lifecycle tests. Serial runs (no TEST_TOKEN) keep the normal path.
 */

$token = getenv('TEST_TOKEN');

if ($token === false || $token === '') {
    return;
}

$root = dirname(__DIR__, 2).'/storage/framework/testing/parallel/'.preg_replace('/[^A-Za-z0-9_-]/', '', $token);

foreach ([
    'app/agovena',
    'app/packages',
    'app/private',
    'app/public',
    'framework/cache/data',
    'framework/sessions',
    'framework/testing',
    'framework/views',
    'logs',
] as $directory) {
    if (! is_dir($root.'/'.$directory)) {
        mkdir($root.'/'.$directory, 0775, true);
    }
}

$_ENV['LARAVEL_STORAGE_PATH'] = $root;
$_SERVER['LARAVEL_STORAGE_PATH'] = $root;
