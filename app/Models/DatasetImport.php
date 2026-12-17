<?php // app/Models/DatasetImport.php
namespace App\Models;

use App\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatasetImport extends Model
{
    use HasUuids;

    protected $fillable = [
        'dataset_version_id', 'source', 'file_sha256', 'status', 'forced',
        'created_count', 'updated_count', 'unchanged_count', 'deactivated_count', 'reactivated_count',
        'error', 'details', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'status' => ImportStatus::class,
        'forced' => 'boolean',
        'details' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(DatasetVersion::class, 'dataset_version_id');
    }
}
