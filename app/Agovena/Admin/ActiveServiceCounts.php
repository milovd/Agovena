<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Agovena\Admin\Contracts\ActiveServiceCountSource;
use App\Models\User;

/**
 * The active service counts Modules offer to the Admin dashboard. Modules register an
 * ActiveServiceCountSource; the dashboard reads the total from here.
 *
 * A fallback source only answers while no regular source has registered for its Module.
 * Core uses that to keep Modules that predate this registry working until they register
 * their own source.
 */
final class ActiveServiceCounts
{
    /** @var list<ActiveServiceCountSource> */
    private array $sources = [];

    /** @var list<ActiveServiceCountSource> */
    private array $fallbacks = [];

    public function register(ActiveServiceCountSource $source): void
    {
        $this->sources[] = $source;
    }

    public function registerFallback(ActiveServiceCountSource $source): void
    {
        $this->fallbacks[] = $source;
    }

    public function hasSourceFor(string $moduleId): bool
    {
        foreach ($this->sources as $source) {
            if ($source->moduleId() === $moduleId) {
                return true;
            }
        }

        return false;
    }

    /**
     * The summed count of every source that has one, linked to the first source that offers
     * a link to this user. Null when no source has a count.
     *
     * @return array{count: int, href: ?string}|null
     */
    public function summary(?User $user): ?array
    {
        $count = null;
        $href = null;
        foreach ($this->activeSources() as $source) {
            $sourceCount = $source->count();
            if ($sourceCount === null) {
                continue;
            }

            $count = ($count ?? 0) + $sourceCount;
            $href ??= $source->href($user);
        }

        return $count === null ? null : ['count' => $count, 'href' => $href];
    }

    /**
     * @return list<ActiveServiceCountSource>
     */
    private function activeSources(): array
    {
        $sources = $this->sources;
        foreach ($this->fallbacks as $fallback) {
            if (! $this->hasSourceFor($fallback->moduleId())) {
                $sources[] = $fallback;
            }
        }

        return $sources;
    }
}
