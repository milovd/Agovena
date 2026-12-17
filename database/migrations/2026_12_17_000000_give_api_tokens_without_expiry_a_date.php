<?php

declare(strict_types=1);

use App\Agovena\Api\ApiTokenExpiry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Since v0.1.0 every personal API token expires (AGOVENA_API_TOKEN_DEFAULT_DAYS, default 90).
 *
 * Tokens created before had no expiry. They are not revoked: they keep working and get the
 * default term, counted from the upgrade, so integrations have that long to move to a new token.
 * Admin, API tokens shows the date. With AGOVENA_API_TOKEN_MAX_DAYS=0 (no maximum) they are left
 * without expiry. Tokens that already had a date keep it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            return;
        }

        $expiry = new ApiTokenExpiry;
        if (! $expiry->required()) {
            return;
        }

        DB::table('personal_access_tokens')
            ->whereNull('expires_at')
            ->update(['expires_at' => $expiry->defaultDate()->utc()->format('Y-m-d H:i:s')]);
    }

    /** The tokens that had no expiry are not recorded, so they keep the date they got. */
    public function down(): void {}
};
