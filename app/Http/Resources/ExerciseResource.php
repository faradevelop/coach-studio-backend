<?php // app/Http/Resources/ExerciseResource.php (جایگزین کامل)
namespace App\Http\Resources;

use App\Enums\ContentLocale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExerciseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $text = $this->resource->localized(ContentLocale::fromRequest($request));
        $isAdmin = $request->user()?->isAdmin() === true;

        return [
            'id' => $this->id,
            'source' => $this->source,
            'externalId' => $this->external_id,
            'name' => $text['name'],
            'tips' => $text['tips'],
            'locale' => $text['locale'], // language of `name` actually returned (fallback: en)
            'category' => $this->category->value,
            'forceType' => $this->force_type->value,
            'mechanic' => $this->mechanic->value,
            'difficulty' => $this->difficulty->value,
            'bodyPart' => $this->body_part->value,
            'equipment' => $this->whenLoaded(
                'equipment',
                fn () => $this->equipment ? new EquipmentResource($this->equipment) : null
            ),
            'isUnilateral' => (bool) $this->is_unilateral,
            'met' => $this->met,
            'goals' => $this->whenLoaded(
                'goals',
                fn () => $this->goals->map(fn ($g) => $g->goal->value)->sort()->values()
            ),
            'primaryMuscles' => MuscleResource::collection($this->whenLoaded('primaryMuscles')),
            'secondaryMuscles' => MuscleResource::collection($this->whenLoaded('secondaryMuscles')),
            'isActive' => (bool) $this->is_active,
            // Admin only: the edit screen needs both languages and the reason.
            'inactiveReason' => $this->when($isAdmin, fn () => $this->inactive_reason?->value),
            'translations' => $this->when($isAdmin, fn () => $this->translations->map(fn ($t) => [
                'locale' => $t->locale->value,
                'name' => $t->name,
                'tips' => $t->tips ?? [],
                'origin' => $t->origin->value,
            ])->values()),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
