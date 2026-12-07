<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

/**
 * Country options for checkout, registration and account addresses.
 *
 * The selectable codes are the 249 ISO 3166-1 alpha-2 codes plus XK (Kosovo, a user-assigned
 * code that postal and tax systems use). Names come from PHP intl in the active locale. The ICU
 * region list also holds retired codes (DD, UK, SU, ...), reserved codes and groupings, which
 * would show a country twice or list "Unknown Region", so the codes are listed explicitly.
 *
 * Addresses saved before the list was cleaned up may hold a retired code. label() still names
 * it and canonical() maps it to the current code.
 */
final class CheckoutCountries
{
    private const CODES = [
        'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AW', 'AX', 'AZ',
        'BA', 'BB', 'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS', 'BT', 'BV', 'BW', 'BY', 'BZ',
        'CA', 'CC', 'CD', 'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN', 'CO', 'CR', 'CU', 'CV', 'CW', 'CX', 'CY', 'CZ',
        'DE', 'DJ', 'DK', 'DM', 'DO', 'DZ',
        'EC', 'EE', 'EG', 'EH', 'ER', 'ES', 'ET',
        'FI', 'FJ', 'FK', 'FM', 'FO', 'FR',
        'GA', 'GB', 'GD', 'GE', 'GF', 'GG', 'GH', 'GI', 'GL', 'GM', 'GN', 'GP', 'GQ', 'GR', 'GS', 'GT', 'GU', 'GW', 'GY',
        'HK', 'HM', 'HN', 'HR', 'HT', 'HU',
        'ID', 'IE', 'IL', 'IM', 'IN', 'IO', 'IQ', 'IR', 'IS', 'IT',
        'JE', 'JM', 'JO', 'JP',
        'KE', 'KG', 'KH', 'KI', 'KM', 'KN', 'KP', 'KR', 'KW', 'KY', 'KZ',
        'LA', 'LB', 'LC', 'LI', 'LK', 'LR', 'LS', 'LT', 'LU', 'LV', 'LY',
        'MA', 'MC', 'MD', 'ME', 'MF', 'MG', 'MH', 'MK', 'ML', 'MM', 'MN', 'MO', 'MP', 'MQ', 'MR', 'MS', 'MT', 'MU', 'MV', 'MW', 'MX', 'MY', 'MZ',
        'NA', 'NC', 'NE', 'NF', 'NG', 'NI', 'NL', 'NO', 'NP', 'NR', 'NU', 'NZ',
        'OM',
        'PA', 'PE', 'PF', 'PG', 'PH', 'PK', 'PL', 'PM', 'PN', 'PR', 'PS', 'PT', 'PW', 'PY',
        'QA',
        'RE', 'RO', 'RS', 'RU', 'RW',
        'SA', 'SB', 'SC', 'SD', 'SE', 'SG', 'SH', 'SI', 'SJ', 'SK', 'SL', 'SM', 'SN', 'SO', 'SR', 'SS', 'ST', 'SV', 'SX', 'SY', 'SZ',
        'TC', 'TD', 'TF', 'TG', 'TH', 'TJ', 'TK', 'TL', 'TM', 'TN', 'TO', 'TR', 'TT', 'TV', 'TW', 'TZ',
        'UA', 'UG', 'UM', 'US', 'UY', 'UZ',
        'VA', 'VC', 'VE', 'VG', 'VI', 'VN', 'VU',
        'WF', 'WS',
        'XK',
        'YE', 'YT',
        'ZA', 'ZM', 'ZW',
    ];

    /**
     * Retired codes that older address data may still hold, mapped to the current code.
     */
    private const RETIRED = [
        'AN' => 'CW',
        'BU' => 'MM',
        'CS' => 'RS',
        'DD' => 'DE',
        'DY' => 'BJ',
        'FX' => 'FR',
        'HV' => 'BF',
        'NH' => 'VU',
        'RH' => 'ZW',
        'SU' => 'RU',
        'TP' => 'TL',
        'UK' => 'GB',
        'VD' => 'VN',
        'YD' => 'YE',
        'YU' => 'RS',
        'ZR' => 'CD',
    ];

    /** @var array<string, string>|null */
    private static ?array $nameIndex = null;

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return self::CODES;
    }

    /**
     * @return array<string, string>
     */
    public static function options(?string $locale = null): array
    {
        $locale = $locale ?? app()->getLocale();
        $options = [];

        foreach (self::CODES as $code) {
            $options[$code] = self::label($code, $locale);
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    public static function isValid(string $code): bool
    {
        return in_array(strtoupper($code), self::CODES, true);
    }

    /**
     * The country name for a stored value in the given (default: active) locale.
     *
     * Stored values are ISO codes, but order and invoice snapshots keep the name that was shown
     * when they were made, in the language of that moment. A name in any shipped language is
     * therefore mapped back to its code first. Anything else is returned unchanged.
     */
    public static function label(?string $value, ?string $locale = null): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $code = preg_match('/^[A-Za-z]{2}$/', $value) === 1
            ? strtoupper($value)
            : self::codeForName($value);
        if ($code === null) {
            return $value;
        }

        $name = locale_get_display_region('-'.$code, $locale ?? app()->getLocale());

        return is_string($name) && $name !== '' && $name !== $code ? $name : $code;
    }

    private static function codeForName(string $name): ?string
    {
        if (self::$nameIndex === null) {
            $index = [];
            $locales = array_keys((array) config('agovena.locales', ['en' => 'English']));
            foreach ([...self::CODES, ...array_keys(self::RETIRED)] as $code) {
                foreach ($locales as $locale) {
                    $label = locale_get_display_region('-'.$code, (string) $locale);
                    if (is_string($label) && $label !== '' && $label !== $code) {
                        $index[mb_strtolower($label)] ??= $code;
                    }
                }
            }
            self::$nameIndex = $index;
        }

        return self::$nameIndex[mb_strtolower($name)] ?? null;
    }

    /**
     * The current code for a stored country code. Retired codes map to their successor and
     * anything that is not a two letter code is returned unchanged.
     */
    public static function canonical(?string $value): string
    {
        $value = trim((string) $value);
        if (preg_match('/^[A-Za-z]{2}$/', $value) !== 1) {
            return $value;
        }

        $code = strtoupper($value);

        return self::RETIRED[$code] ?? $code;
    }
}
