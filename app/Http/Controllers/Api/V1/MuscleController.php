<?php // app/Http/Controllers/Api/V1/MuscleController.php (جایگزین کامل)
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MuscleResource;
use App\Models\Muscle;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class MuscleController extends Controller
{
    // Read-only reference data. Flat list ordered by body part, then name.
    public function index(): JsonResponse
    {
        $muscles = Muscle::query()->get()
            ->sortBy(fn (Muscle $m) => sprintf('%02d|%s', $m->region->sortOrder(), $m->name), SORT_STRING)
            ->values();

        return ApiResponse::success(MuscleResource::collection($muscles));
    }
}
