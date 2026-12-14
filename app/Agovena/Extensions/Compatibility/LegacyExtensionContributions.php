<?php

declare(strict_types=1);

namespace App\Agovena\Extensions\Compatibility;

use App\Agovena\Extensions\ExtensionSettingsRepository;
use Closure;

/**
 * The one place Core names a payment Extension's credentials. Mollie releases before 1.0.3
 * register no sandbox guard, so `agovena:verify-providers --sandbox` refuses their live_ API
 * keys from here; the guard steps aside once Mollie registers its own. Remove this class once
 * Core requires Mollie 1.0.3.
 */
final class LegacyExtensionContributions
{
    /**
     * @return array<string, Closure(): ?string> sandbox guards by Extension id
     */
    public static function sandboxGuards(ExtensionSettingsRepository $settings): array
    {
        return [
            // The stored key is the one the gateway uses; it ignores environment values for secrets.
            'mollie' => static function () use ($settings): ?string {
                $key = $settings->get('mollie', 'api_key');

                return is_string($key) && str_starts_with(trim($key), 'live_')
                    ? 'Sandbox mode refuses Mollie live_ API keys. Use a test_ key via Admin → Extensions → Mollie (api_key).'
                    : null;
            },
        ];
    }
}
