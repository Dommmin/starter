<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional settings of the panel AI provider. Expand only: existing rows
     * keep the package default model and need no address or region.
     */
    public function up(): void
    {
        Schema::table('ai_settings', function (Blueprint $table): void {
            $table->string('model', 191)->nullable()->after('provider');
            $table->string('url', 2048)->nullable()->after('model');
            $table->string('region', 32)->nullable()->after('url');
        });
    }

    public function down(): void
    {
        Schema::table('ai_settings', function (Blueprint $table): void {
            $table->dropColumn(['model', 'url', 'region']);
        });
    }
};
