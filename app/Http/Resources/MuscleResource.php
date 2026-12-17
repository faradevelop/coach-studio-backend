<?php // app/Http/Resources/MuscleResource.php (جایگزین کامل)
namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MuscleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'nameFa' => $this->name_fa,
            'region' => $this->region->value, // = body part slug
        ];
    }
}
