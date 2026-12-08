<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand-only: the Google Search Console connection set from the panel (owner
 * approval 2026-12-09). Singleton row; without it the statistics screen only
 * explains how to connect. The private key is stored encrypted with APP_KEY
 * and kept apart from site_settings, which are cached and shared with the
 * frontend.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('search_console_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('site_url');
            $table->string('client_email');
            $table->text('private_key');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('search_console_settings');
    }
};
