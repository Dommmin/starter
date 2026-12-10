<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable();
        });

        Schema::table('site_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('lead_reminder_hours')->default(24);
        });

        // Messages from before the feature are never reminded about, so the
        // first run after a deployment does not list the whole archive.
        DB::table('contact_messages')->update(['reminded_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropColumn('reminded_at');
        });

        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn('lead_reminder_hours');
        });
    }
};
