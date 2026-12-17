<?php // app/Http/Controllers/Api/V1/EquipmentController.php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EquipmentResource;
use App\Models\Equipment;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class EquipmentController extends Controller
{
    // Read-only reference data (managed by `exercises:import`).
    public function index(): JsonResponse
    {
        return ApiResponse::success(EquipmentResource::collection(Equipment::orderBy('name')->get()));
    }
}
