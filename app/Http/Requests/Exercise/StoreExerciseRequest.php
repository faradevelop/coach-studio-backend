<?php // app/Http/Requests/Exercise/StoreExerciseRequest.php (جایگزین کامل)
namespace App\Http\Requests\Exercise;

use App\Http\Requests\Exercise\Concerns\ExerciseRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreExerciseRequest extends FormRequest
{
    use ExerciseRules;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return $this->manualExerciseRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => $this->ensureMusclesAreDisjoint($v));
    }
}
