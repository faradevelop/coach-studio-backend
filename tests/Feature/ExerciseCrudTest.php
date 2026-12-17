<?php

namespace Tests\Feature;

use App\Enums\ContentLocale;
use App\Models\Equipment;
use App\Models\Exercise;
use App\Models\Muscle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExerciseCrudTest extends TestCase
{
    use RefreshDatabase;

    private function muscle(string $slug, string $region = 'chest'): Muscle
    {
        return Muscle::firstOrCreate(['slug' => $slug], ['name' => $slug, 'region' => $region]);
    }

    private function equipment(string $slug): Equipment
    {
        return Equipment::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
    }

    private function payload(array $primary, array $secondary = [], array $overrides = []): array
    {
        foreach (array_merge($primary, $secondary) as $s) {
            $this->muscle($s);
        }

        $base = [
            'name' => 'Bench Press', 'category' => 'strength', 'forceType' => 'push',
            'mechanic' => 'compound', 'difficulty' => 'beginner', 'bodyPart' => 'chest',
            'primaryMuscleSlugs' => $primary,
        ];
        if ($secondary !== []) {
            $base['secondaryMuscleSlugs'] = $secondary;
        }

        return array_merge($base, $overrides);
    }

    private function exercise(string $name, array $attrs, array $primary, array $secondary = [], array $goals = []): Exercise
    {
        $e = Exercise::factory()->named($name)->create($attrs);
        $payload = [];
        foreach ($primary as $s) { $payload[$this->muscle($s)->id] = ['role' => 'primary']; }
        foreach ($secondary as $s) { $payload[$this->muscle($s)->id] = ['role' => 'secondary']; }
        $e->muscles()->sync($payload);
        foreach ($goals as $g) { $e->goals()->create(['goal' => $g]); }

        return $e;
    }

    private function slugs(Exercise $e, string $role): array
    {
        return $e->fresh()->muscles
            ->filter(fn ($m) => $m->pivot->role === $role)
            ->pluck('slug')->sort()->values()->all();
    }

    private function names(string $query = ''): array
    {
        $sep = $query === '' ? '?' : '&';

        return collect($this->getJson('/api/v1/exercises'.$query.$sep.'locale=en')->assertOk()->json('data'))
            ->pluck('name')->sort()->values()->all();
    }

    private function seedCatalog(): void
    {
        $barbell = $this->equipment('barbell')->id;
        $dumbbell = $this->equipment('dumbbell')->id;

        $this->exercise('Bench Press', ['equipment_id' => $barbell], ['chest'], ['triceps'], ['strength']);
        $this->exercise('Incline Bench', ['difficulty' => 'advanced', 'equipment_id' => $dumbbell], ['chest'], [], ['hypertrophy']);
        $this->exercise('Running', ['category' => 'cardio', 'mechanic' => 'isolation', 'force_type' => 'dynamic', 'body_part' => 'full_body'], ['quadriceps'], [], ['endurance']);
        $this->exercise('Squat', ['equipment_id' => $barbell, 'body_part' => 'upper_legs'], ['quadriceps', 'glutes'], [], ['strength', 'hypertrophy']);
        Sanctum::actingAs(User::factory()->create());
    }

    // ------------------------------------------------------- manual create

    public function test_create_with_primary_and_secondary_muscles_goals_and_equipment(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->equipment('barbell');

        $id = $this->postJson('/api/v1/exercises', $this->payload(['chest', 'shoulders'], ['triceps'], [
            'goals' => ['strength', 'hypertrophy'], 'equipmentSlug' => 'barbell', 'met' => 5.5, 'isUnilateral' => false,
            'tips' => ['Keep your back flat.'], 'nameFa' => 'پرس سينه', 'tipsFa' => ['کمر صاف']
        ]))
            ->assertStatus(201)
            ->assertJsonCount(2, 'data.primaryMuscles')
            ->assertJsonCount(1, 'data.secondaryMuscles')
            ->assertJsonPath('data.source', null)
            ->assertJsonPath('data.name', 'پرس سینه') // Persian by default, letters normalized
            ->assertJsonPath('data.locale', 'fa')
            ->assertJsonPath('data.goals', ['hypertrophy', 'strength'])
            ->assertJsonPath('data.equipment.slug', 'barbell')
            ->assertJsonPath('data.met', 5.5)
            ->assertJsonCount(2, 'data.translations')
            ->json('data.id');

        $e = Exercise::findOrFail($id);
        $this->assertSame(['chest', 'shoulders'], $this->slugs($e, 'primary'));
        $this->assertSame(['triceps'], $this->slugs($e, 'secondary'));
        $this->assertSame('Bench Press', $e->localized(ContentLocale::En)['name']);
    }

    public function test_optional_fields_can_be_omitted(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/exercises', $this->payload(['chest']))
            ->assertStatus(201)
            ->assertJsonCount(1, 'data.primaryMuscles')
            ->assertJsonCount(0, 'data.secondaryMuscles')
            ->assertJsonPath('data.equipment', null)
            ->assertJsonPath('data.goals', [])
            ->assertJsonPath('data.locale', 'en');

        $this->postJson('/api/v1/exercises', $this->payload(['chest'], [], ['secondaryMuscleSlugs' => null]))->assertStatus(201);
        $this->postJson('/api/v1/exercises', $this->payload(['chest'], [], ['secondaryMuscleSlugs' => []]))->assertStatus(201);
    }

    public function test_primary_muscles_and_core_fields_are_required(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $noPrimary = $this->payload(['chest']);
        unset($noPrimary['primaryMuscleSlugs']);
        $this->postJson('/api/v1/exercises', $noPrimary)->assertStatus(422);
        $this->postJson('/api/v1/exercises', $this->payload(['chest'], [], ['primaryMuscleSlugs' => []]))->assertStatus(422);

        foreach (['name', 'category', 'forceType', 'mechanic', 'difficulty', 'bodyPart'] as $field) {
            $payload = $this->payload(['chest']);
            unset($payload[$field]);
            $this->postJson('/api/v1/exercises', $payload)->assertStatus(422)->assertJsonStructure(['errors' => [$field]]);
        }
    }

    public function test_a_muscle_cannot_be_both_primary_and_secondary(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/exercises', $this->payload(['chest'], ['chest']))
            ->assertStatus(422)->assertJsonStructure(['errors' => ['secondaryMuscleSlugs']]);

        $this->assertSame(0, Exercise::count());
    }

    public function test_unknown_and_duplicate_slugs_are_rejected(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/exercises', $this->payload(['chest'], [], ['secondaryMuscleSlugs' => ['ghost']]))->assertStatus(422);
        $this->postJson('/api/v1/exercises', $this->payload(['chest', 'chest']))->assertStatus(422);
        $this->postJson('/api/v1/exercises', $this->payload(['chest'], [], ['equipmentSlug' => 'ghost']))->assertStatus(422);
        $this->postJson('/api/v1/exercises', $this->payload(['chest'], [], ['goals' => ['strength', 'strength']]))->assertStatus(422);
    }

    #[DataProvider('muscleSets')]
    public function test_update_synchronizes_muscles(array $before, array $after): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $exercise = $this->exercise('X', [], $before[0], $before[1]);

        $this->putJson("/api/v1/exercises/{$exercise->id}", $this->payload($after[0], $after[1], ['name' => 'X']))->assertOk();

        sort($after[0]);
        sort($after[1]);
        $this->assertSame($after[0], $this->slugs($exercise, 'primary'));
        $this->assertSame($after[1], $this->slugs($exercise, 'secondary'));
    }

    public static function muscleSets(): array
    {
        return [
            'add secondary' => [[['chest'], []], [['chest'], ['triceps']]],
            'remove secondary' => [[['chest'], ['triceps']], [['chest'], []]],
            'swap roles' => [[['chest'], ['triceps']], [['triceps'], ['chest']]],
            'replace all' => [[['chest', 'triceps'], ['biceps']], [['shoulders'], ['forearms']]],
        ];
    }

    public function test_manual_update_is_a_full_replacement(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $e = $this->exercise('Old', [], ['chest'], [], ['strength']);
        $e->translations()->create(['locale' => 'fa', 'name' => 'قدیمی', 'tips' => [], 'origin' => 'manual']);

        $this->putJson("/api/v1/exercises/{$e->id}", $this->payload(['chest'], [], ['name' => 'New', 'category' => 'cardio']))
            ->assertOk()
            ->assertJsonPath('data.category', 'cardio')
            ->assertJsonPath('data.goals', []);

        $this->assertSame('New', $e->fresh()->localized(ContentLocale::En)['name']);
        $this->assertDatabaseMissing('exercise_translations', ['exercise_id' => $e->id, 'locale' => 'fa']);
        $this->assertSame(0, $e->goals()->count());
    }

    public function test_show_returns_all_fields_for_a_coach_without_admin_data(): void
    {
        $e = $this->exercise('X', ['category' => 'cardio', 'equipment_id' => $this->equipment('rower')->id], ['chest', 'triceps'], ['shoulders'], ['endurance']);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/exercises/{$e->id}")->assertOk()
            ->assertJsonPath('data.category', 'cardio')
            ->assertJsonPath('data.equipment.slug', 'rower')
            ->assertJsonPath('data.goals', ['endurance'])
            ->assertJsonCount(2, 'data.primaryMuscles')
            ->assertJsonPath('data.secondaryMuscles.0.slug', 'shoulders')
            ->assertJsonPath('data.secondaryMuscles.0.region', 'chest')
            ->assertJsonMissingPath('data.translations')
            ->assertJsonMissingPath('data.inactiveReason');
    }

    public function test_soft_delete_keeps_relations_and_hides_the_exercise_from_the_list(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $e = $this->exercise('X', [], ['chest', 'triceps'], ['shoulders']);

        $this->deleteJson("/api/v1/exercises/{$e->id}")->assertOk();

        $this->assertDatabaseHas('exercises', ['id' => $e->id, 'is_active' => false, 'inactive_reason' => 'manual']);
        $this->assertSame(3, DB::table('exercise_muscle')->where('exercise_id', $e->id)->count());
        $this->assertNotContains('X', $this->names());
        $this->getJson("/api/v1/exercises/{$e->id}")->assertOk()->assertJsonPath('data.isActive', false);
    }

    // ---------------------------------------------------- dataset exercises

    public function test_admin_can_only_change_activity_and_persian_text_of_a_dataset_exercise(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $e = Exercise::factory()->fromDataset('ab-wheel-rollout')->named('Ab Wheel Rollout')->create();

        $this->putJson("/api/v1/exercises/{$e->id}", ['nameFa' => 'غلتک شکم', 'tipsFa' => ['نکته']])
            ->assertOk()
            ->assertJsonPath('data.name', 'غلتک شکم')
            ->assertJsonPath('data.tips', ['نکته']);
        $this->assertDatabaseHas('exercise_translations', ['exercise_id' => $e->id, 'locale' => 'fa', 'origin' => 'manual']);

        $this->putJson("/api/v1/exercises/{$e->id}", ['isActive' => false])->assertOk();
        $this->assertDatabaseHas('exercises', ['id' => $e->id, 'is_active' => false, 'inactive_reason' => 'manual']);

        $this->putJson("/api/v1/exercises/{$e->id}", ['isActive' => true])->assertOk();
        $this->assertDatabaseHas('exercises', ['id' => $e->id, 'is_active' => true, 'inactive_reason' => null]);

        $this->putJson("/api/v1/exercises/{$e->id}", ['nameFa' => null])->assertOk();
        $this->assertDatabaseMissing('exercise_translations', ['exercise_id' => $e->id, 'locale' => 'fa']);
    }

    public function test_dataset_managed_fields_cannot_be_edited(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $e = Exercise::factory()->fromDataset()->named('Original')->create();

        $this->putJson("/api/v1/exercises/{$e->id}", ['category' => 'cardio', 'name' => 'Hacked'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['category', 'name']]);

        $this->assertSame('strength', $e->fresh()->category->value);
        $this->assertSame('Original', $e->fresh()->localized(ContentLocale::En)['name']);
    }

    public function test_persian_tips_need_a_persian_name(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $e = Exercise::factory()->fromDataset()->create();

        $this->putJson("/api/v1/exercises/{$e->id}", ['tipsFa' => ['نکته']])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['tipsFa']]);
    }

    public function test_admin_sees_translations_and_inactive_reason(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $e = Exercise::factory()->named('X', 'ایکس')->create();

        $this->getJson("/api/v1/exercises/{$e->id}")->assertOk()
            ->assertJsonCount(2, 'data.translations')
            ->assertJsonPath('data.inactiveReason', null);
    }

    // ----------------------------------------------------- filters (coach)

    public function test_filters(): void
    {
        $this->seedCatalog();

        $this->assertCount(4, $this->names());
        $this->assertSame(['Running'], $this->names('?category=cardio'));
        $this->assertSame(['Incline Bench'], $this->names('?difficulty=advanced'));
        $this->assertSame(['Running'], $this->names('?mechanic=isolation'));
        $this->assertSame(['Running'], $this->names('?forceType=dynamic'));
        $this->assertSame(['Squat'], $this->names('?bodyPart=upper_legs'));
        $this->assertSame(['Incline Bench'], $this->names('?equipment=dumbbell'));
        $this->assertSame(['Bench Press', 'Squat'], $this->names('?goal=strength'));
        $this->assertSame(['Bench Press', 'Incline Bench'], $this->names('?muscles=chest'));
        $this->assertSame(['Bench Press', 'Incline Bench', 'Squat'], $this->names('?muscles=chest,glutes'));
        $this->assertSame(['Bench Press', 'Squat'], $this->names('?category=strength&difficulty=beginner&equipment=barbell'));
        $this->assertSame(['Incline Bench'], $this->names('?search=bench&difficulty=advanced&muscles=chest'));
    }

    public function test_muscle_filter_matches_primary_muscles_only(): void
    {
        $this->seedCatalog();

        $this->assertSame([], $this->names('?muscles=triceps')); // only secondary on Bench Press
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $this->seedCatalog();

        foreach (['category=mobility', 'difficulty=Beginner', 'forceType=sideways', 'bodyPart=arms', 'goal=flying', 'updatedSince=notadate'] as $q) {
            $this->getJson("/api/v1/exercises?{$q}")->assertStatus(422);
        }
    }

    public function test_failed_muscle_sync_rolls_back_create_and_update(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $existing = $this->exercise('Original', [], ['chest']);
        $payload = $this->payload(['chest']);

        DB::listen(function ($query) {
            if (str_contains($query->sql, 'exercise_muscle')) {
                throw new \RuntimeException('boom');
            }
        });

        $this->postJson('/api/v1/exercises', $payload)->assertStatus(500);
        $this->putJson("/api/v1/exercises/{$existing->id}", $payload)->assertStatus(500);

        $this->assertDatabaseMissing('exercise_translations', ['name' => 'Bench Press']);
        $this->assertSame(1, Exercise::count());
        $this->assertSame('Original', $existing->fresh()->localized(ContentLocale::En)['name']);
    }
}
