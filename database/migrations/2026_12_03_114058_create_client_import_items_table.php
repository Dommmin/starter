<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('client_import_items', function (Blueprint $table) {
            $table->id();
            $table->string('project', 64);
            $table->string('kind', 16);
            $table->string('item_key', 64);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->string('state', 16)->default('pending');
            $table->unique(['project', 'kind', 'item_key']);
            $table->unique(['kind', 'target_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_import_items');
    }
};
