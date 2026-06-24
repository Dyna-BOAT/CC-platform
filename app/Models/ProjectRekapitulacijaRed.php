<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectRekapitulacijaRed extends Model
{
    protected $fillable = [
        'project_id',
        'sort_order',
        'naziv',
        'procenat',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'procenat' => 'decimal:2',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
