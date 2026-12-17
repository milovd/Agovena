<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * Values that are expensive to look up and safe to reuse for the rest of the current request or job.
 *
 * Bound as scoped in the container, so Laravel drops it between queue jobs and Octane-style
 * requests: a long-running worker never serves a value another process has since changed.
 * Services that outlive a request (singletons) must not copy values out of it. They call the memo
 * on every access and keep no reference to it.
 *
 * Whoever writes the underlying data owns the invalidation: call forget() or forgetPrefix() on write.
 */
final class RequestMemo
{
    /** @var array<string, mixed> */
    private array $values = [];

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function put(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $resolve
     * @return T
     */
    public function remember(string $key, Closure $resolve): mixed
    {
        if (! array_key_exists($key, $this->values)) {
            $this->values[$key] = $resolve();
        }

        return $this->values[$key];
    }

    public function forget(string $key): void
    {
        unset($this->values[$key]);
    }

    /**
     * Drop everything, for when the data under all of it changed (migrations, migrate:fresh).
     */
    public function flush(): void
    {
        $this->values = [];
    }

    public function forgetPrefix(string $prefix): void
    {
        foreach (array_keys($this->values) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->values[$key]);
            }
        }
    }
}
