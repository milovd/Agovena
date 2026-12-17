<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The package lock: per installed package the commit its files came from and a sha256 over its
 * file tree, so Core can tell when the installed files no longer match what was installed. It
 * lives on the package row, so a failed package operation restores it with the rest of the row.
 * Existing packages get their lock from agovena:upgrade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agovena_packages', function (Blueprint $table): void {
            $table->string('lock_basis', 16)->nullable()->after('install_path');
            $table->string('source_commit', 64)->nullable()->after('lock_basis');
            $table->string('tree_sha256', 64)->nullable()->after('source_commit');
            $table->timestamp('locked_at')->nullable()->after('tree_sha256');
        });
    }

    public function down(): void
    {
        Schema::table('agovena_packages', function (Blueprint $table): void {
            $table->dropColumn(['lock_basis', 'source_commit', 'tree_sha256', 'locked_at']);
        });
    }
};
