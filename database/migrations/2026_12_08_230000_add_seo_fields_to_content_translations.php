<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['page_translations', 'article_translations'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('seo_title', 70)->nullable();
                $table->string('focus_keyword', 100)->nullable();
                $table->boolean('noindex')->default(false);
                $table->foreignId('og_image_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('og_image_media_id');
                $table->dropColumn(['seo_title', 'focus_keyword', 'noindex']);
            });
        }
    }
};
