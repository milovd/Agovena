<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Menu item label per extra store language: {locale: {label: text}}. */
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->json('translations')->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('translations');
        });
    }
};
