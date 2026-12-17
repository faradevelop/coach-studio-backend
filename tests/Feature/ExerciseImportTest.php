<?php

namespace Tests\Feature;

use App\Enums\ContentLocale;
use App\Enums\ImportStatus;
use App\Models\DatasetImport;
use App\Models\DatasetVersion;
use App\Models\Equipment;
use App\Models\Exercise;
use App\Models\ExerciseTranslation;
use App\Models\Muscle;
use App\Services\ExerciseDataset\DatasetFile;
use App\Services\ExerciseDataset\DatasetImportException;
use App\Services\ExerciseDataset\ExerciseDatasetImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExerciseImportTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = 'tests/Fixtures/repdb_sample.json';

    private function data(): array
    {
        return json_decode(file_get_contents(base_path(self::FIXTURE)), true, 512, JSON_THROW_ON_ERROR);
    }

    private function file(array $data): DatasetFile
    {
        return DatasetFile::fromJson(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function importer(): ExerciseDatasetImporter
    {
        return app(ExerciseDatasetImporter::class);
    }

    private function exercise(string $externalId): Exercise
    {
        return Exercise::where('external_id', $externalId)->firstOrFail();
    }

    public function test_imports_catalogs_exercises_and_relations(): void
    {
        $report = $this->importer()->import($this->file($this->data()));

        $this->assertSame(3, $report->created);
        $this->assertSame(3, Exercise::count());
        $this->assertSame(4, Muscle::count());
        $this->assertSame(2, Equipment::count());

        $e = $this->exercise('ab-wheel-rollout');
        $this->assertSame('repdb-free', $e->source);
        $this->assertSame('strength', $e->category->value);
        $this->assertSame('pull', $e->force_type->value);
        $this->assertSame('core', $e->body_part->value);
        $this->assertSame(6.0, $e->met);
        $this->assertSame('Ab Wheel', $e->equipment->name);
        $this->assertSame('Ab Wheel Rollout', $e->localized(ContentLocale::En)['name']);
        $this->assertCount(2, $e->localized(ContentLocale::En)['tips']);
        $this->assertSame(['hypertrophy', 'strength'], $e->goals->map(fn ($g) => $g->goal->value)->sort()->values()->all());
        $this->assertSame(['rectus_abdominis', 'transverse_abdominis'], $e->primaryMuscles->pluck('slug')->sort()->values()->all());
        $this->assertSame(['latissimus_dorsi'], $e->secondaryMuscles->pluck('slug')->all());

        $this->assertSame('core', Muscle::where('slug', 'rectus_abdominis')->firstOrFail()->region->value);
    }

    public function test_exercise_without_equipment_or_primary_muscles_is_imported(): void
    {
        $this->importer()->import($this->file($this->data()));

        $savasana = $this->exercise('savasana');
        $this->assertNull($savasana->equipment_id);
        $this->assertCount(0, $savasana->primaryMuscles);
        $this->assertNull($this->exercise('90-90-hold')->equipment_id);
    }

    public function test_dataset_version_and_import_are_recorded(): void
    {
        $file = $this->file($this->data());
        $this->importer()->import($file);

        $version = DatasetVersion::firstOrFail();
        $this->assertSame($file->sha256, $version->file_sha256);
        $this->assertSame(3, $version->schema_version);
        $this->assertSame(3, $version->exercise_count);
        $this->assertSame($version->id, $this->exercise('savasana')->last_seen_version_id);

        $import = DatasetImport::firstOrFail();
        $this->assertSame(ImportStatus::Completed, $import->status);
        $this->assertSame(3, $import->created_count);
    }

    public function test_importing_the_same_file_twice_creates_nothing_new(): void
    {
        $file = $this->file($this->data());
        $this->importer()->import($file);

        $second = $this->importer()->import($file);

        $this->assertTrue($second->alreadyImported);
        $this->assertSame(3, Exercise::count());
        $this->assertSame(1, DatasetVersion::count());
        $this->assertSame(1, DatasetImport::count());
    }

    public function test_force_reapplies_the_file_without_duplicates(): void
    {
        $file = $this->file($this->data());
        $this->importer()->import($file);

        $report = $this->importer()->import($file, force: true);

        $this->assertSame(0, $report->created);
        $this->assertSame(3, $report->unchanged);
        $this->assertSame(3, Exercise::count());
        $this->assertSame(1, DatasetVersion::count());
        $this->assertSame(2, DatasetImport::count());
        $this->assertSame(4, Muscle::count());
    }

    public function test_changed_exercise_is_updated_and_a_new_version_is_stored(): void
    {
        $this->importer()->import($this->file($this->data()));

        $data = $this->data();
        $data['exercises'][0]['difficulty'] = 'advanced';
        $data['exercises'][0]['tips'] = ['New tip.'];
        $report = $this->importer()->import($this->file($data));

        $this->assertSame(1, $report->updated);
        $this->assertSame(2, $report->unchanged);
        $this->assertSame(3, Exercise::count());
        $this->assertSame(2, DatasetVersion::count());

        $e = $this->exercise('ab-wheel-rollout');
        $this->assertSame('advanced', $e->difficulty->value);
        $this->assertSame(['New tip.'], $e->localized(ContentLocale::En)['tips']);
    }

    public function test_changes_in_ignored_fields_do_not_touch_exercises(): void
    {
        $this->importer()->import($this->file($this->data()));
        $before = Exercise::pluck('updated_at', 'external_id')->map->toDateTimeString()->all();

        $this->travel(2)->hours();
        $data = $this->data();
        $data['exercises'][1]['synonyms'] = ['relaxation pose'];
        $data['exercises'][1]['description'] = 'changed but ignored';
        $report = $this->importer()->import($this->file($data));

        $this->assertSame(3, $report->unchanged);
        $this->assertSame(0, $report->updated);
        $this->assertSame($before, Exercise::pluck('updated_at', 'external_id')->map->toDateTimeString()->all());
        $this->assertSame(2, DatasetVersion::count());
    }

    public function test_exercise_removed_from_the_dataset_is_deactivated_and_later_reactivated(): void
    {
        $full = $this->data();
        $this->importer()->import($this->file($full));

        $reduced = $full;
        array_splice($reduced['exercises'], 1, 1); // drop savasana
        $manual = Exercise::factory()->create(); // not from the dataset

        $report = $this->importer()->import($this->file($reduced));

        $this->assertSame(['savasana'], $report->deactivatedIds);
        $savasana = $this->exercise('savasana');
        $this->assertFalse($savasana->is_active);
        $this->assertSame('removed_from_dataset', $savasana->inactive_reason->value);
        $this->assertTrue($manual->fresh()->is_active);

        $back = $this->importer()->import($this->file($full), force: true);

        $this->assertSame(['savasana'], $back->reactivatedIds);
        $this->assertTrue($savasana->fresh()->is_active);
        $this->assertNull($savasana->fresh()->inactive_reason);
        // Nothing was ever deleted: 3 dataset exercises + the manual one.
        $this->assertSame(3, Exercise::where('source', 'repdb-free')->count());
        $this->assertSame(4, Exercise::count());
        $this->assertTrue($manual->fresh()->is_active);
    }

    public function test_manually_deactivated_exercise_is_not_reactivated_by_an_import(): void
    {
        $this->importer()->import($this->file($this->data()));
        $this->exercise('savasana')->update(['is_active' => false, 'inactive_reason' => 'manual']);

        $data = $this->data();
        $data['exercises'][0]['met'] = 7.5;
        $this->importer()->import($this->file($data));

        $savasana = $this->exercise('savasana');
        $this->assertFalse($savasana->is_active);
        $this->assertSame('manual', $savasana->inactive_reason->value);
    }

    public function test_persian_data_survives_a_reimport(): void
    {
        $this->importer()->import($this->file($this->data()));

        $e = $this->exercise('ab-wheel-rollout');
        ExerciseTranslation::create([
            'exercise_id' => $e->id, 'locale' => 'fa', 'name' => 'غلتک شکم', 'tips' => ['نکته'], 'origin' => 'manual',
        ]);
        Muscle::where('slug', 'latissimus_dorsi')->update(['name_fa' => 'پشتی بزرگ']);
        Equipment::where('slug', 'ab_wheel')->update(['name_fa' => 'چرخ شکم']);

        $data = $this->data();
        $data['exercises'][0]['difficulty'] = 'advanced';
        $this->importer()->import($this->file($data));

        $this->assertSame('غلتک شکم', $e->fresh()->localized(ContentLocale::Fa)['name']);
        $this->assertSame('پشتی بزرگ', Muscle::where('slug', 'latissimus_dorsi')->value('name_fa'));
        $this->assertSame('چرخ شکم', Equipment::where('slug', 'ab_wheel')->value('name_fa'));
    }

    public function test_dry_run_reports_but_saves_nothing(): void
    {
        $report = $this->importer()->import($this->file($this->data()), dryRun: true);

        $this->assertTrue($report->dryRun);
        $this->assertSame(3, $report->created);
        $this->assertSame(0, Exercise::count());
        $this->assertSame(0, Muscle::count());
        $this->assertSame(0, DatasetVersion::count());
        $this->assertSame(0, DatasetImport::count());
    }

    public function test_dry_run_of_an_already_imported_file_works(): void
    {
        $file = $this->file($this->data());
        $this->importer()->import($file);

        $report = $this->importer()->import($file, dryRun: true);

        $this->assertSame(3, $report->unchanged);
        $this->assertSame(1, DatasetVersion::count());
    }

    public function test_invalid_file_reports_all_problems_and_changes_nothing(): void
    {
        $data = $this->data();
        $data['schema_version'] = 99;
        $data['exercises'][0]['category'] = 'bogus';
        $data['exercises'][1]['primary_muscles'] = ['ghost'];

        try {
            $this->importer()->import($this->file($data));
            $this->fail('Expected DatasetImportException');
        } catch (DatasetImportException $e) {
            $text = implode("\n", $e->errors);
            $this->assertStringContainsString('schema_version', $text);
            $this->assertStringContainsString('category', $text);
            $this->assertStringContainsString('unknown muscle', $text);
        }

        $this->assertSame(0, Exercise::count());
        $this->assertSame(0, Muscle::count());
        $this->assertSame(0, DatasetVersion::count());
        $this->assertSame(ImportStatus::Failed, DatasetImport::firstOrFail()->status);
    }

    public function test_muscle_listed_as_primary_and_secondary_is_kept_as_primary_with_a_warning(): void
    {
        $data = $this->data();
        $data['exercises'][0]['secondary_muscles'] = ['rectus_abdominis', 'latissimus_dorsi'];

        $report = $this->importer()->import($this->file($data));

        $this->assertNotEmpty($report->warnings);
        $e = $this->exercise('ab-wheel-rollout');
        $this->assertSame(['latissimus_dorsi'], $e->secondaryMuscles->pluck('slug')->all());
        $this->assertCount(2, $e->primaryMuscles);
    }

    public function test_artisan_command_imports_and_supports_dry_run(): void
    {
        $path = base_path(self::FIXTURE);

        $this->artisan('exercises:import', ['file' => $path, '--dry-run' => true])->assertExitCode(0);
        $this->assertSame(0, Exercise::count());

        $this->artisan('exercises:import', ['file' => $path])->assertExitCode(0);
        $this->assertSame(3, Exercise::count());

        $this->artisan('exercises:import', ['file' => $path])->assertExitCode(0); // already imported
        $this->assertSame(3, Exercise::count());

        $this->artisan('exercises:import', ['file' => '/does/not/exist.json'])->assertExitCode(1);
    }
}
