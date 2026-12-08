<?php

declare(strict_types=1);

/*
 * The legacy domain secret preflight reads the provider definitions of the
 * historical split migration. Requiring that file compiles a new anonymous
 * class every time, and PHP never frees a declared class. Long processes that
 * run the migrations repeatedly (the MariaDB test run remigrates after every
 * test that commits DDL) would grow by about 200 KB per run.
 */
it('loads the historical domain provider migration once however often the secret preflight runs', function (): void {
    $preflight = require database_path('migrations/2026_08_28_115400_normalize_legacy_domain_secret_settings.php');

    $preflight->up();
    $declaredClasses = count(get_declared_classes());

    $preflight->up();
    $preflight->up();

    expect(count(get_declared_classes()))->toBe($declaredClasses);
});
