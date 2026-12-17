<?php // database/migrations/2026_12_20_000001_create_dataset_versions_and_imports_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dataset_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('source', 50);
            $table->unsignedSmallInteger('schema_version');
            $table->timestamp('generated_at')->nullable();
            $table->char('file_sha256', 64);
            $table->unsignedInteger('exercise_count')->default(0);
            $table->unsignedInteger('muscle_count')->default(0);
            $table->unsignedInteger('equipment_count')->default(0);
            $table->timestamps();

            // The same file can never create two versions.
            $table->unique(['source', 'file_sha256'], 'uq_dataset_versions_source_sha');
        });

        Schema::create('dataset_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('dataset_version_id')->nullable()
                ->constrained('dataset_versions')->nullOnDelete()->cascadeOnUpdate();
            $table->string('source', 50)->nullable();
            $table->char('file_sha256', 64);
            $table->string('status', 20);
            $table->boolean('forced')->default(false);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->unsignedInteger('deactivated_count')->default(0);
            $table->unsignedInteger('reactivated_count')->default(0);
            $table->text('error')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('started_at', 'idx_dataset_imports_started');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dataset_imports');
        Schema::dropIfExists('dataset_versions');
    }
};
