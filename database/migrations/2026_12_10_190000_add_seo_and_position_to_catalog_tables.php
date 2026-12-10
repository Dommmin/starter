<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEO fields of services and projects (the record holds the default
 * language, each translation its own texts; the sharing image is shared) and
 * a manual order. Position 0 for every row keeps the previous order
 * (newest first) until someone reorders the list.
 */
return new class extends Migration
{
    private const array RECORDS = ['services', 'projects'];

    private const array TRANSLATIONS = ['service_translations', 'project_translations'];

    public function up(): void
    {
        foreach ([...self::RECORDS, ...self::TRANSLATIONS] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('seo_title', 70)->nullable();
                $table->string('seo_description', 160)->nullable();
                $table->boolean('noindex')->default(false);
            });
        }

        foreach (self::RECORDS as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('og_image_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
                $table->unsignedInteger('position')->default(0);
                $table->index(['published', 'position']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::RECORDS as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropIndex(['published', 'position']);
                $table->dropConstrainedForeignId('og_image_media_id');
                $table->dropColumn('position');
            });
        }

        foreach ([...self::RECORDS, ...self::TRANSLATIONS] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['seo_title', 'seo_description', 'noindex']);
            });
        }
    }
};
