<?php

declare(strict_types=1);

use App\Agovena\Api\OpenApiDocument;

/**
 * Pins the generated OpenAPI document byte for byte, including key order, so a
 * refactor of OpenApiDocument cannot change the published contract by accident.
 *
 * When an API change is intentional, regenerate the fixture and commit it with the change:
 *
 *     UPDATE_OPENAPI_SNAPSHOT=1 php artisan test --compact tests/Feature/Api/OpenApiDocumentSnapshotTest.php
 *
 * Review the fixture diff before committing: it is the visible API change.
 */
function openApiSnapshotPath(): string
{
    return base_path('tests/fixtures/openapi/v1.json');
}

function renderOpenApiSnapshot(): string
{
    return json_encode((new OpenApiDocument)->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
}

test('the generated openapi document matches the committed snapshot byte for byte', function (): void {
    $rendered = renderOpenApiSnapshot();

    if (getenv('UPDATE_OPENAPI_SNAPSHOT') === '1') {
        if (! is_dir(dirname(openApiSnapshotPath()))) {
            mkdir(dirname(openApiSnapshotPath()), 0755, true);
        }
        file_put_contents(openApiSnapshotPath(), $rendered);
    }

    expect(file_exists(openApiSnapshotPath()))->toBeTrue()
        ->and($rendered)->toBe((string) file_get_contents(openApiSnapshotPath()));
});

test('the served openapi document is the same document', function (): void {
    $response = $this->get('/api/v1/openapi.json')->assertOk();

    expect($response->getContent())->toBe(json_encode((new OpenApiDocument)->toArray()));
});
