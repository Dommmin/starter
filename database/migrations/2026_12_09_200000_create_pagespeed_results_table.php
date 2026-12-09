<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expand-only: history of the scheduled PageSpeed Insights runs (owner
 * approval 2026-12-09). Holds public URLs and Core Web Vitals numbers only.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pagespeed_results', function (Blueprint $table) {
            $table->id();
            $table->string('url', 2048);
            $table->string('strategy', 10);
            $table->unsignedTinyInteger('performance_score')->nullable();
            $table->unsignedInteger('lcp_ms')->nullable();
            $table->decimal('cls', 6, 3)->nullable();
            $table->unsignedInteger('tbt_ms')->nullable();
            $table->unsignedInteger('inp_ms')->nullable();
            $table->timestamp('checked_at');

            $table->index(['url', 'strategy', 'checked_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pagespeed_results');
    }
};
