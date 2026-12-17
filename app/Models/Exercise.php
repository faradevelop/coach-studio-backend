<?php // app/Models/Exercise.php (جایگزین کامل)
namespace App\Models;

use App\Enums\BodyPart;
use App\Enums\ContentLocale;
use App\Enums\Difficulty;
use App\Enums\ExerciseCategory;
use App\Enums\ForceType;
use App\Enums\InactiveReason;
use App\Enums\Mechanic;
use App\Enums\MuscleRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exercise extends Model
{
    use HasFactory, HasUuids;

    /** Everything ExerciseResource needs; eager-load these to avoid N+1. */
    public const RESOURCE_RELATIONS = [
        'translations', 'equipment', 'goals', 'primaryMuscles', 'secondaryMuscles',
    ];

    protected $fillable = [
        'source', 'external_id', 'content_hash',
        'category', 'force_type', 'mechanic', 'difficulty', 'body_part',
        'equipment_id', 'is_unilateral', 'met',
        'is_active', 'inactive_reason', 'last_seen_version_id',
    ];

    protected $casts = [
        'category' => ExerciseCategory::class,
        'force_type' => ForceType::class,
        'mechanic' => Mechanic::class,
        'difficulty' => Difficulty::class,
        'body_part' => BodyPart::class,
        'inactive_reason' => InactiveReason::class,
        'is_unilateral' => 'boolean',
        'is_active' => 'boolean',
        'met' => 'float',
    ];

    public function translations(): HasMany
    {
        return $this->hasMany(ExerciseTranslation::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(ExerciseGoal::class);
    }

    public function lastSeenVersion(): BelongsTo
    {
        return $this->belongsTo(DatasetVersion::class, 'last_seen_version_id');
    }

    /** All muscles, with the pivot `role` (use for writing via sync()). */
    public function muscles(): BelongsToMany
    {
        return $this->belongsToMany(Muscle::class, 'exercise_muscle')->withPivot('role');
    }

    public function primaryMuscles(): BelongsToMany
    {
        return $this->muscles()->wherePivot('role', MuscleRole::Primary->value);
    }

    public function secondaryMuscles(): BelongsToMany
    {
        return $this->muscles()->wherePivot('role', MuscleRole::Secondary->value);
    }

    /** Imported from a dataset (its content is managed by the importer). */
    public function isFromDataset(): bool
    {
        return $this->source !== null;
    }

    public function translation(ContentLocale $locale): ?ExerciseTranslation
    {
        return $this->translations->first(fn (ExerciseTranslation $t) => $t->locale === $locale);
    }

    /**
     * Name and tips in the preferred locale, falling back to English per field.
     *
     * @return array{name: ?string, tips: array<int,string>, locale: ?string}
     */
    public function localized(ContentLocale $preferred): array
    {
        $wanted = $this->translation($preferred);
        $english = $this->translation(ContentLocale::En);

        $nameFrom = ($wanted && trim((string) $wanted->name) !== '') ? $wanted : $english;
        $tipsFrom = ($wanted && ! empty($wanted->tips)) ? $wanted : $english;

        return [
            'name' => $nameFrom?->name,
            'tips' => $tipsFrom?->tips ?? [],
            'locale' => $nameFrom?->locale->value,
        ];
    }
}
