<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 254)->unique();
            $table->string('locale', 10);
            $table->string('status', 20);
            $table->string('source', 50)->nullable();
            $table->timestamp('consented_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'locale']);
        });

        Schema::create('newsletter_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('mailerlite_api_key')->nullable();
            $table->text('mailerlite_webhook_secret')->nullable();
            $table->string('mailerlite_group_id', 100)->nullable();
            $table->foreignId('lead_magnet_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('article_translations', function (Blueprint $table) {
            $table->timestamp('newsletter_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('article_translations', function (Blueprint $table) {
            $table->dropColumn('newsletter_sent_at');
        });

        Schema::dropIfExists('newsletter_settings');
        Schema::dropIfExists('newsletter_subscribers');
    }
};
