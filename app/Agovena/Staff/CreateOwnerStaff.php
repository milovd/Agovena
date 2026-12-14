<?php

declare(strict_types=1);

namespace App\Agovena\Staff;

use App\Agovena\Auth\ManageUserSessions;
use App\Agovena\Auth\RevokeApiTokens;
use App\Agovena\Installation\InstallationException;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

final class CreateOwnerStaff
{
    public function __construct(
        private readonly SyncRegisteredPermissions $sync,
        private readonly RevokeApiTokens $tokens,
        private readonly ManageUserSessions $sessions,
    ) {}

    /**
     * Create or update the owner user and sync the owner role permissions. For an existing
     * email this is a password reset: its API tokens, sessions and remember-me cookies end.
     *
     * @param  bool  $refuseIfOwnerExists  When true (installer), refuse if another owner email already exists.
     */
    public function __invoke(
        string $name,
        string $email,
        string $password,
        bool $refuseIfOwnerExists = false,
    ): User {
        ($this->sync)(force: true);

        $email = strtolower(trim($email));

        if ($refuseIfOwnerExists) {
            $existingOwner = User::query()
                ->whereHas('roles', static fn ($q) => $q->where('name', 'owner')->where('guard_name', User::GUARD))
                ->where('email', '!=', $email)
                ->exists();

            if ($existingOwner) {
                throw InstallationException::ownerAlreadyExists();
            }
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make($password),
            ],
        );
        $user->forceFill(['email_verified_at' => now()])->save();

        if (! $user->wasRecentlyCreated) {
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            $this->tokens->afterPasswordChange($user);
            $this->sessions->revokeAll($user);
        }

        Role::findOrCreate('owner', User::GUARD);
        $user->syncRoles(['owner']);

        return $user;
    }
}
