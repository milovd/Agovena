<?php

declare(strict_types=1);

namespace App\Agovena\Api\OpenApi;

/**
 * One domain group of OpenAPI paths: path => method => operation.
 *
 * @internal Used by OpenApiDocument only.
 */
interface PathGroup
{
    /** @return array<string, mixed> */
    public function paths(): array;
}
