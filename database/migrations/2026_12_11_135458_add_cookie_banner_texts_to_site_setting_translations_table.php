<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_setting_translations', function (Blueprint $table) {
            $table->string('cookie_banner_title', 80)->nullable();
            $table->string('cookie_banner_description', 400)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_setting_translations', function (Blueprint $table) {
            $table->dropColumn(['cookie_banner_title', 'cookie_banner_description']);
        });
    }
};
