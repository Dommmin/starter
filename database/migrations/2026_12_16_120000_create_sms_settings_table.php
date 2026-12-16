<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand-only: the SMSAPI access of the System page (owner approval
 * 2026-12-16). Singleton row; the token is stored encrypted with APP_KEY and
 * kept apart from site_settings, which are cached and shared with the
 * frontend.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sms_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('api_token')->nullable();
            $table->string('sender_name', 11)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sms_settings');
    }
};
