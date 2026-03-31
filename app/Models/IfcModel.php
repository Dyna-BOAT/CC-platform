<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IfcModel extends Model
{
    protected $fillable = [
        'project_id',
        'version',
        'original_name',
        'storage_disk',
        'path',
        'uploaded_by',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'bool',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}

