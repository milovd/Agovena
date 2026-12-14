<?php

declare(strict_types=1);

// Analysis stub, read only by PHPStan when the Module is not on disk. See tests/PHPStan/optional-module-stubs.php.

namespace Agovena\Modules\Provisioning\Models;

use App\Models\Customer;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 */
final class ServiceInstance extends Model
{
    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
