<?php

declare(strict_types=1);

use App\Agovena\Api\OpenApiDocument;
use Illuminate\Routing\Route;

/**
 * @return array<string, array<string, Route>> path => method => route
 */
function registeredApiOperations(): array
{
    $operations = [];
    foreach (app('router')->getRoutes() as $route) {
        /** @var Route $route */
        if (! str_starts_with($route->uri(), 'api/v1')) {
            continue;
        }
        $path = substr($route->uri(), strlen('api/v1'));
        foreach ($route->methods() as $method) {
            if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                continue;
            }
            $operations[$path][strtolower($method)] = $route;
        }
    }

    return $operations;
}

test('every registered api route is documented in the openapi document with its method', function () {
    $paths = app(OpenApiDocument::class)->toArray()['paths'];

    $missing = [];
    foreach (registeredApiOperations() as $path => $methods) {
        foreach (array_keys($methods) as $method) {
            if (! isset($paths[$path][$method])) {
                $missing[] = strtoupper($method).' '.$path;
            }
        }
    }

    expect($missing)->toBe([]);
});

test('documented abilities match the route middleware for every protected api route', function () {
    $paths = app(OpenApiDocument::class)->toArray()['paths'];

    foreach (registeredApiOperations() as $path => $methods) {
        foreach ($methods as $method => $route) {
            $operation = $paths[$path][$method] ?? null;
            if ($operation === null) {
                continue;
            }

            $guards = collect($route->gatherMiddleware());
            $ability = $guards->first(fn (string $name): bool => str_starts_with($name, 'api.ability:'));
            $permission = $guards->first(fn (string $name): bool => str_starts_with($name, 'api.permission:'));

            if ($ability !== null) {
                expect($operation['x-required-ability'] ?? null)->toBe(substr($ability, strlen('api.ability:')), $method.' '.$path);
                expect($operation['security'] ?? [])->toContain(['bearerAuth' => []]);
            }

            if ($permission !== null) {
                $expected = explode(',', substr($permission, strlen('api.permission:')));
                $documented = (array) ($operation['x-required-permission'] ?? []);
                expect($documented)->toBe($expected, $method.' '.$path);
                expect($operation['x-required-ability'] ?? null)->toBe($operation['x-required-permission'], $method.' '.$path);
                expect($operation['x-audience'] ?? null)->toBe('staff');
            }

            if ($ability === null && $permission === null && str_starts_with($path, '/admin')) {
                test()->fail('Management route '.$method.' '.$path.' is not guarded.');
            }
        }
    }
});

test('the openapi document is served and lists both ability catalogs', function () {
    $document = $this->getJson('/api/v1/openapi.json')->assertOk()->json();

    expect($document['openapi'])->toBe('3.0.3')
        ->and($document['components']['x-api-token-abilities'])->not->toBeEmpty()
        ->and($document['components']['x-admin-api-abilities'])->not->toBeEmpty()
        ->and(array_column($document['components']['x-admin-api-abilities'], 'key'))->toContain('products.view', 'orders.cancel', 'customers.manage')
        ->and(array_column($document['components']['x-admin-api-abilities'], 'key'))->not->toContain('api.tokens', 'dashboard.view');

    foreach ($document['paths'] as $path => $operations) {
        foreach ($operations as $method => $operation) {
            expect($operation)->toHaveKeys(['tags', 'summary', 'responses'], $method.' '.$path);
            if (in_array($method, ['post', 'patch', 'put'], true) && isset($operation['requestBody'])) {
                expect($operation['requestBody'])->toHaveKey('content');
            }
        }
    }
});

test('module api routes stay documented even when the module is not active', function () {
    $paths = app(OpenApiDocument::class)->toArray()['paths'];

    foreach (['/subscriptions', '/services', '/downloads', '/digital-secrets', '/event-tickets'] as $path) {
        expect($paths)->toHaveKey($path);
    }
});
