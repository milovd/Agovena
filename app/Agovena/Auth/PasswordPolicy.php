<?php

declare(strict_types=1);

namespace App\Agovena\Auth;

use Illuminate\Validation\Rules\Password;

/**
 * The one password rule for every place that sets a password: storefront, Admin,
 * installer, API and console. It is registered as Password::defaults(), so code and
 * Themes use Password::defaults() and stay in sync. Existing passwords keep working:
 * the rule applies when a password is set, never at sign in.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 10;

    public static function rule(): Password
    {
        return Password::min(self::MIN_LENGTH)->mixedCase()->numbers()->symbols();
    }

    /**
     * The requirements in display order. The live checklist matches each key with
     * its own pattern in resources/js/shared/password-checklist.js.
     *
     * @return list<array{key: string, label: string}>
     */
    public static function requirements(): array
    {
        return [
            ['key' => 'length', 'label' => __('auth.password_requirements.length', ['min' => self::MIN_LENGTH])],
            ['key' => 'uppercase', 'label' => __('auth.password_requirements.uppercase')],
            ['key' => 'lowercase', 'label' => __('auth.password_requirements.lowercase')],
            ['key' => 'number', 'label' => __('auth.password_requirements.number')],
            ['key' => 'symbol', 'label' => __('auth.password_requirements.symbol')],
        ];
    }
}
