<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand-only: the change log of programmatic content changes (owner approval
 * 2026-12-18). One set is one recorded run of the program; a set with
 * `source = undo` reverts the set it points to. `conversation_id` gets its
 * foreign key in P3, when the conversations table exists.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('change_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('conversation_id', 36)->nullable()->index();
            $table->string('source', 16);
            $table->string('status', 16)->default('open');
            $table->string('summary', 255)->nullable();
            $table->foreignId('reverts_change_set_id')->nullable()->constrained('change_sets')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('change_sets');
    }
};
