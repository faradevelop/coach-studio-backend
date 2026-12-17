<?php // app/Services/ExerciseService.php
namespace App\Services;

use App\Enums\ContentLocale;
use App\Enums\InactiveReason;
use App\Enums\MuscleRole;
use App\Enums\TranslationOrigin;
use App\Models\Equipment;
use App\Models\Exercise;
use App\Models\ExerciseTranslation;
use App\Models\Muscle;
use App\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExerciseService
{
    private const FILTER_COLUMNS = [
        'category' => 'category',
        'difficulty' => 'difficulty',
        'mechanic' => 'mechanic',
        'forceType' => 'force_type',
        'bodyPart' => 'body_part',
    ];

    /**
     * Active exercises, or — with `updatedSince` — everything changed since then,
     * deactivated exercises included, so clients can remove them locally.
     *
     * @return Collection<int, Exercise>
     */
    public function list(array $filters, ContentLocale $locale): Collection
    {
        $query = Exercise::query()->with(Exercise::RESOURCE_RELATIONS);

        if (! empty($filters['updatedSince'])) {
            $query->where('exercises.updated_at', '>=', Carbon::parse($filters['updatedSince'])->utc());
        } else {
            $query->where('exercises.is_active', true);
        }

        foreach (self::FILTER_COLUMNS as $key => $column) {
            if (! empty($filters[$key])) {
                $query->where("exercises.{$column}", $filters[$key]);
            }
        }

        if (! empty($filters['equipment'])) {
            $query->whereHas('equipment', fn (Builder $q) => $q->where('equipment.slug', $filters['equipment']));
        }

        if (! empty($filters['goal'])) {
            $query->whereHas('goals', fn (Builder $q) => $q->where('exercise_goals.goal', $filters['goal']));
        }

        if (! empty($filters['muscles'])) {
            // Comma-separated slugs; matches PRIMARY muscles only (OR between slugs).
            $slugs = array_filter(explode(',', (string) $filters['muscles']));
            $query->whereHas('primaryMuscles', fn (Builder $q) => $q->whereIn('muscles.slug', $slugs));
        }

        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $this->applySearch($query, (string) $filters['search']);
        }

        return $query->get()
            ->sortBy(fn (Exercise $e) => mb_strtolower((string) $e->localized($locale)['name']), SORT_STRING)
            ->values();
    }

    /** Every word must appear in a name (any language): "press bench" finds "Bench Press". */
    private function applySearch(Builder $query, string $search): void
    {
        $term = TextNormalizer::normalize(mb_substr($search, 0, 100));

        foreach (explode(' ', (string) $term) as $token) {
            if ($token === '') {
                continue;
            }

            $patterns = TextNormalizer::likePatterns($token);

            $query->whereHas('translations', function (Builder $t) use ($patterns) {
                $t->where(function (Builder $w) use ($patterns) {
                    foreach ($patterns as $like) {
                        $w->orWhereRaw("exercise_translations.name LIKE ? ESCAPE '!'", [$like]);
                    }
                });
            });
        }
    }

    /** Admin-created exercise: fully editable, `source` stays NULL. */
    public function createManual(array $data): Exercise
    {
        return DB::transaction(function () use ($data) {
            $exercise = Exercise::create($this->manualAttributes($data) + [
                'is_active' => $data['isActive'] ?? true,
            ]);

            $this->writeManualTranslations($exercise, $data);
            $this->syncGoals($exercise, $data['goals'] ?? []);
            $this->syncMuscles($exercise, $data['primaryMuscleSlugs'], $data['secondaryMuscleSlugs'] ?? []);

            return $exercise->fresh(Exercise::RESOURCE_RELATIONS);
        });
    }

    /** PUT = full replacement of a manual exercise. */
    public function updateManual(Exercise $exercise, array $data): Exercise
    {
        return DB::transaction(function () use ($exercise, $data) {
            $exercise = Exercise::whereKey($exercise->id)->lockForUpdate()->firstOrFail();

            $exercise->update($this->manualAttributes($data) + $this->activeAttributes($exercise, $data['isActive'] ?? null));

            $this->writeManualTranslations($exercise, $data);
            $this->syncGoals($exercise, $data['goals'] ?? []);
            $this->syncMuscles($exercise, $data['primaryMuscleSlugs'], $data['secondaryMuscleSlugs'] ?? []);
            $exercise->touch();

            return $exercise->fresh(Exercise::RESOURCE_RELATIONS);
        });
    }

    /**
     * Dataset exercises are read-only except for `isActive` and the Persian
     * name/tips (`nameFa`, `tipsFa`). Only keys present in $data are applied.
     */
    public function updateDatasetExercise(Exercise $exercise, array $data): Exercise
    {
        return DB::transaction(function () use ($exercise, $data) {
            $exercise = Exercise::whereKey($exercise->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('isActive', $data)) {
                $exercise->update($this->activeAttributes($exercise, (bool) $data['isActive']));
            }

            if (array_key_exists('nameFa', $data) || array_key_exists('tipsFa', $data)) {
                $this->applyPersian($exercise, $data);
            }

            $exercise->touch();

            return $exercise->fresh(Exercise::RESOURCE_RELATIONS);
        });
    }

    public function deactivate(Exercise $exercise): void
    {
        $exercise->update(['is_active' => false, 'inactive_reason' => InactiveReason::Manual->value]);
    }

    private function manualAttributes(array $data): array
    {
        return [
            'category' => $data['category'],
            'force_type' => $data['forceType'],
            'mechanic' => $data['mechanic'],
            'difficulty' => $data['difficulty'],
            'body_part' => $data['bodyPart'],
            'equipment_id' => $this->equipmentId($data['equipmentSlug'] ?? null),
            'is_unilateral' => (bool) ($data['isUnilateral'] ?? false),
            'met' => isset($data['met']) ? round((float) $data['met'], 1) : null,
        ];
    }

    /** @return array{is_active?: bool, inactive_reason?: ?string} */
    private function activeAttributes(Exercise $exercise, ?bool $requested): array
    {
        if ($requested === null) {
            return [];
        }

        if ($requested) {
            return ['is_active' => true, 'inactive_reason' => null];
        }

        return [
            'is_active' => false,
            'inactive_reason' => ($exercise->is_active ? null : $exercise->inactive_reason?->value) ?? InactiveReason::Manual->value,
        ];
    }

    private function equipmentId(?string $slug): ?string
    {
        return $slug ? Equipment::where('slug', $slug)->value('id') : null;
    }

    private function writeManualTranslations(Exercise $exercise, array $data): void
    {
        $this->upsertTranslation($exercise, ContentLocale::En, $data['name'], $data['tips'] ?? [], TranslationOrigin::Manual);

        $nameFa = trim((string) ($data['nameFa'] ?? ''));

        if ($nameFa !== '') {
            $this->upsertTranslation($exercise, ContentLocale::Fa, $nameFa, $data['tipsFa'] ?? [], TranslationOrigin::Manual);

            return;
        }

        if (! empty($data['tipsFa'])) {
            throw ValidationException::withMessages(['tipsFa' => ['tipsFa needs a Persian name (nameFa).']]);
        }

        ExerciseTranslation::where('exercise_id', $exercise->id)->where('locale', 'fa')->delete();
    }

    private function applyPersian(Exercise $exercise, array $data): void
    {
        $current = ExerciseTranslation::where('exercise_id', $exercise->id)->where('locale', 'fa')->first();

        $name = array_key_exists('nameFa', $data) ? trim((string) $data['nameFa']) : (string) $current?->name;
        $tips = array_key_exists('tipsFa', $data) ? ($data['tipsFa'] ?? []) : ($current?->tips ?? []);

        if ($name === '') {
            if (! empty($tips) && array_key_exists('tipsFa', $data)) {
                throw ValidationException::withMessages(['tipsFa' => ['tipsFa needs a Persian name (nameFa).']]);
            }

            $current?->delete();

            return;
        }

        $this->upsertTranslation($exercise, ContentLocale::Fa, $name, $tips, TranslationOrigin::Manual);
    }

    private function upsertTranslation(Exercise $exercise, ContentLocale $locale, string $name, array $tips, TranslationOrigin $origin): void
    {
        $tips = array_values(array_filter(array_map(fn ($t) => trim((string) $t), $tips), fn ($t) => $t !== ''));

        ExerciseTranslation::updateOrCreate(
            ['exercise_id' => $exercise->id, 'locale' => $locale->value],
            ['name' => trim($name), 'tips' => $tips, 'origin' => $origin->value]
        );
    }

    private function syncGoals(Exercise $exercise, array $goals): void
    {
        $exercise->goals()->delete();
        $exercise->goals()->createMany(array_map(fn ($g) => ['goal' => $g], array_values(array_unique($goals))));
    }

    /** @param array<int,string> $primarySlugs @param array<int,string> $secondarySlugs */
    private function syncMuscles(Exercise $exercise, array $primarySlugs, array $secondarySlugs): void
    {
        $ids = Muscle::whereIn('slug', array_merge($primarySlugs, $secondarySlugs))->pluck('id', 'slug');

        $payload = [];
        foreach ($primarySlugs as $slug) {
            $payload[$ids[$slug]] = ['role' => MuscleRole::Primary->value];
        }
        foreach ($secondarySlugs as $slug) {
            $payload[$ids[$slug]] = ['role' => MuscleRole::Secondary->value];
        }

        $exercise->muscles()->sync($payload);
    }
}
