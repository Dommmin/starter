<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['projects', 'project_translations'];

    private const array STORY = ['problem', 'solution', 'outcome'];

    /**
     * Add the rich text body and make the three story fields optional.
     */
    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->json('body')->nullable();
                foreach (self::STORY as $column) {
                    $table->text($column)->nullable()->change();
                }
            });
        }
    }

    /**
     * Rows saved without a story field get an empty text, because the
     * columns become required again.
     */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            foreach (self::STORY as $column) {
                DB::table($name)->whereNull($column)->update([$column => '']);
            }

            Schema::table($name, function (Blueprint $table): void {
                foreach (self::STORY as $column) {
                    $table->text($column)->nullable(false)->change();
                }
                $table->dropColumn('body');
            });
        }
    }
};
