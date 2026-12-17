<?php // app/Http/Requests/Exercise/Concerns/ExerciseRules.php (جایگزین کامل)
namespace App\Http\Requests\Exercise\Concerns;

use App\Enums\BodyPart;
use App\Enums\Difficulty;
use App\Enums\ExerciseCategory;
use App\Enums\ForceType;
use App\Enums\Goal;
use App\Enums\Mechanic;
use App\Support\TextNormalizer;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Rules for admin-created (manual) exercises; shared by Store/Update. */
trait ExerciseRules
{
    protected function prepareForValidation(): void
    {
        // Only letters are normalized (ي→ی, ك→ک); digits are left as typed.
        $normalized = [];

        foreach (['name', 'nameFa'] as $key) {
            if (is_string($this->input($key))) {
                $normalized[$key] = TextNormalizer::normalizeLetters($this->input($key));
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    protected function manualExerciseRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],        // English name
            'nameFa' => ['nullable', 'string', 'max:255'],
            'tips' => ['nullable', 'array', 'max:50'],
            'tips.*' => ['required', 'string', 'max:1000'],
            'tipsFa' => ['nullable', 'array', 'max:50'],
            'tipsFa.*' => ['required', 'string', 'max:1000'],
            'category' => ['required', Rule::enum(ExerciseCategory::class)],
            'forceType' => ['required', Rule::enum(ForceType::class)],
            'mechanic' => ['required', Rule::enum(Mechanic::class)],
            'difficulty' => ['required', Rule::enum(Difficulty::class)],
            'bodyPart' => ['required', Rule::enum(BodyPart::class)],
            'equipmentSlug' => ['nullable', 'string', 'exists:equipment,slug'],
            'isUnilateral' => ['sometimes', 'boolean'],
            'met' => ['nullable', 'numeric', 'between:0,999.9'],
            'goals' => ['nullable', 'array', 'max:7'],
            'goals.*' => ['required', 'string', 'distinct', Rule::enum(Goal::class)],
            // Target muscles: at least one (dataset exercises are the only exception).
            'primaryMuscleSlugs' => ['required', 'array', 'min:1'],
            'primaryMuscleSlugs.*' => ['required', 'string', 'distinct', 'exists:muscles,slug'],
            'secondaryMuscleSlugs' => ['nullable', 'array'],
            'secondaryMuscleSlugs.*' => ['required', 'string', 'distinct', 'exists:muscles,slug'],
            'isActive' => ['sometimes', 'boolean'],
        ];
    }

    /** A muscle cannot be both target and assisting in the same exercise. */
    protected function ensureMusclesAreDisjoint(Validator $validator): void
    {
        $primary = $this->input('primaryMuscleSlugs');
        $secondary = $this->input('secondaryMuscleSlugs');

        if (! is_array($primary) || ! is_array($secondary)) {
            return; // type errors are reported by the base rules
        }

        if (array_intersect(array_filter($primary, 'is_string'), array_filter($secondary, 'is_string')) !== []) {
            $validator->errors()->add(
                'secondaryMuscleSlugs',
                'A muscle cannot be both a primary and a secondary muscle.'
            );
        }
    }
}
