<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Coordinates of the business for the click-to-load map and the
     * `GeoCoordinates` of the structured data. Both nullable, so the previous
     * release keeps running after a rollback and existing sites change nothing.
     */
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->decimal('map_latitude', 8, 6)->nullable();
            $table->decimal('map_longitude', 9, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['map_latitude', 'map_longitude']);
        });
    }
};
