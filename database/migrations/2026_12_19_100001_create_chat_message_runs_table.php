<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand-only: the state of one chat message run, which the laravel/ai
 * conversation tables do not keep (owner approval 2026-12-18). Only the
 * error code is stored, never the prompt or the answer.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('chat_message_runs', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('change_set_id')->nullable()->constrained('change_sets')->nullOnDelete();
            $table->string('status', 16);
            $table->string('error', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_message_runs');
    }
};
