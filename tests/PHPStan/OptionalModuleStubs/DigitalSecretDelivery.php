<?php

declare(strict_types=1);

// Analysis stub, read only by PHPStan when the Module is not on disk. See tests/PHPStan/optional-module-stubs.php.

namespace Agovena\Modules\DigitalDelivery\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 */
final class DigitalSecretDelivery extends Model
{
    public const STATUS_DELIVERED = 'delivered';

    public const SOURCE_POOL = 'pool';

    public function setPlainValue(string $plain): void {}
}
