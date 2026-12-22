<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expand only: every AI provider keeps its own settings and key (owner
 * approval 2026-12-22). `ai_settings` stays the row of the active provider,
 * so earlier code keeps working. The key already saved there is copied; the
 * ciphertext moves as it is, so no key is decrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_provider_credentials', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32)->unique();
            $table->text('api_key')->nullable();
            $table->string('model', 191)->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('region', 32)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('ai_provider_credentials')->insertUsing(
            ['provider', 'api_key', 'model', 'url', 'region', 'updated_by', 'created_at', 'updated_at'],
            DB::table('ai_settings')
                ->whereNotNull('provider')
                ->select(['provider', 'api_key', 'model', 'url', 'region', 'updated_by', 'created_at', 'updated_at']),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_provider_credentials');
    }
};
