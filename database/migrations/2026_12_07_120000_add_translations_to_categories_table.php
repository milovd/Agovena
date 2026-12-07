<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Category name per extra store language: {locale: {name: text}}. */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->json('translations')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('translations');
        });
    }
};
