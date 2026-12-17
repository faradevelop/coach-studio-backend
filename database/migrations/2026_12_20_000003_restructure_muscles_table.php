<?php // database/migrations/2026_12_20_000003_restructure_muscles_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('exercise_muscle')->exists()) {
            throw new RuntimeException(
                'exercise_muscle is not empty. Remove the exercises first, or run `php artisan migrate:fresh`.'
            );
        }

        // Reference data of the old catalog (muscle_catalog.json). The RepDB
        // catalog replaces it and is re-created by `exercises:import`.
        DB::table('muscles')->delete();

        Schema::table('muscles', function (Blueprint $table) {
            $table->dropForeign(['muscle_group_id']);
            $table->dropIndex('idx_muscles_group_sort');
        });

        Schema::table('muscles', function (Blueprint $table) {
            $table->dropColumn(['muscle_group_id', 'name_en', 'sort_order']);
            $table->string('name_fa', 100)->nullable(); // `name` is now the English name
            $table->string('region', 20);               // = body part slug
            $table->index('region', 'idx_muscles_region');
        });

        Schema::dropIfExists('muscle_groups');
    }

    public function down(): void
    {
        if (DB::table('muscles')->exists()) {
            throw new RuntimeException('Empty the muscles table before rolling this migration back.');
        }

        Schema::create('muscle_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 100)->unique();
            $table->string('name', 100);
            $table->string('name_en', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('sort_order', 'idx_muscle_groups_sort');
        });

        Schema::table('muscles', function (Blueprint $table) {
            $table->dropIndex('idx_muscles_region');
            $table->dropColumn(['name_fa', 'region']);
        });

        Schema::table('muscles', function (Blueprint $table) {
            $table->foreignUuid('muscle_group_id')
                ->constrained('muscle_groups')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('name_en', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->index(['muscle_group_id', 'sort_order'], 'idx_muscles_group_sort');
        });
    }
};
