<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_ctas', function (Blueprint $table) {
            $table->id();
            $table->json('content');
            $table->boolean('is_default')->default(false);
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('article_cta_tag', function (Blueprint $table) {
            $table->foreignId('article_cta_id')->constrained('article_ctas')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['article_cta_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_cta_tag');
        Schema::dropIfExists('article_ctas');
    }
};
