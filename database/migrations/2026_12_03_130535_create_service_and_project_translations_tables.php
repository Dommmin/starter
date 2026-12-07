<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Other-language versions of services and projects. The record itself keeps
 * the default-language text, a translation row holds the same fields for one
 * more public language with its own slug (unique per language).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->string('locale', 12);
            $table->string('name');
            $table->text('description');
            $table->string('slug');
            $table->timestamps();
            $table->unique(['service_id', 'locale']);
            $table->unique(['locale', 'slug']);
        });

        Schema::create('project_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('locale', 12);
            $table->string('name');
            $table->text('problem');
            $table->text('solution');
            $table->text('outcome');
            $table->string('slug');
            $table->timestamps();
            $table->unique(['project_id', 'locale']);
            $table->unique(['locale', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_translations');
        Schema::dropIfExists('service_translations');
    }
};
