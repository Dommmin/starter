<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_settings', function (Blueprint $table) {
            $table->string('delivery', 20)->default('app');
            $table->string('ses_region', 30)->nullable();
            $table->text('ses_smtp_username')->nullable();
            $table->text('ses_smtp_password')->nullable();
            $table->string('ses_configuration_set', 64)->nullable();
            $table->string('ses_sns_topic_arn', 256)->nullable();
            $table->unsignedSmallInteger('ses_rate_per_second')->default(10);
            $table->string('from_name', 100)->nullable();
            $table->string('from_address', 254)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_settings', function (Blueprint $table) {
            $table->dropColumn([
                'delivery',
                'ses_region',
                'ses_smtp_username',
                'ses_smtp_password',
                'ses_configuration_set',
                'ses_sns_topic_arn',
                'ses_rate_per_second',
                'from_name',
                'from_address',
            ]);
        });
    }
};
