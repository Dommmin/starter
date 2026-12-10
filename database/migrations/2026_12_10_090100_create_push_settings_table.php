<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand-only: the VAPID key pair of browser push, generated from the panel
 * (owner approval 2026-12-10). Singleton row; without it push is off. The
 * private key is stored encrypted with APP_KEY.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('push_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('public_key', 100)->nullable();
            $table->text('private_key')->nullable();
            $table->string('contact_email')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('push_settings');
    }
};
