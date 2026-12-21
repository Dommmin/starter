<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            // Comma-separated, up to five addresses each; null falls back to
            // OPS_ALERT_EMAIL and REPORT_EMAIL.
            $table->string('ops_alert_emails', 500)->nullable();
            $table->string('ops_report_emails', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['ops_alert_emails', 'ops_report_emails']);
        });
    }
};
