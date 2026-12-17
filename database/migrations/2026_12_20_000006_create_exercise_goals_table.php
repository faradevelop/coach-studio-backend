<?php // database/migrations/2026_12_20_000006_create_exercise_goals_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercise_goals', function (Blueprint $table) {
            $table->foreignUuid('exercise_id')
                ->constrained('exercises')->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('goal', 20);

            $table->primary(['exercise_id', 'goal']);
            $table->index('goal', 'idx_exercise_goals_goal');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_goals');
    }
};
