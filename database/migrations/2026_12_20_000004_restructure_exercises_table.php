<?php // database/migrations/2026_12_20_000004_restructure_exercises_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // New NOT NULL columns can only be added to an empty table, and the
        // old text columns would be lost otherwise.
        if (DB::table('exercises')->exists()) {
            throw new RuntimeException(
                'The exercises table is not empty. Remove the exercises first, or run `php artisan migrate:fresh`.'
            );
        }

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropIndex('idx_exercises_active_name');
            $table->dropIndex('idx_exercises_type');
        });

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn([
                'name', 'type', 'equipment', 'image_url', 'video_url',
                'description', 'instructions', 'mistakes',
            ]);
        });

        Schema::table('exercises', function (Blueprint $table) {
            // Provenance: NULL/NULL = created manually by an admin.
            $table->string('source', 50)->nullable();
            $table->string('external_id', 150)->nullable();
            $table->char('content_hash', 64)->nullable();

            $table->string('category', 20);
            $table->string('force_type', 20);
            $table->string('mechanic', 20);
            $table->string('body_part', 20);
            $table->foreignUuid('equipment_id')->nullable()
                ->constrained('equipment')->restrictOnDelete()->cascadeOnUpdate();
            $table->boolean('is_unilateral')->default(false);
            $table->decimal('met', 4, 1)->nullable();

            $table->string('inactive_reason', 30)->nullable();
            $table->foreignUuid('last_seen_version_id')->nullable()
                ->constrained('dataset_versions')->nullOnDelete()->cascadeOnUpdate();

            $table->unique(['source', 'external_id'], 'uq_exercises_source_external');
            $table->index(['is_active', 'category'], 'idx_exercises_active_category');
            $table->index('body_part', 'idx_exercises_body_part');
            $table->index('updated_at', 'idx_exercises_updated'); // ?updatedSince
        });
    }

    public function down(): void
    {
        if (DB::table('exercises')->exists()) {
            throw new RuntimeException('Empty the exercises table before rolling this migration back.');
        }

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropForeign(['equipment_id']);
            $table->dropForeign(['last_seen_version_id']);
            $table->dropUnique('uq_exercises_source_external');
            $table->dropIndex('idx_exercises_active_category');
            $table->dropIndex('idx_exercises_body_part');
            $table->dropIndex('idx_exercises_updated');
        });

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn([
                'source', 'external_id', 'content_hash', 'category', 'force_type', 'mechanic',
                'body_part', 'equipment_id', 'is_unilateral', 'met', 'inactive_reason',
                'last_seen_version_id',
            ]);
        });

        Schema::table('exercises', function (Blueprint $table) {
            $table->string('name');
            $table->string('type', 20)->default('strength');
            $table->string('equipment', 100);
            $table->string('image_url', 2048)->nullable();
            $table->string('video_url', 2048)->nullable();
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            $table->text('mistakes')->nullable();
            $table->index(['is_active', 'name'], 'idx_exercises_active_name');
            $table->index('type', 'idx_exercises_type');
        });
    }
};
