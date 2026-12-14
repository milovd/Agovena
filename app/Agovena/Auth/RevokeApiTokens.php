<?php

declare(strict_types=1);

namespace App\Agovena\Auth;

use App\Models\User;

/**
 * Ends every API token of an account. Called whenever its password changes (own change,
 * reset link, a password set by staff, the owner command on an existing email): a token
 * copied before the change must not outlive the credentials it was issued under.
 */
final class RevokeApiTokens
{
    /**
     * @return int The number of tokens that were revoked.
     */
    public function afterPasswordChange(User $user): int
    {
        return (int) $user->tokens()->delete();
    }
}
