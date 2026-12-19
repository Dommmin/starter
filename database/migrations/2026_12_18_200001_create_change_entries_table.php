<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand-only: one record changed by a change set, with the state of its
 * fields before and after the change (owner approval 2026-12-18). Snapshots
 * are cleared after the retention period and `pruned_at` is set; the entry
 * itself stays.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('change_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('change_set_id')->constrained('change_sets')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('operation', 16);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamp('pruned_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->unique(['change_set_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('change_entries');
    }
};
