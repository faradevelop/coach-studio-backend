<?php // app/Models/Equipment.php
namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Equipment extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'equipment';

    protected $fillable = ['slug', 'name', 'name_fa'];

    public function exercises(): HasMany
    {
        return $this->hasMany(Exercise::class);
    }
}
