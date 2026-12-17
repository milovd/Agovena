<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Imports from another platform (an importer Extension reads the source). A session keeps the
 * encrypted connection only until the import ran, the dry-run summary, the merchant's mapping
 * and the progress; every execution writes its rows to an import run of the session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 32);
            $table->string('status', 24)->index();
            $table->text('connection_details')->nullable();
            $table->timestamp('connection_expires_at')->nullable()->index();
            $table->json('options')->nullable();
            $table->json('preview')->nullable();
            $table->json('progress')->nullable();
            $table->json('result')->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('previewed_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->timestamps();
        });

        Schema::table('import_runs', function (Blueprint $table): void {
            $table->foreignId('source_import_id')->nullable()->after('id')->constrained('source_imports')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('import_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('source_import_id');
        });

        Schema::dropIfExists('source_imports');
    }
};
