<?php // app/Models/Muscle.php (جایگزین کامل)
namespace App\Models;

use App\Enums\BodyPart;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Muscle extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['slug', 'name', 'name_fa', 'region'];

    protected $casts = ['region' => BodyPart::class];

    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(Exercise::class, 'exercise_muscle')->withPivot('role');
    }
}
