<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_magnets', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->json('content');
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->foreignId('cover_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->boolean('enabled')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('lead_magnet_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_magnet_id')->constrained('lead_magnets')->cascadeOnDelete();
            $table->foreignId('newsletter_subscriber_id')->constrained('newsletter_subscribers')->cascadeOnDelete();
            $table->string('source', 50);
            $table->timestamp('requested_at');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('first_downloaded_at')->nullable();

            // Named: the generated name is longer than the 64 characters MySQL allows.
            $table->unique(['lead_magnet_id', 'newsletter_subscriber_id'], 'lead_magnet_requests_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_magnet_requests');
        Schema::dropIfExists('lead_magnets');
    }
};
