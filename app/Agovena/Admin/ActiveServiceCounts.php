<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Agovena\Admin\Contracts\ActiveServiceCountSource;
use App\Models\User;

/**
 * The active service counts Modules offer to the Admin dashboard. Modules register an
 * ActiveServiceCountSource; the dashboard reads the total from here.
 */
final class ActiveServiceCounts
{
    /** @var list<ActiveServiceCountSource> */
    private array $sources = [];

    public function register(ActiveServiceCountSource $source): void
    {
        $this->sources[] = $source;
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
        foreach ($this->sources as $source) {
            $sourceCount = $source->count();
            if ($sourceCount === null) {
                continue;
            }

            $count = ($count ?? 0) + $sourceCount;
            $href ??= $source->href($user);
        }

        return $count === null ? null : ['count' => $count, 'href' => $href];
    }
}
