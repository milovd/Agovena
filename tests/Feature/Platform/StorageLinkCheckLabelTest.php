<?php

declare(strict_types=1);

use App\Agovena\Installation\InstallationRequirements;
use App\Agovena\Installation\RequirementCheck;

test('a passing public storage link check is labelled as the link, not as the failure', function () {
    $check = collect(app(InstallationRequirements::class)->checks())
        ->first(static fn (RequirementCheck $check): bool => $check->id === 'storage_link');

    expect($check)->toBeInstanceOf(RequirementCheck::class);

    if ($check->passed) {
        expect($check->label)->toBe('installer.checks.storage_link_ok')
            ->and(__($check->label))->not->toContain('may not');
    } else {
        expect($check->label)->toBe('installer.checks.storage_link');
    }
});

test('the passing storage link label exists in every installer language', function () {
    foreach (['en', 'nl'] as $locale) {
        expect(trans('installer.checks.storage_link_ok', [], $locale))->not->toBe('installer.checks.storage_link_ok');
    }

    expect(trans('installer.checks.storage_link_ok', [], 'en'))->toBe('Public storage link');
});
