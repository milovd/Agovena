<?php

declare(strict_types=1);

namespace App\Agovena\Installation;

enum SetupTokenResult: string
{
    case Valid = 'valid';
    case Missing = 'missing';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case Claimed = 'claimed';
    case Throttled = 'throttled';
}
