<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Outbound webhook URLs are encrypted at rest, like their signing secrets: a Discord webhook URL
 * is itself the credential (anyone who has it can post to the channel), and other endpoints often
 * carry a token in the path or query. Rows that already decrypt are left alone, so the migration
 * can run again safely. The column is already `text`, wide enough for the encrypted value.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('webhook_endpoints')->select(['id', 'url'])->orderBy('id')->each(function (object $row): void {
            $url = (string) $row->url;
            if ($url === '' || $this->decrypts($url)) {
                return;
            }

            DB::table('webhook_endpoints')->where('id', $row->id)->update(['url' => Crypt::encryptString($url)]);
        });
    }

    public function down(): void
    {
        DB::table('webhook_endpoints')->select(['id', 'url'])->orderBy('id')->each(function (object $row): void {
            $url = (string) $row->url;
            if ($url === '' || ! $this->decrypts($url)) {
                return;
            }

            DB::table('webhook_endpoints')->where('id', $row->id)->update(['url' => Crypt::decryptString($url)]);
        });
    }

    private function decrypts(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
