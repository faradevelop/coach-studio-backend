<?php // app/Services/ExerciseDataset/ExerciseTranslationImporter.php
namespace App\Services\ExerciseDataset;

use App\Enums\TranslationOrigin;
use App\Models\Equipment;
use App\Models\Exercise;
use App\Models\ExerciseTranslation;
use App\Models\Muscle;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * Imports Persian names/tips:
 * { "locale": "fa", "origin": "machine|manual",
 *   "exercises": { "<external_id>": { "name": "...", "tips": ["..."] } },
 *   "muscles":   { "<slug>": { "name_fa": "..." } },
 *   "equipment": { "<slug>": { "name_fa": "..." } } }
 */
final class ExerciseTranslationImporter
{
    public function import(array $data, string $source, bool $dryRun = false, bool $overwriteManual = false): TranslationImportReport
    {
        $errors = $this->validate($data);

        if ($errors !== []) {
            throw DatasetImportException::withErrors($errors);
        }

        $origin = TranslationOrigin::from($data['origin'] ?? 'machine');

        if ($dryRun) {
            DB::beginTransaction();

            try {
                return $this->apply($data, $source, $origin, $overwriteManual);
            } finally {
                DB::rollBack();
            }
        }

        return DB::transaction(fn () => $this->apply($data, $source, $origin, $overwriteManual));
    }

    private function apply(array $data, string $source, TranslationOrigin $origin, bool $overwriteManual): TranslationImportReport
    {
        $report = new TranslationImportReport();

        $ids = array_map('strval', array_keys($data['exercises'] ?? []));
        $exercises = Exercise::where('source', $source)->whereIn('external_id', $ids)->get()->keyBy('external_id');

        foreach ($data['exercises'] ?? [] as $externalId => $entry) {
            $externalId = (string) $externalId;
            $exercise = $exercises->get($externalId);

            if (! $exercise) {
                $report->unknownExercises[] = $externalId;

                continue;
            }

            $name = TextNormalizer::normalizeLetters(trim($entry['name']));
            $tips = array_values(array_filter(
                array_map(fn ($t) => TextNormalizer::normalizeLetters(trim($t)), $entry['tips'] ?? []),
                fn ($t) => $t !== ''
            ));

            $current = ExerciseTranslation::where('exercise_id', $exercise->id)->where('locale', 'fa')->first();

            if ($current === null) {
                ExerciseTranslation::create([
                    'exercise_id' => $exercise->id, 'locale' => 'fa',
                    'name' => $name, 'tips' => $tips, 'origin' => $origin->value,
                ]);
                $report->created++;

                continue;
            }

            if ($current->origin === TranslationOrigin::Manual && ! $overwriteManual) {
                $report->skippedManual++;

                continue;
            }

            if ($current->name === $name && ($current->tips ?? []) === $tips && $current->origin === $origin) {
                $report->unchanged++;

                continue;
            }

            $current->update(['name' => $name, 'tips' => $tips, 'origin' => $origin->value]);
            $report->updated++;
        }

        $this->applyNames(Muscle::class, $data['muscles'] ?? [], $report->unknownMuscles, $report->musclesUpdated, $report->musclesUnchanged);
        $this->applyNames(Equipment::class, $data['equipment'] ?? [], $report->unknownEquipment, $report->equipmentUpdated, $report->equipmentUnchanged);

        return $report;
    }

    /** @param class-string<Muscle|Equipment> $model */
    private function applyNames(string $model, array $entries, array &$unknown, int &$updated, int &$unchanged): void
    {
        $rows = $model::whereIn('slug', array_map('strval', array_keys($entries)))->get()->keyBy('slug');

        foreach ($entries as $slug => $entry) {
            $slug = (string) $slug;
            $row = $rows->get($slug);

            if (! $row) {
                $unknown[] = $slug;

                continue;
            }

            $nameFa = TextNormalizer::normalizeLetters(trim($entry['name_fa']));

            if ($row->name_fa === $nameFa) {
                $unchanged++;

                continue;
            }

            $row->update(['name_fa' => $nameFa]);
            $updated++;
        }
    }

    /** @return list<string> */
    private function validate(array $data): array
    {
        $errors = [];

        if (($data['locale'] ?? null) !== 'fa') {
            $errors[] = 'locale must be "fa".';
        }

        if (isset($data['origin']) && ! in_array($data['origin'], ['machine', 'manual'], true)) {
            $errors[] = 'origin must be "machine" or "manual".';
        }

        foreach (['exercises' => 255, 'muscles' => 100, 'equipment' => 150] as $key => $max) {
            if (! isset($data[$key])) {
                continue;
            }

            if (! is_array($data[$key])) {
                $errors[] = "{$key} must be an object keyed by slug / id.";

                continue;
            }

            $field = $key === 'exercises' ? 'name' : 'name_fa';

            foreach ($data[$key] as $slug => $entry) {
                $value = is_array($entry) ? ($entry[$field] ?? null) : null;

                if (! is_string($value) || trim($value) === '' || mb_strlen($value) > $max) {
                    $errors[] = "{$key}.{$slug}: {$field} is required (max {$max} characters).";
                }

                if ($key === 'exercises' && isset($entry['tips'])
                    && (! is_array($entry['tips']) || array_filter($entry['tips'], fn ($t) => ! is_string($t)) !== [])) {
                    $errors[] = "{$key}.{$slug}: tips must be a list of strings.";
                }
            }
        }

        return $errors;
    }
}
