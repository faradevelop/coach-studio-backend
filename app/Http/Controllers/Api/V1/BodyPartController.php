<?php // app/Http/Controllers/Api/V1/BodyPartController.php
namespace App\Http\Controllers\Api\V1;

use App\Enums\BodyPart;
use App\Http\Controllers\Controller;
use App\Http\Resources\MuscleResource;
use App\Models\Muscle;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class BodyPartController extends Controller
{
    /** Body parts in display order, each with its muscles (replaces /muscle-groups). */
    public function index(): JsonResponse
    {
        $byRegion = Muscle::query()->orderBy('name')->get()->groupBy(fn (Muscle $m) => $m->region->value);

        $parts = array_map(fn (BodyPart $part) => [
            'slug' => $part->value,
            'name' => $part->label(),
            'nameFa' => $part->labelFa(),
            'sortOrder' => $part->sortOrder(),
            'muscles' => MuscleResource::collection($byRegion->get($part->value, collect())->values()),
        ], BodyPart::cases());

        return ApiResponse::success($parts);
    }
}
