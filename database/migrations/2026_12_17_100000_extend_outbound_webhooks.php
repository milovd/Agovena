<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks for v0.1.0: customer details are an opt-in per webhook (existing webhooks never sent
 * them, so they stay off), a rate limit reported by the endpoint pauses that webhook, and events
 * that must be sent only once (an overdue invoice, a package version) leave a marker.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_endpoints', function (Blueprint $table): void {
            $table->boolean('include_personal_data')->default(false)->after('events');
            $table->timestamp('rate_limited_until')->nullable()->after('last_delivered_at');
        });

        Schema::create('webhook_event_markers', function (Blueprint $table): void {
            $table->id();
            $table->string('event_type', 64);
            $table->string('dedupe_key', 191);
            $table->timestamp('created_at')->nullable();
            $table->unique(['event_type', 'dedupe_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_event_markers');

        Schema::table('webhook_endpoints', function (Blueprint $table): void {
            $table->dropColumn(['include_personal_data', 'rate_limited_until']);
        });
    }
};
