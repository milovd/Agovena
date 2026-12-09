<?php

declare(strict_types=1);

namespace App\Agovena\Catalog\Contracts;

use App\Agovena\Catalog\Capabilities\ProductProviderOption;

/**
 * A Module's list of providers a product can pick for one role, such as the
 * registrar of a domain product. The Module registers it with the
 * ProductProviderRegistry when it boots, so Core renders and validates the
 * choice without knowing the Module's classes.
 */
interface ProductProviderSource
{
    /** The role this source lists, for example ProductProviderRegistry::DOMAIN_REGISTRAR. */
    public function kind(): string;

    /**
     * The providers available right now. Read live: providers can register after boot.
     *
     * @return list<ProductProviderOption>
     */
    public function options(): array;
}
