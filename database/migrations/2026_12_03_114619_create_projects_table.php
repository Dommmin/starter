<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('problem');
            $table->text('solution');
            $table->text('outcome');
            $table->foreignId('cover_media_id')->nullable()->index()->constrained('media_assets')->nullOnDelete();
            $table->string('slug')->unique();
            $table->boolean('published')->default(false);
            $table->timestamps();
        });

        Schema::create('project_service', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('service_id')->index()->constrained('services')->cascadeOnDelete();
            $table->primary(['project_id', 'service_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_service');
        Schema::dropIfExists('projects');
    }
};
