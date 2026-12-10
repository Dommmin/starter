<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('source_page')->nullable();
            $table->string('source_landing')->nullable();
            $table->string('source_referrer')->nullable();
            $table->string('source_utm_source', 100)->nullable();
            $table->string('source_utm_medium', 100)->nullable();
            $table->string('source_utm_campaign', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropColumn([
                'source_page', 'source_landing', 'source_referrer',
                'source_utm_source', 'source_utm_medium', 'source_utm_campaign',
            ]);
        });
    }
};
