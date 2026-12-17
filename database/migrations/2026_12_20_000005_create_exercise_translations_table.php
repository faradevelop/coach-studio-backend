<?php // database/migrations/2026_12_20_000005_create_exercise_translations_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercise_translations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')
                ->constrained('exercises')->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('locale', 5);          // 'en' | 'fa'
            $table->string('name', 255);
            $table->json('tips')->nullable();     // array of strings
            $table->string('origin', 20);         // dataset | machine | manual
            $table->timestamps();

            $table->unique(['exercise_id', 'locale'], 'uq_exercise_translations_locale');
            $table->index(['locale', 'name'], 'idx_exercise_translations_locale_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_translations');
    }
};
