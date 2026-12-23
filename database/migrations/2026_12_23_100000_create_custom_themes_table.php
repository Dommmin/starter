<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand only: themes made in the panel, as differences from a theme of
 * app/Themes (owner approval 2026-12-22).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_themes', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 120);
            $table->string('base_theme', 40);
            $table->json('settings');
            $table->json('overrides')->nullable();
            $table->text('custom_css')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_themes');
    }
};
