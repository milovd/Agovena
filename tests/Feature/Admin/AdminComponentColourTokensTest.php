<?php

declare(strict_types=1);

test('component stylesheets take every colour from tokens instead of literals', function (): void {
    $files = array_merge(
        glob(resource_path('css/admin/components/*.css')) ?: [],
        [resource_path('css/admin/screens/_audit-log.css')],
    );
    // Print output is paper: always black on white, whatever the Admin mode is.
    $files = array_filter($files, static fn (string $file): bool => ! str_ends_with($file, '_print.css'));
    $offenders = [];

    foreach ($files as $file) {
        foreach (file($file) ?: [] as $number => $line) {
            // A literal as the last fallback of a var() is allowed: the token still wins.
            $line = (string) preg_replace('/,\s*#[0-9a-fA-F]{3,8}\)/', ')', $line);

            if (preg_match('/#[0-9a-fA-F]{3,8}\b|\brgba?\(|\bhsla?\(|radial-gradient\(/', $line) === 1) {
                $offenders[] = basename($file).':'.($number + 1).' '.trim($line);
            }
        }
    }

    expect($offenders)->toBe([]);
});
