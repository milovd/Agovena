<?php

declare(strict_types=1);

namespace App\Agovena\Admin\Contracts;

use App\Models\User;

/**
 * A Module's count of active services for the Admin dashboard "Active services" tile.
 * The Module registers it with ActiveServiceCounts when it boots, so the dashboard
 * shows the number without knowing the Module's tables.
 */
interface ActiveServiceCountSource
{
    /** The id of the Module this count belongs to. */
    public function moduleId(): string;

    /** Active services right now, or null when the count is not available. */
    public function count(): ?int;

    /** Where the tile links to for this staff user, or null for no link. */
    public function href(?User $user): ?string;
}
