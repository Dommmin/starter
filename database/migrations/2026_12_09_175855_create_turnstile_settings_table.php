<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand-only: the Cloudflare Turnstile keys set from the panel (owner
 * approval 2026-12-09). Singleton row; without it, or without both keys,
 * Turnstile is off and the forms behave as before. The secret key is stored
 * encrypted with APP_KEY and kept apart from site_settings, which are cached
 * and shared with the frontend.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('turnstile_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('site_key', 100)->nullable();
            $table->text('secret_key')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('turnstile_settings');
    }
};
