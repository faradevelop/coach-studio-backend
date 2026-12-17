<?php // database/factories/ExerciseFactory.php (جایگزین کامل)
namespace Database\Factories;

use App\Enums\BodyPart;
use App\Enums\Difficulty;
use App\Enums\ExerciseCategory;
use App\Enums\ForceType;
use App\Enums\Mechanic;
use App\Models\Exercise;
use Illuminate\Database\Eloquent\Factories\Factory;

class ExerciseFactory extends Factory
{
    protected $model = Exercise::class;

    public function definition(): array
    {
        return [
            'category' => ExerciseCategory::Strength->value,
            'force_type' => ForceType::Push->value,
            'mechanic' => Mechanic::Compound->value,
            'difficulty' => Difficulty::Beginner->value,
            'body_part' => BodyPart::Chest->value,
            'is_unilateral' => false,
            'met' => 5.0,
            'is_active' => true,
        ];
    }

    /** Every exercise gets an English name; use named() to choose it. */
    public function configure(): static
    {
        return $this->afterCreating(function (Exercise $exercise) {
            if (! $exercise->translations()->where('locale', 'en')->exists()) {
                $exercise->translations()->create([
                    'locale' => 'en',
                    'name' => fake()->words(2, true),
                    'tips' => [],
                    'origin' => 'manual',
                ]);
            }
        });
    }

    public function named(string $name, ?string $nameFa = null): static
    {
        return $this->afterCreating(function (Exercise $exercise) use ($name, $nameFa) {
            $exercise->translations()->updateOrCreate(
                ['locale' => 'en'],
                ['name' => $name, 'tips' => [], 'origin' => 'manual']
            );

            if ($nameFa !== null) {
                $exercise->translations()->updateOrCreate(
                    ['locale' => 'fa'],
                    ['name' => $nameFa, 'tips' => [], 'origin' => 'manual']
                );
            }
        });
    }

    public function fromDataset(?string $externalId = null, string $source = 'repdb-free'): static
    {
        return $this->state(fn () => [
            'source' => $source,
            'external_id' => $externalId ?? fake()->unique()->slug(3),
            'content_hash' => str_repeat('a', 64),
        ]);
    }
}
