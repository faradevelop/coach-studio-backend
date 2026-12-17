<?php // app/Http/Requests/Exercise/ListExercisesRequest.php
namespace App\Http\Requests\Exercise;

use App\Enums\BodyPart;
use App\Enums\Difficulty;
use App\Enums\ExerciseCategory;
use App\Enums\ForceType;
use App\Enums\Goal;
use App\Enums\Mechanic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListExercisesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(ExerciseCategory::class)],
            'difficulty' => ['nullable', Rule::enum(Difficulty::class)],
            'mechanic' => ['nullable', Rule::enum(Mechanic::class)],
            'forceType' => ['nullable', Rule::enum(ForceType::class)],
            'bodyPart' => ['nullable', Rule::enum(BodyPart::class)],
            'goal' => ['nullable', Rule::enum(Goal::class)],
            'equipment' => ['nullable', 'string', 'max:100'],   // equipment slug
            'muscles' => ['nullable', 'string', 'max:1000'],    // comma-separated primary-muscle slugs
            'locale' => ['nullable', Rule::in(['fa', 'en'])],
            'updatedSince' => ['nullable', 'date'],
        ];
    }
}
