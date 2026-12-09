<?php

declare(strict_types=1);

namespace Agovena\Extensions\ConnectionTargetFixture;

use App\Agovena\Extensions\Contracts\Extension;
use App\Agovena\Extensions\ExtensionContext;
use App\Agovena\Payments\HealthResult;
use Illuminate\Support\Facades\Http;

/**
 * Sends the stored secret as a bearer token to the configured address, like a server panel
 * Extension does, so tests can see where a stored secret would travel.
 */
final class ConnectionTargetFixtureExtension implements Extension
{
    public function id(): string
    {
        return 'connection-target-fixture';
    }

    public function register(ExtensionContext $context): void
    {
        $context->health(static function () use ($context): HealthResult {
            $response = Http::withToken((string) $context->getSetting('api_key', ''))
                ->get(rtrim((string) $context->getSetting('panel_url', ''), '/').'/api/ping');

            return $response->successful() ? HealthResult::ok() : HealthResult::fail('Unreachable');
        });
    }
}
