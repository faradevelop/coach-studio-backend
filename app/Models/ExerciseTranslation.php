<?php // app/Models/ExerciseTranslation.php
namespace App\Models;

use App\Enums\ContentLocale;
use App\Enums\TranslationOrigin;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExerciseTranslation extends Model
{
    use HasUuids;

    /** A changed translation counts as a change of the exercise (?updatedSince sync). */
    protected $touches = ['exercise'];

    protected $fillable = ['exercise_id', 'locale', 'name', 'tips', 'origin'];

    protected $casts = [
        'locale' => ContentLocale::class,
        'origin' => TranslationOrigin::class,
        'tips' => 'array',
    ];

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
