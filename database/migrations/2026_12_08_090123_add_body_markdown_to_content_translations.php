<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Markdown body of a translation, next to the Tiptap JSON document in
     * `body`. At most one of the two columns holds content; existing rows
     * keep `body` and are not touched by this migration.
     */
    public function up(): void
    {
        Schema::table('page_translations', function (Blueprint $table): void {
            $table->text('body_markdown')->nullable()->after('body');
        });

        Schema::table('article_translations', function (Blueprint $table): void {
            $table->text('body_markdown')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('page_translations', function (Blueprint $table): void {
            $table->dropColumn('body_markdown');
        });

        Schema::table('article_translations', function (Blueprint $table): void {
            $table->dropColumn('body_markdown');
        });
    }
};
