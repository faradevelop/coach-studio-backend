<?php // app/Models/DatasetVersion.php
namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DatasetVersion extends Model
{
    use HasUuids;

    protected $fillable = [
        'source', 'schema_version', 'generated_at', 'file_sha256',
        'exercise_count', 'muscle_count', 'equipment_count',
    ];

    protected $casts = [
        'schema_version' => 'integer',
        'generated_at' => 'datetime',
    ];
}
