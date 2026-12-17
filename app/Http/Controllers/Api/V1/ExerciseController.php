<?php // app/Http/Controllers/Api/V1/ExerciseController.php (جایگزین کامل)
namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentLocale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Exercise\ListExercisesRequest;
use App\Http\Requests\Exercise\StoreExerciseRequest;
use App\Http\Requests\Exercise\UpdateExerciseRequest;
use App\Http\Resources\ExerciseResource;
use App\Models\Exercise;
use App\Services\ExerciseService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ExerciseController extends Controller
{
    public function __construct(private readonly ExerciseService $service) {}

    public function index(ListExercisesRequest $request): JsonResponse
    {
        $exercises = $this->service->list($request->validated(), ContentLocale::fromRequest($request));

        return ApiResponse::success(ExerciseResource::collection($exercises));
    }

    public function show(string $id): JsonResponse
    {
        // Intentionally NOT filtered by is_active: a deactivated exercise must
        // still resolve when referenced by an existing program item.
        $exercise = Exercise::with(Exercise::RESOURCE_RELATIONS)->findOrFail($id);

        return ApiResponse::success(new ExerciseResource($exercise));
    }

    public function store(StoreExerciseRequest $request): JsonResponse
    {
        $this->authorize('create', Exercise::class);

        $exercise = $this->service->createManual($request->validated());

        return ApiResponse::success(new ExerciseResource($exercise), 'Exercise created', 201);
    }

    public function update(UpdateExerciseRequest $request, string $id): JsonResponse
    {
        $exercise = Exercise::findOrFail($id);
        $this->authorize('update', $exercise);
        $data = $request->validated();

        $updated = $exercise->isFromDataset()
            ? $this->service->updateDatasetExercise($exercise, $data)
            : $this->service->updateManual($exercise, $data);

        return ApiResponse::success(new ExerciseResource($updated), 'Exercise updated');
    }

    public function destroy(string $id): JsonResponse
    {
        $exercise = Exercise::findOrFail($id);
        $this->authorize('delete', $exercise);
        $this->service->deactivate($exercise); // soft delete only

        return ApiResponse::success(null, 'Exercise deleted');
    }
}
