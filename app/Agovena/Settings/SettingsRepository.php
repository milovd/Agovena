<?php

declare(strict_types=1);

namespace App\Agovena\Settings;

use App\Models\Setting;
use App\Support\RequestMemo;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Settings are read from the database once per request or queue job: the first read loads every
 * row in one query and the scoped RequestMemo keeps the map for the rest of that request. A page
 * reads dozens of settings, most of them never saved, so per-key lookups cost dozens of queries.
 *
 * Freshness: the memo is dropped between requests, queue jobs and Octane-style requests, and
 * within a request on every write through this repository or the Setting model. A change made by
 * another process is visible from the next request or job, without any cache to invalidate.
 */
final class SettingsRepository
{
    /** RequestMemo key of the loaded settings map. */
    public const MEMO_KEY = 'agovena.settings';

    /** Marks a stored value as an encrypted secret; values without it are legacy plain text. */
    public const SECRET_PREFIX = 'encrypted:';

    public function get(string $group, string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        $id = $this->id($group, $key);

        // A row saved without a value reads as null, not as the default: it was cleared on purpose.
        if (! array_key_exists($id, $all)) {
            return $default;
        }

        return $this->decode($all[$id]);
    }

    public function set(string $group, string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(
            ['group' => $group, 'key' => $key],
            ['value' => $this->encode($value)],
        );

        // The Setting model drops the memo on save; this also covers a write without model events.
        $this->flush();
    }

    /**
     * Store a secret encrypted with the application key. An empty value clears it.
     */
    public function setSecret(string $group, string $key, ?string $value): void
    {
        if ($value === null || $value === '') {
            $this->set($group, $key, null);

            return;
        }

        $this->set($group, $key, self::SECRET_PREFIX.Crypt::encryptString($value));
    }

    /**
     * Read a secret. Plain text stored before encryption existed is returned as is.
     */
    public function getSecret(string $group, string $key): ?string
    {
        $stored = $this->get($group, $key);
        if (! is_string($stored) || $stored === '') {
            return null;
        }

        if (! str_starts_with($stored, self::SECRET_PREFIX)) {
            return $stored;
        }

        try {
            $value = Crypt::decryptString(substr($stored, strlen(self::SECRET_PREFIX)));
        } catch (DecryptException) {
            return null;
        }

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(string $group, array $values): void
    {
        foreach ($values as $key => $value) {
            $this->set($group, (string) $key, $value);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function allInGroup(string $group): array
    {
        $prefix = $group."\0";
        $out = [];
        foreach ($this->all() as $id => $value) {
            if (str_starts_with($id, $prefix)) {
                $out[substr($id, strlen($prefix))] = $this->decode($value);
            }
        }

        return $out;
    }

    /**
     * Drop what this request remembers, so a change written past this repository (a query
     * builder update, another connection) is read again.
     */
    public function forget(string $group, string $key): void
    {
        $this->flush();
    }

    public function flush(): void
    {
        $this->memo()->forget(self::MEMO_KEY);
    }

    /**
     * Every stored setting as raw column values, keyed by group and key.
     *
     * @return array<string, string|null>
     */
    private function all(): array
    {
        return $this->memo()->remember(self::MEMO_KEY, function (): array {
            $values = [];
            foreach (Setting::query()->toBase()->get(['group', 'key', 'value']) as $row) {
                /** @var object{group: string, key: string, value: mixed} $row */
                $values[$this->id((string) $row->group, (string) $row->key)] = $row->value === null ? null : (string) $row->value;
            }

            return $values;
        });
    }

    /** Resolved on every access: the scoped memo is replaced between jobs while this repository lives on. */
    private function memo(): RequestMemo
    {
        return app(RequestMemo::class);
    }

    /** Group and key joined by a byte neither can contain, so "a.b" + "c" never meets "a" + "b.c". */
    private function id(string $group, string $key): string
    {
        return $group."\0".$key;
    }

    private function encode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR);
        }

        return (string) $value;
    }

    private function decode(?string $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value === '1' || $value === '0') {
            return $value;
        }

        if (str_starts_with($value, '{') || str_starts_with($value, '[')) {
            try {
                return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return $value;
            }
        }

        return $value;
    }
}
