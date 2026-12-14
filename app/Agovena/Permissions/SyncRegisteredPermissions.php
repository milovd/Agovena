<?php

declare(strict_types=1);

namespace App\Agovena\Permissions;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\InMemoryAdminRegistrar;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class SyncRegisteredPermissions
{
    private const LOCK_KEY = 'agovena.registered_permissions.sync';

    private const FINGERPRINT_CACHE_KEY = 'agovena.registered_permissions.fingerprint';

    public function __construct(private readonly AdminRegistrar $admin) {}

    public function __invoke(bool $force = false): void
    {
        /** @var InMemoryAdminRegistrar $admin */
        $admin = $this->admin;
        $names = array_keys($admin->permissions());
        sort($names);
        $fingerprint = hash('sha256', implode("\0", $names));

        if (! $force && $this->isCurrent($names, $fingerprint)) {
            return;
        }

        // Several PHP workers can notice the same drift at once, for example right after a Module
        // changed the registry. Unserialised, they race on the unique permission and role links and
        // the loser fails with a constraint violation. The lock lets one worker write while the others
        // wait, and each one checks again once it holds the lock.
        Cache::lock(self::LOCK_KEY, 30)->block(15, function () use ($names, $fingerprint, $force): void {
            if (! $force && $this->isCurrent($names, $fingerprint)) {
                return;
            }

            $owner = Role::findOrCreate('owner', User::GUARD);

            foreach ($names as $name) {
                Permission::findOrCreate($name, User::GUARD);
            }

            $owner->syncPermissions($names);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Cache::forever(self::FINGERPRINT_CACHE_KEY, $fingerprint);
        });
    }

    /**
     * @param  list<string>  $names
     */
    private function isCurrent(array $names, string $fingerprint): bool
    {
        $owner = Role::findOrCreate('owner', User::GUARD);

        return $owner->permissions()->count() === count($names)
            && Cache::get(self::FINGERPRINT_CACHE_KEY) === $fingerprint;
    }
}
