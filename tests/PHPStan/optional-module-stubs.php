<?php

declare(strict_types=1);

/*
 * PHPStan bootstrap, so `composer analyse` does not depend on a local optional-packages checkout.
 *
 * The demo seeders (App\Console\Demo\Seeders) fill data for optional Modules and name their
 * classes. When the packages are discoverable (AGOVENA_OPTIONAL_PACKAGES_PATH, as in CI) the app
 * registers their real autoloading while Larastan boots it, before this file runs, so these stubs
 * are never read. Without them this last-resort autoloader serves minimal declarations of the
 * members the seeders use, instead of 21 unknown-class errors. Keep each stub in line with its
 * Module when a seeder starts using more of it.
 */

$stubs = [
    'Agovena\\Modules\\DigitalDelivery\\Models\\DigitalSecretDelivery' => 'DigitalSecretDelivery',
    'Agovena\\Modules\\DigitalDelivery\\Models\\DigitalSecretItem' => 'DigitalSecretItem',
    'Agovena\\Modules\\Digital\\Models\\DigitalAsset' => 'DigitalAsset',
    'Agovena\\Modules\\Digital\\Models\\DigitalEntitlement' => 'DigitalEntitlement',
    'Agovena\\Modules\\Domains\\Enums\\DomainRegistrationStatus' => 'DomainRegistrationStatus',
    'Agovena\\Modules\\Domains\\Models\\DomainRegistration' => 'DomainRegistration',
    'Agovena\\Modules\\Events\\Models\\EventTicket' => 'EventTicket',
    'Agovena\\Modules\\Events\\Models\\EventTicketType' => 'EventTicketType',
    'Agovena\\Modules\\Provisioning\\Enums\\ServiceInstanceStatus' => 'ServiceInstanceStatus',
    'Agovena\\Modules\\Provisioning\\Models\\ServiceInstance' => 'ServiceInstance',
];

spl_autoload_register(static function (string $class) use ($stubs): void {
    if (isset($stubs[$class])) {
        require_once __DIR__.'/OptionalModuleStubs/'.$stubs[$class].'.php';
    }
});
