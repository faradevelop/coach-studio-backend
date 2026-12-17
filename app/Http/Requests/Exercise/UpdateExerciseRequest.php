<?php // app/Http/Requests/Exercise/UpdateExerciseRequest.php (جایگزین کامل)
namespace App\Http\Requests\Exercise;

use App\Http\Requests\Exercise\Concerns\ExerciseRules;
use App\Models\Exercise;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateExerciseRequest extends FormRequest
{
    use ExerciseRules;

    /** Everything else of a dataset exercise is managed by the importer. */
    private const DATASET_EDITABLE = ['isActive', 'nameFa', 'tipsFa'];

    private ?bool $datasetExercise = null;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        if ($this->targetsDatasetExercise()) {
            return [
                'isActive' => ['sometimes', 'boolean'],
                'nameFa' => ['sometimes', 'nullable', 'string', 'max:255'],
                'tipsFa' => ['sometimes', 'nullable', 'array', 'max:50'],
                'tipsFa.*' => ['required', 'string', 'max:1000'],
            ];
        }

        return $this->manualExerciseRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($this->targetsDatasetExercise()) {
                foreach (array_diff(array_keys($this->all()), self::DATASET_EDITABLE) as $key) {
                    $v->errors()->add((string) $key, 'This field is managed by the dataset and cannot be edited.');
                }

                return;
            }

            $this->ensureMusclesAreDisjoint($v);
        });
    }

    private function targetsDatasetExercise(): bool
    {
        return $this->datasetExercise ??= Exercise::whereKey($this->route('id'))->whereNotNull('source')->exists();
    }
}
