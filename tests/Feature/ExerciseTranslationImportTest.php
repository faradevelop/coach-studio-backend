<?php

namespace Tests\Feature;

use App\Enums\ContentLocale;
use App\Models\Equipment;
use App\Models\Exercise;
use App\Models\ExerciseTranslation;
use App\Models\Muscle;
use App\Models\User;
use App\Services\ExerciseDataset\DatasetFile;
use App\Services\ExerciseDataset\DatasetImportException;
use App\Services\ExerciseDataset\ExerciseDatasetImporter;
use App\Services\ExerciseDataset\ExerciseTranslationImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExerciseTranslationImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $json = file_get_contents(base_path('tests/Fixtures/repdb_sample.json'));
        app(ExerciseDatasetImporter::class)->import(DatasetFile::fromJson($json));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'locale' => 'fa',
            'origin' => 'machine',
            'exercises' => [
                'ab-wheel-rollout' => ['name' => 'غلتک شکم', 'tips' => ['شکم را سفت کنید.']],
                'savasana' => ['name' => 'حالت جسد'],
            ],
            'muscles' => ['latissimus_dorsi' => ['name_fa' => 'پشتی بزرگ']],
            'equipment' => ['ab_wheel' => ['name_fa' => 'چرخ شکم']],
        ], $overrides);
    }

    private function importer(): ExerciseTranslationImporter
    {
        return app(ExerciseTranslationImporter::class);
    }

    public function test_persian_names_are_imported(): void
    {
        $report = $this->importer()->import($this->payload(), 'repdb-free');

        $this->assertSame(2, $report->created);
        $e = Exercise::where('external_id', 'ab-wheel-rollout')->firstOrFail();
        $this->assertSame('غلتک شکم', $e->localized(ContentLocale::Fa)['name']);
        $this->assertSame(['شکم را سفت کنید.'], $e->localized(ContentLocale::Fa)['tips']);
        $this->assertSame('پشتی بزرگ', Muscle::where('slug', 'latissimus_dorsi')->value('name_fa'));
        $this->assertSame('چرخ شکم', Equipment::where('slug', 'ab_wheel')->value('name_fa'));
        $this->assertDatabaseHas('exercise_translations', ['exercise_id' => $e->id, 'locale' => 'fa', 'origin' => 'machine']);
    }

    public function test_arabic_letters_are_normalized(): void
    {
        $this->importer()->import($this->payload([
            'exercises' => ['savasana' => ['name' => 'حالت جسد كامل ي']],
            'muscles' => [], 'equipment' => [],
        ]), 'repdb-free');

        $e = Exercise::where('external_id', 'savasana')->firstOrFail();
        $this->assertSame('حالت جسد کامل ی', $e->localized(ContentLocale::Fa)['name']);
    }

    public function test_rerun_is_idempotent_and_dry_run_saves_nothing(): void
    {
        $this->importer()->import($this->payload(), 'repdb-free', dryRun: true);
        $this->assertSame(0, ExerciseTranslation::where('locale', 'fa')->count());

        $this->importer()->import($this->payload(), 'repdb-free');
        $again = $this->importer()->import($this->payload(), 'repdb-free');

        $this->assertSame(0, $again->created);
        $this->assertSame(2, $again->unchanged);
        $this->assertSame(2, ExerciseTranslation::where('locale', 'fa')->count());
    }

    public function test_manual_translation_is_protected_unless_overwrite_is_requested(): void
    {
        $e = Exercise::where('external_id', 'savasana')->firstOrFail();
        ExerciseTranslation::create(['exercise_id' => $e->id, 'locale' => 'fa', 'name' => 'دستی', 'tips' => [], 'origin' => 'manual']);

        $skipped = $this->importer()->import($this->payload(), 'repdb-free');
        $this->assertSame(1, $skipped->skippedManual);
        $this->assertSame('دستی', $e->fresh()->localized(ContentLocale::Fa)['name']);

        $this->importer()->import($this->payload(), 'repdb-free', overwriteManual: true);
        $this->assertSame('حالت جسد', $e->fresh()->localized(ContentLocale::Fa)['name']);
    }

    public function test_unknown_slugs_are_reported_but_do_not_fail_the_import(): void
    {
        $report = $this->importer()->import($this->payload([
            'exercises' => ['ghost' => ['name' => 'شبح']],
            'muscles' => ['nope' => ['name_fa' => 'هیچ']],
            'equipment' => ['nothing' => ['name_fa' => 'هیچ']],
        ]), 'repdb-free');

        $this->assertSame(['ghost'], $report->unknownExercises);
        $this->assertSame(['nope'], $report->unknownMuscles);
        $this->assertSame(['nothing'], $report->unknownEquipment);
    }

    public function test_invalid_structure_fails_the_whole_file(): void
    {
        $this->expectException(DatasetImportException::class);

        $this->importer()->import($this->payload(['locale' => 'de']), 'repdb-free');
    }

    public function test_api_returns_persian_when_available_and_falls_back_to_english(): void
    {
        $this->importer()->import($this->payload(['exercises' => ['savasana' => ['name' => 'حالت جسد']]]), 'repdb-free');
        Sanctum::actingAs(User::factory()->create());

        $byId = fn (string $q) => collect($this->getJson("/api/v1/exercises{$q}")->assertOk()->json('data'))->keyBy('externalId');

        $default = $byId('');
        $this->assertSame('حالت جسد', $default['savasana']['name']);
        $this->assertSame('fa', $default['savasana']['locale']);
        $this->assertSame('Ab Wheel Rollout', $default['ab-wheel-rollout']['name']); // fallback
        $this->assertSame('en', $default['ab-wheel-rollout']['locale']);

        $this->assertSame('Corpse Pose', $byId('?locale=en')['savasana']['name']);
        $this->getJson('/api/v1/exercises?locale=de')->assertStatus(422);
    }
}
