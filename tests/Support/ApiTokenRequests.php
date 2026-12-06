<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Sanctum resolves the authenticated user once per guard and keeps it for the
 * lifetime of the application instance. Feature tests that switch tokens inside
 * a single test must forget the guards before the next request.
 */
trait ApiTokenRequests
{
    protected function asToken(?string $token): static
    {
        app('auth')->forgetGuards();

        return $token === null ? $this->withoutToken() : $this->withToken($token);
    }
}
