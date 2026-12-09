<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionCategory;
use App\Agovena\Extensions\ExtensionManifest;

/**
 * @param  list<array<string, mixed>>  $settings
 */
function connectionTargetManifest(array $settings): ExtensionManifest
{
    return ExtensionManifest::fromArray([
        'id' => 'fixture',
        'name' => 'Fixture',
        'provider' => 'App\\DoesNotExist',
        'category' => 'other',
        'settings' => $settings,
    ], '/tmp/fixture');
}

test('a setting marked as connection target is one, also when its key does not look like an address', function () {
    $manifest = connectionTargetManifest([
        ['key' => 'region', 'connection_target' => true],
        ['key' => 'label'],
    ]);

    expect($manifest->connectionTargetKeys())->toBe(['region'])
        ->and($manifest->settings[0]['connection_target'])->toBeTrue()
        ->and($manifest->settings[1]['connection_target'])->toBeFalse();
});

test('an old manifest without the marker treats address and TLS settings as connection targets', function (string $key) {
    expect(connectionTargetManifest([['key' => $key]])->connectionTargetKeys())->toBe([$key]);
})->with([
    'api_url', 'panel_url', 'url', 'API_URL', 'base_uri', 'host', 'server_hostname', 'api_endpoint', 'verify_tls', 'verify_ssl',
]);

test('the old manifest default leaves other keys alone', function (string $key) {
    expect(connectionTargetManifest([['key' => $key]])->connectionTargetKeys())->toBe([]);
})->with([
    'project_id', 'urlencoded_names', 'hostage', 'url_prefix', 'ghost_mode', 'store_name',
]);

test('secrets are never connection targets by default', function () {
    expect(connectionTargetManifest([['key' => 'api_url', 'secret' => true]])->connectionTargetKeys())->toBe([]);
});

test('an explicit false marker opts an address setting out', function () {
    $manifest = connectionTargetManifest([
        ['key' => 'support_url', 'connection_target' => false],
        ['key' => 'api_url'],
    ]);

    expect($manifest->connectionTargetKeys())->toBe(['api_url'])
        ->and($manifest->settings[0]['connection_target'])->toBeFalse();
});

test('settings passed to the constructor directly follow the same rule', function () {
    $manifest = new ExtensionManifest(
        id: 'fixture',
        name: 'Fixture',
        version: '1.0.0',
        description: '',
        provider: 'App\\DoesNotExist',
        path: '/tmp/fixture',
        category: ExtensionCategory::Other,
        settings: [
            ['key' => 'api_url', 'label' => 'API URL'],
            ['key' => 'docs_url', 'label' => 'Docs', 'connection_target' => false],
            ['key' => 'zone', 'label' => 'Zone', 'connection_target' => true],
        ],
    );

    expect($manifest->connectionTargetKeys())->toBe(['api_url', 'zone']);
});
