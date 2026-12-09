<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;

use function Livewire\on;

/**
 * Livewire test calls always arrive from 127.0.0.1; limits keyed by client address need
 * calls from other addresses.
 */
final class LivewireClientAddress
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function as(string $ip, Closure $callback): mixed
    {
        $off = on('call', static function () use ($ip): void {
            request()->server->set('REMOTE_ADDR', $ip);
        });
        $offMount = on('mount', static function () use ($ip): void {
            request()->server->set('REMOTE_ADDR', $ip);
        });

        try {
            return $callback();
        } finally {
            $off();
            $offMount();
        }
    }
}
