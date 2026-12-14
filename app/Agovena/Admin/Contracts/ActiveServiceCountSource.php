<?php

declare(strict_types=1);

namespace App\Agovena\Admin\Contracts;

use App\Models\User;

/**
 * A Module's count of active services, offered to the Admin through ActiveServiceCounts.
 * The Module registers it when it boots, so a surface shows the number without knowing the
 * Module's tables. The fixed dashboard KPI row no longer has an Active services card: a count
 * that only means something with a Module belongs in a Module widget, not in the fixed row.
 */
interface ActiveServiceCountSource
{
    /** The id of the Module this count belongs to. */
    public function moduleId(): string;

    /** Active services right now, or null when the count is not available. */
    public function count(): ?int;

    /** Where the count links to for this staff user, or null for no link. */
    public function href(?User $user): ?string;
}
