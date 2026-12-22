<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_ctas', function (Blueprint $table) {
            $table->foreignId('lead_magnet_id')->nullable()->constrained('lead_magnets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('article_ctas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_magnet_id');
        });
    }
};
