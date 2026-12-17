<?php

declare(strict_types=1);

namespace App\Agovena\Security;

/**
 * The rate-limit key for a client address.
 *
 * Callers pass Request::ip(), which already resolves X-Forwarded-For for the proxies in
 * TRUSTED_PROXIES only. An IPv4 address counts on its own. An IPv6 client usually holds a whole
 * /64, so the first 64 bits count as one address; otherwise rotating within it would reset a limit.
 */
final class ClientAddress
{
    public static function limiterKey(?string $ip): string
    {
        if ($ip === null || $ip === '') {
            return 'unknown';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }

        $packed = inet_pton($ip);
        if ($packed === false) {
            return $ip;
        }

        $prefix = inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8));

        return ($prefix === false ? $ip : $prefix).'/64';
    }
}
