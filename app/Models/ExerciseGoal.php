<?php // app/Models/ExerciseGoal.php
namespace App\Models;

use App\Enums\Goal;
use Illuminate\Database\Eloquent\Model;

/** Composite key (exercise_id, goal): read through Exercise::goals(). */
class ExerciseGoal extends Model
{
    public $incrementing = false;
    public $timestamps = false;
    protected $primaryKey = null;

    protected $fillable = ['exercise_id', 'goal'];

    protected $casts = ['goal' => Goal::class];
}
