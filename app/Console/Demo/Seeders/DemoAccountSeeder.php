<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use App\Agovena\Demo\DemoAccountPasswords;
use App\Agovena\Staff\CreateOwnerStaff;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The demo customer and owner staff account, or a catalog-only test customer with --skip-accounts.
 */
final class DemoAccountSeeder
{
    public function seed(?DemoAccountPasswords $passwords): Customer
    {
        if ($passwords === null) {
            $testUser = new User;
            $testUser->forceFill([
                'name' => 'Demo Seed Test Customer',
                'email' => 'demo-seed-test@agovena.test',
                'password' => Str::random(64),
                'email_verified_at' => now(),
            ])->save();

            return $testUser->ensureCustomer();
        }

        $demoUser = new User;
        $demoUser->forceFill([
            'name' => 'Demo Customer',
            'email' => 'demo@agovena.com',
            'password' => $passwords->customer,
            'email_verified_at' => now(),
        ])->save();
        $demoUser->ensureCustomer();

        $adminUser = app(CreateOwnerStaff::class)(
            name: 'Demo Admin',
            email: 'admin@agovena.com',
            password: $passwords->admin,
        );
        $adminUser->ensureCustomer();

        return $demoUser->customer()->firstOrFail();
    }
}
