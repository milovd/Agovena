<?php

declare(strict_types=1);

namespace App\Agovena\Admin\Contracts;

use App\Agovena\Admin\GettingStartedItem;

/**
 * A Module's step in the Admin getting started checklist. The Module registers it with
 * GettingStartedSteps when it boots; Core shows Module steps after its own store setup
 * steps and before the theme step.
 */
interface GettingStartedStepSource
{
    /** The id of the Module this step belongs to. */
    public function moduleId(): string;

    /**
     * Orders Module steps, lowest first, independent of the order Modules boot in.
     * First-party steps use 100 (provisioning), 200 (downloads) and 300 (digital delivery).
     */
    public function position(): int;

    /** The step as it stands right now, or null when it does not apply. */
    public function item(): ?GettingStartedItem;
}
