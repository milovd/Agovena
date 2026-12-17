<?php

declare(strict_types=1);

namespace App\Agovena\Extensions;

enum ExtensionCategory: string
{
    case PaymentGateway = 'payment_gateway';
    case Provisioning = 'provisioning';
    case Shipping = 'shipping';
    case Authentication = 'authentication';
    case Storage = 'storage';
    case Notifications = 'notifications';
    case Analytics = 'analytics';
    case Tax = 'tax';
    case Domain = 'domain';
    case Importer = 'importer';
    case Other = 'other';

    public function labelKey(): string
    {
        return 'admin.extensions.categories.'.$this->value;
    }

    /**
     * Preferred first-party filesystem category folder under extensions/.
     * Not identity - discovery uses extension.json id.
     */
    public function directoryName(): string
    {
        return match ($this) {
            self::PaymentGateway => 'payments',
            self::Notifications => 'notifications',
            self::Domain => 'domains',
            self::Importer => 'importers',
            default => $this->value,
        };
    }
}
