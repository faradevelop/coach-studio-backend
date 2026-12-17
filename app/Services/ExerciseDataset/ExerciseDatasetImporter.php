<?php // app/Services/ExerciseDataset/ExerciseDatasetImporter.php
namespace App\Services\ExerciseDataset;

use App\Enums\ImportStatus;
use App\Enums\InactiveReason;
use App\Enums\MuscleRole;
use App\Models\DatasetImport;
use App\Models\DatasetVersion;
use App\Models\Equipment;
use App\Models\Exercise;
use App\Models\ExerciseTranslation;
use App\Models\Muscle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Imports a RepDB file (schema_version 3).
 *
 * - Identity of an exercise: (source, external_id) — UNIQUE in the database.
 * - The whole import is one transaction; any problem leaves the database untouched.
 * - English rows come from the file; Persian data (`name_fa`, locale 'fa' rows) is never touched.
 */
final class ExerciseDatasetImporter
{
    public function __construct(private readonly DatasetValidator $validator) {}

    public function import(DatasetFile $file, bool $dryRun = false, bool $force = false): ImportReport
    {
        $errors = $this->validator->validate($file->data);

        if ($errors !== []) {
            if (! $dryRun) {
                $this->recordFailure($file, $force, 'Validation failed', $errors);
            }

            throw DatasetImportException::withErrors($errors);
        }

        $lock = new ImportLock();

        if (! $lock->acquire()) {
            throw new DatasetImportException('Another exercise import is already running.');
        }

        try {
            return $this->run($file, $dryRun, $force);
        } finally {
            $lock->release();
        }
    }

    private function run(DatasetFile $file, bool $dryRun, bool $force): ImportReport
    {
        $source = $file->data['source'];

        $known = DatasetVersion::where('source', $source)->where('file_sha256', $file->sha256)->first();

        if ($known && ! $force && ! $dryRun) {
            return ImportReport::alreadyImported($known);
        }

        $import = $dryRun ? null : DatasetImport::create([
            'source' => $source,
            'file_sha256' => $file->sha256,
            'status' => ImportStatus::Running->value,
            'forced' => $force,
            'started_at' => now(),
        ]);

        try {
            $report = $dryRun
                ? $this->applyAndRollBack($file)
                : DB::transaction(fn () => $this->apply($file, false));
        } catch (Throwable $e) {
            $import?->update([
                'status' => ImportStatus::Failed->value,
                'error' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            throw $e;
        }

        $import?->update([
            'dataset_version_id' => $report->version?->id,
            'status' => ImportStatus::Completed->value,
            'created_count' => $report->created,
            'updated_count' => $report->updated,
            'unchanged_count' => $report->unchanged,
            'deactivated_count' => $report->deactivated,
            'reactivated_count' => $report->reactivated,
            'details' => $report->details(),
            'finished_at' => now(),
        ]);

        return $report;
    }

    private function applyAndRollBack(DatasetFile $file): ImportReport
    {
        DB::beginTransaction();

        try {
            return $this->apply($file, true);
        } finally {
            DB::rollBack();
        }
    }

    private function apply(DatasetFile $file, bool $dryRun): ImportReport
    {
        $data = $file->data;
        $source = $data['source'];
        $report = new ImportReport($dryRun);

        $generatedAt = isset($data['generated_at']) ? Carbon::parse($data['generated_at'])->utc() : null;
        $previous = DatasetVersion::where('source', $source)->where('file_sha256', '!=', $file->sha256)->max('generated_at');

        $version = DatasetVersion::firstOrNew(['source' => $source, 'file_sha256' => $file->sha256]);
        $version->fill([
            'schema_version' => $data['schema_version'],
            'generated_at' => $generatedAt,
            'exercise_count' => count($data['exercises']),
            'muscle_count' => count($data['muscles']),
            'equipment_count' => count($data['equipment']),
        ])->save();
        $report->version = $version;

        if ($generatedAt && $previous && $generatedAt->lt(Carbon::parse($previous))) {
            $report->warnings[] = 'This file is older than a previously imported one (generated_at '
                .$generatedAt->toIso8601String().').';
        }

        $equipmentIds = [];
        foreach ($data['equipment'] as $slug => $item) {
            $equipmentIds[(string) $slug] = Equipment::updateOrCreate(
                ['slug' => (string) $slug],
                ['name' => trim($item['name'])] // name_fa is never touched
            )->id;
        }

        $muscleIds = [];
        foreach ($data['muscles'] as $slug => $item) {
            $muscleIds[(string) $slug] = Muscle::updateOrCreate(
                ['slug' => (string) $slug],
                ['name' => trim($item['name']), 'region' => $item['region']] // name_fa is never touched
            )->id;
        }

        $existing = Exercise::where('source', $source)->get()->keyBy('external_id');
        $unchangedIds = [];

        foreach ($data['exercises'] as $record) {
            $externalId = $record['id'];
            $n = $this->normalize($record, $equipmentIds);
            array_push($report->warnings, ...$n['warnings']);

            $exercise = $existing->get($externalId);

            if ($exercise === null) {
                $exercise = Exercise::create($n['attributes'] + [
                    'source' => $source,
                    'external_id' => $externalId,
                    'content_hash' => $n['hash'],
                    'is_active' => true,
                    'last_seen_version_id' => $version->id,
                ]);
                $this->writeContent($exercise, $n, $muscleIds);
                $report->markCreated($externalId);

                continue;
            }

            $reactivate = ! $exercise->is_active
                && $exercise->inactive_reason === InactiveReason::RemovedFromDataset;

            if ($exercise->content_hash === $n['hash']) {
                if ($reactivate) {
                    $exercise->update([
                        'is_active' => true,
                        'inactive_reason' => null,
                        'last_seen_version_id' => $version->id,
                    ]);
                    $report->markReactivated($externalId);
                } else {
                    $unchangedIds[] = $exercise->id;
                    $report->markUnchanged();
                }

                continue;
            }

            $exercise->fill($n['attributes'] + [
                'content_hash' => $n['hash'],
                'last_seen_version_id' => $version->id,
            ]);

            if ($reactivate) {
                $exercise->fill(['is_active' => true, 'inactive_reason' => null]);
                $report->markReactivated($externalId);
            }

            $exercise->save();
            $this->writeContent($exercise, $n, $muscleIds);
            $report->markUpdated($externalId);
        }

        // Plain query-builder update on purpose: unchanged exercises must NOT get a new updated_at.
        foreach (array_chunk($unchangedIds, 500) as $chunk) {
            DB::table('exercises')->whereIn('id', $chunk)->update(['last_seen_version_id' => $version->id]);
        }

        // Exercises that disappeared from the dataset are deactivated, never deleted.
        $gone = Exercise::where('source', $source)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('last_seen_version_id')->orWhere('last_seen_version_id', '!=', $version->id))
            ->get();

        foreach ($gone as $exercise) {
            $exercise->update([
                'is_active' => false,
                'inactive_reason' => InactiveReason::RemovedFromDataset->value,
            ]);
            $report->markDeactivated((string) $exercise->external_id);
        }

        $report->missingMuscles = Muscle::whereNotIn('slug', array_keys($muscleIds))->pluck('slug')->all();
        $report->missingEquipment = Equipment::whereNotIn('slug', array_keys($equipmentIds))->pluck('slug')->all();

        return $report;
    }

    /**
     * Keeps only the fields Coach Studio stores and computes their hash.
     * Changes in ignored fields (synonyms, images, ...) never trigger an update.
     */
    private function normalize(array $r, array $equipmentIds): array
    {
        $primary = array_values(array_unique(array_map('strval', $r['primary_muscles'] ?? [])));
        $secondary = array_values(array_unique(array_map('strval', $r['secondary_muscles'] ?? [])));
        $warnings = [];

        $overlap = array_values(array_intersect($primary, $secondary));
        if ($overlap !== []) {
            $secondary = array_values(array_diff($secondary, $primary));
            $warnings[] = "{$r['id']}: ".implode(', ', $overlap).' listed as primary and secondary; kept as primary.';
        }

        sort($primary);
        sort($secondary);

        $goals = array_values(array_unique(array_map('strval', $r['goals'])));
        sort($goals);

        $tips = array_values(array_filter(
            array_map(fn ($t) => trim((string) $t), $r['tips'] ?? []),
            fn ($t) => $t !== ''
        ));

        $name = trim($r['name']);
        $equipment = $r['equipment'] ?? null;
        $met = round((float) $r['met'], 1);

        $hash = hash('sha256', json_encode([
            'name' => $name, 'tips' => $tips,
            'category' => $r['category'], 'force_type' => $r['force_type'], 'mechanic' => $r['mechanic'],
            'difficulty' => $r['difficulty'], 'body_part' => $r['body_part'],
            'equipment' => $equipment, 'is_unilateral' => (bool) $r['is_unilateral'], 'met' => $met,
            'goals' => $goals, 'primary' => $primary, 'secondary' => $secondary,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [
            'hash' => $hash,
            'warnings' => $warnings,
            'name' => $name,
            'tips' => $tips,
            'goals' => $goals,
            'primary' => $primary,
            'secondary' => $secondary,
            'attributes' => [
                'category' => $r['category'],
                'force_type' => $r['force_type'],
                'mechanic' => $r['mechanic'],
                'difficulty' => $r['difficulty'],
                'body_part' => $r['body_part'],
                'equipment_id' => $equipment !== null ? $equipmentIds[$equipment] : null,
                'is_unilateral' => (bool) $r['is_unilateral'],
                'met' => $met,
            ],
        ];
    }

    private function writeContent(Exercise $exercise, array $n, array $muscleIds): void
    {
        // Only the English row: Persian rows (any origin) belong to us, not to the dataset.
        ExerciseTranslation::updateOrCreate(
            ['exercise_id' => $exercise->id, 'locale' => 'en'],
            ['name' => $n['name'], 'tips' => $n['tips'], 'origin' => 'dataset']
        );

        $exercise->goals()->delete();
        $exercise->goals()->createMany(array_map(fn (string $g) => ['goal' => $g], $n['goals']));

        $payload = [];
        foreach ($n['secondary'] as $slug) {
            $payload[$muscleIds[$slug]] = ['role' => MuscleRole::Secondary->value];
        }
        foreach ($n['primary'] as $slug) {
            $payload[$muscleIds[$slug]] = ['role' => MuscleRole::Primary->value];
        }
        $exercise->muscles()->sync($payload);
    }

    /** @param list<string> $errors */
    private function recordFailure(DatasetFile $file, bool $force, string $message, array $errors): void
    {
        DatasetImport::create([
            'source' => is_string($file->data['source'] ?? null) ? mb_substr($file->data['source'], 0, 50) : null,
            'file_sha256' => $file->sha256,
            'status' => ImportStatus::Failed->value,
            'forced' => $force,
            'error' => $message,
            'details' => ['errors' => array_slice($errors, 0, 200)],
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }
}
